<?php

namespace App\Libraries;

use App\Enums\AdjustmentReason;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use Config\Database;

/**
 * Registry tool read-only & draft aksi mutasi (Human-in-the-Loop) untuk AI Agent.
 * Seluruh eksekusi tool terikat pada tenant_id dan PermissionService pengguna.
 */
class AiToolRegistry
{
    private PermissionService $permissions;
    private AiActionService $actions;
    private ?WhatsAppGateway $gateway;
    private string $whatsappRecipient = '';

    public function __construct(?PermissionService $permissions = null, ?AiActionService $actions = null, ?WhatsAppGateway $gateway = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
        $this->actions     = $actions ?? new AiActionService();
        $this->gateway     = $gateway;
    }

    /** Nomor WhatsApp peminta saat ini; mengaktifkan tool kirim berkas ke nomor itu saja. */
    public function setWhatsAppRecipient(string $phone): void
    {
        $this->whatsappRecipient = preg_replace('/\D+/', '', $phone) ?? '';
    }

    /**
     * Mengembalikan daftar deklarasi fungsi Gemini sesuai izin pengguna.
     *
     * @return list<array<string, mixed>>
     */
    public function getDeclarationsForUser(int $userId, int $tenantId, string $userRole = ''): array
    {
        $canStock       = $this->permissions->hasPermission($userId, 'stock.view', $tenantId);
        $canReport      = $this->permissions->hasPermission($userId, 'report.view', $tenantId);
        $canTransaction = $this->permissions->hasPermission($userId, 'transaction.view', $tenantId);
        $canStockIn     = $this->permissions->hasPermission($userId, 'stock.in', $tenantId);
        $canStockOut    = $this->permissions->hasPermission($userId, 'stock.out', $tenantId);
        $settingsSvc    = new AgentSettingsService();
        $canStockAdjust = $this->permissions->hasPermission($userId, 'stock.adjust', $tenantId)
            && $settingsSvc->chatToolDenial($tenantId, 'prepare_stock_transaction', ['type' => 'adjustment']) === null;
        $isOwner        = $userRole === UserRole::OWNER;

        $declarations = [];
        if ($this->whatsappRecipient !== '') {
            if ($canReport) {
                $declarations[] = [
                    'name'        => 'send_stock_card_pdf',
                    'description' => 'WAJIB dipakai bila pengguna meminta kartu stok dalam bentuk PDF/file/dokumen untuk satu produk di satu gudang. Server membuat PDF kartu stok resmi yang sama persis dengan ekspor PDF di web (kepala tenant, meta barang, tabel pergerakan, total) lalu mengirimnya ke WhatsApp peminta. Jangan memakai send_whatsapp_file untuk kartu stok. Cari warehouse_id dan product_id dulu dengan tool baca bila belum tahu.',
                    'parameters'  => [
                        'type'       => 'OBJECT',
                        'properties' => [
                            'warehouse_id' => ['type' => 'INTEGER', 'description' => 'ID numerik gudang.'],
                            'product_id'   => ['type' => 'INTEGER', 'description' => 'ID numerik produk.'],
                            'date_from'    => ['type' => 'STRING', 'description' => 'Tanggal mulai format YYYY-MM-DD (opsional).'],
                            'date_to'      => ['type' => 'STRING', 'description' => 'Tanggal akhir format YYYY-MM-DD (opsional).'],
                            'caption'      => ['type' => 'STRING', 'description' => 'Keterangan singkat pengantar berkas (opsional).'],
                        ],
                        'required' => ['warehouse_id', 'product_id'],
                    ],
                ];
            }
            $declarations[] = [
                'name'        => 'send_whatsapp_file',
                'description' => 'Buat berkas PDF teks dari isi laporan dan kirim langsung ke WhatsApp pengguna yang sedang meminta. Gunakan bila pengguna meminta laporan/file/PDF/dokumen SELAIN kartu stok; untuk kartu stok wajib memakai send_stock_card_pdf. Ambil data dulu dengan tool baca, lalu isi content dengan data asli itu, satu baris per poin. Berkas terkirim ke nomor peminta saja.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'title'   => ['type' => 'STRING', 'description' => 'Judul laporan, mis. Laporan Stok Menipis'],
                        'content' => ['type' => 'STRING', 'description' => 'Isi laporan teks polos, satu poin per baris, tanpa Markdown'],
                        'caption' => ['type' => 'STRING', 'description' => 'Keterangan singkat pengantar berkas (opsional)'],
                    ],
                    'required' => ['title', 'content'],
                ],
            ];
        }
        $declarations = array_merge($declarations, [
            [
                'name'        => 'get_dashboard_summary',
                'description' => 'Ambil ringkasan KPI dashboard tenant: total produk, gudang, stok menipis, stok habis, dan transaksi terbaru.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => new \stdClass(),
                ],
            ],
            [
                'name'        => 'get_accessible_warehouses',
                'description' => 'Ambil daftar gudang aktif yang dapat diakses oleh pengguna (mengembalikan id, kode, dan nama gudang).',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => new \stdClass(),
                ],
            ],
        ]);

        if ($canStock) {
            $declarations[] = [
                'name'        => 'check_stock_matrix',
                'description' => 'Cek saldo stok produk di semua gudang yang dapat diakses, bisa difilter dengan kata kunci nama/SKU produk.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'search' => [
                            'type'        => 'STRING',
                            'description' => 'Kata kunci nama atau SKU produk (opsional).',
                        ],
                        'limit' => [
                            'type'        => 'INTEGER',
                            'description' => 'Jumlah maksimal produk yang diambil (1-30, default 15).',
                        ],
                    ],
                ],
            ];

            $declarations[] = [
                'name'        => 'get_restock_recommendations',
                'description' => 'Hitung rekomendasi restock (jumlah yang perlu dibeli) per produk per gudang berdasarkan rata-rata barang keluar harian, perkiraan sisa hari sebelum stok habis, stok minimum, dan estimasi biaya beli. Gunakan ini SEBELUM menyiapkan draft restock agar jumlahnya berdasar data.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID gudang (opsional, kosongkan untuk semua gudang yang bisa diakses).',
                        ],
                        'lookback_days' => [
                            'type'        => 'INTEGER',
                            'description' => 'Jumlah hari riwayat pemakaian yang dianalisis (7-180, default 30).',
                        ],
                        'cover_days' => [
                            'type'        => 'INTEGER',
                            'description' => 'Stok ditargetkan cukup untuk berapa hari ke depan (1-90, default 14).',
                        ],
                        'only_needed' => [
                            'type'        => 'BOOLEAN',
                            'description' => 'Hanya tampilkan produk yang perlu restock (default true).',
                        ],
                    ],
                ],
            ];

            $declarations[] = [
                'name'        => 'check_warehouse_stock',
                'description' => 'Cek daftar stok barang di satu gudang tertentu berdasarkan warehouse_id.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik gudang dari get_accessible_warehouses.',
                        ],
                        'search' => [
                            'type'        => 'STRING',
                            'description' => 'Kata kunci nama atau SKU produk (opsional).',
                        ],
                        'status' => [
                            'type'        => 'STRING',
                            'description' => 'Filter status stok: available, low, out, atau kosong untuk semua.',
                        ],
                    ],
                    'required' => ['warehouse_id'],
                ],
            ];

            $declarations[] = [
                'name'        => 'search_products',
                'description' => 'Cari master produk berdasarkan nama, SKU, atau barcode (menampilkan harga beli, harga jual, kategori, dan satuan).',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'search' => [
                            'type'        => 'STRING',
                            'description' => 'Kata kunci nama, SKU, atau barcode produk.',
                        ],
                    ],
                ],
            ];
        }

        if ($canReport) {
            $declarations[] = [
                'name'        => 'get_low_stock_report',
                'description' => 'Ambil laporan produk yang stoknya menipis atau habis (bisa difilter per warehouse_id).',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID gudang (opsional, kosongkan untuk semua gudang).',
                        ],
                    ],
                ],
            ];

            $declarations[] = [
                'name'        => 'get_movement_summary',
                'description' => 'Ambil rekap total stok masuk dan keluar per produk pada rentang tanggal tertentu.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID gudang (opsional).',
                        ],
                        'date_from' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal mulai format YYYY-MM-DD (opsional).',
                        ],
                        'date_to' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal akhir format YYYY-MM-DD (opsional).',
                        ],
                    ],
                ],
            ];

            $declarations[] = [
                'name'        => 'get_stock_card',
                'description' => 'Ambil Kartu Stok beserta kalkulasi nilai masuk/keluar, HPP, dan laba/rugi untuk satu produk di satu gudang.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik gudang.',
                        ],
                        'product_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik produk.',
                        ],
                        'date_from' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal mulai format YYYY-MM-DD (opsional).',
                        ],
                        'date_to' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal akhir format YYYY-MM-DD (opsional).',
                        ],
                    ],
                    'required' => ['warehouse_id', 'product_id'],
                ],
            ];
        }

        if ($canTransaction) {
            $declarations[] = [
                'name'        => 'list_recent_transactions',
                'description' => 'Ambil daftar transaksi stok terbaru dengan filter opsional tipe (in, out, adjustment), gudang, atau rentang tanggal.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'type' => [
                            'type'        => 'STRING',
                            'description' => 'Tipe transaksi: in, out, atau adjustment (opsional).',
                        ],
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID gudang (opsional).',
                        ],
                        'date_from' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal mulai YYYY-MM-DD (opsional).',
                        ],
                        'date_to' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal akhir YYYY-MM-DD (opsional).',
                        ],
                    ],
                ],
            ];
        }

        if ($canStockIn || $canStockOut || $canStockAdjust) {
            $allowedTypes = [];
            if ($canStockIn) {
                $allowedTypes[] = 'in';
            }
            if ($canStockOut) {
                $allowedTypes[] = 'out';
            }
            if ($canStockAdjust) {
                $allowedTypes[] = 'adjustment';
            }

            $declarations[] = [
                'name'        => 'prepare_stock_transaction',
                'description' => 'Siapkan DRAFT transaksi stok (masuk/keluar/opname) untuk dikonfirmasi pengguna sebelum disimpan. Tipe yang diizinkan: ' . implode(', ', $allowedTypes) . '.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'type' => [
                            'type'        => 'STRING',
                            'description' => 'Tipe transaksi: in (stok masuk), out (stok keluar), atau adjustment (stok opname).',
                        ],
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik gudang tujuan/asal.',
                        ],
                        'transaction_date' => [
                            'type'        => 'STRING',
                            'description' => 'Tanggal transaksi YYYY-MM-DD (default hari ini).',
                        ],
                        'notes' => [
                            'type'        => 'STRING',
                            'description' => 'Catatan transaksi (opsional).',
                        ],
                        'reason' => [
                            'type'        => 'STRING',
                            'description' => 'Khusus adjustment: alasan penyesuaian, salah satu dari ' . implode(', ', AdjustmentReason::ALL) . '. Default stock_opname bila pengguna tidak menyebutkan.',
                        ],
                        'items' => [
                            'type'        => 'ARRAY',
                            'description' => 'Daftar item transaksi.',
                            'items'       => [
                                'type'       => 'OBJECT',
                                'properties' => [
                                    'product_id' => [
                                        'type'        => 'INTEGER',
                                        'description' => 'ID numerik produk.',
                                    ],
                                    'product_name' => [
                                        'type'        => 'STRING',
                                        'description' => 'Nama lengkap atau SKU produk, persis seperti hasil tool baca. Dicocokkan dengan product_id.',
                                    ],
                                    'qty' => [
                                        'type'        => 'NUMBER',
                                        'description' => 'Jumlah barang (untuk in/out > 0; untuk adjustment adalah jumlah stok fisik akhir >= 0).',
                                    ],
                                    'unit_price' => [
                                        'type'        => 'NUMBER',
                                        'description' => 'Harga jual satuan opsional khusus tipe out.',
                                    ],
                                ],
                                'required' => ['product_id', 'product_name', 'qty'],
                            ],
                        ],
                    ],
                    'required' => ['type', 'warehouse_id', 'items'],
                ],
            ];
        }

        if ($canStockIn) {
            $declarations[] = [
                'name'        => 'prepare_restock_plan',
                'description' => 'Siapkan SATU draft Pesanan Pembelian (PO) restock berisi banyak produk untuk satu gudang. Setelah disetujui, PO berstatus Dipesan; stok BARU bertambah saat gudang menerima barang. Pengguna dapat mencentang produk dan mengubah jumlah sebelum menyetujui. Jumlah harus diambil dari get_restock_recommendations. Buat satu draft per gudang.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik gudang yang akan diisi ulang.',
                        ],
                        'notes' => [
                            'type'        => 'STRING',
                            'description' => 'Catatan transaksi (opsional), mis. nama supplier.',
                        ],
                        'items' => [
                            'type'        => 'ARRAY',
                            'description' => 'Daftar produk yang direkomendasikan untuk di-restock.',
                            'items'       => [
                                'type'       => 'OBJECT',
                                'properties' => [
                                    'product_id' => [
                                        'type'        => 'INTEGER',
                                        'description' => 'ID numerik produk.',
                                    ],
                                    'product_name' => [
                                        'type'        => 'STRING',
                                        'description' => 'Nama lengkap atau SKU produk, persis seperti hasil tool baca. Dicocokkan dengan product_id.',
                                    ],
                                    'qty' => [
                                        'type'        => 'NUMBER',
                                        'description' => 'Jumlah yang direkomendasikan untuk dibeli (> 0).',
                                    ],
                                    'reason' => [
                                        'type'        => 'STRING',
                                        'description' => 'Alasan singkat, mis. "habis dalam 2 hari".',
                                    ],
                                ],
                                'required' => ['product_id', 'product_name', 'qty'],
                            ],
                        ],
                    ],
                    'required' => ['warehouse_id', 'items'],
                ],
            ];
        }

        if ($isOwner) {
            $declarations[] = [
                'name'        => 'list_categories_and_units',
                'description' => 'Ambil daftar kategori dan satuan aktif yang tersedia (untuk referensi pembuatan produk baru).',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => new \stdClass(),
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_update_min_stock',
                'description' => 'Siapkan DRAFT perubahan batas minimum stok suatu produk di gudang tertentu untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik gudang.',
                        ],
                        'product_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID numerik produk.',
                        ],
                        'min_stock' => [
                            'type'        => 'NUMBER',
                            'description' => 'Nilai batas minimum stok baru (>= 0).',
                        ],
                    ],
                    'required' => ['warehouse_id', 'product_id', 'min_stock'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_create_product',
                'description' => 'Siapkan DRAFT pembuatan produk baru untuk dikonfirmasi Owner sebelum disimpan.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'name' => [
                            'type'        => 'STRING',
                            'description' => 'Nama produk baru.',
                        ],
                        'unit_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID satuan dari list_categories_and_units.',
                        ],
                        'sku' => [
                            'type'        => 'STRING',
                            'description' => 'Kode SKU unik (opsional). Sebaiknya DIKOSONGKAN agar sistem membuat SKU unik otomatis. Hanya isi bila Owner menyebutkan SKU tertentu; jangan pernah memakai SKU yang sama untuk dua produk.',
                        ],
                        'category_id' => [
                            'type'        => 'INTEGER',
                            'description' => 'ID kategori (opsional).',
                        ],
                        'purchase_price' => [
                            'type'        => 'NUMBER',
                            'description' => 'Harga beli / kulak (opsional, default 0).',
                        ],
                        'selling_price' => [
                            'type'        => 'NUMBER',
                            'description' => 'Harga jual (opsional, default 0).',
                        ],
                        'default_min_stock' => [
                            'type'        => 'NUMBER',
                            'description' => 'Minimum stok default (opsional, default 0).',
                        ],
                    ],
                    'required' => ['name', 'unit_id'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_update_product',
                'description' => 'Siapkan DRAFT edit/perubahan data produk yang sudah ada (nama, SKU, barcode, kategori, satuan, harga beli/jual, min stok) untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'product_id'        => ['type' => 'INTEGER', 'description' => 'ID numerik produk yang akan diubah.'],
                        'name'              => ['type' => 'STRING', 'description' => 'Nama produk baru (opsional).'],
                        'sku'               => ['type' => 'STRING', 'description' => 'SKU baru (opsional).'],
                        'barcode'           => ['type' => 'STRING', 'description' => 'Barcode baru (opsional).'],
                        'category_id'       => ['type' => 'INTEGER', 'description' => 'ID kategori baru (opsional).'],
                        'unit_id'           => ['type' => 'INTEGER', 'description' => 'ID satuan baru (opsional).'],
                        'purchase_price'    => ['type' => 'NUMBER', 'description' => 'Harga beli baru (opsional).'],
                        'selling_price'     => ['type' => 'NUMBER', 'description' => 'Harga jual baru (opsional).'],
                        'default_min_stock' => ['type' => 'NUMBER', 'description' => 'Minimum stok default baru (opsional).'],
                        'description'       => ['type' => 'STRING', 'description' => 'Deskripsi produk baru (opsional).'],
                    ],
                    'required' => ['product_id'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_create_warehouse',
                'description' => 'Siapkan DRAFT pembuatan gudang baru untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'name'    => ['type' => 'STRING', 'description' => 'Nama gudang baru.'],
                        'code'    => ['type' => 'STRING', 'description' => 'Kode gudang (opsional, otomatis dibuat jika kosong).'],
                        'address' => ['type' => 'STRING', 'description' => 'Alamat gudang (opsional).'],
                        'phone'   => ['type' => 'STRING', 'description' => 'Nomor telepon gudang (opsional).'],
                    ],
                    'required' => ['name'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_update_warehouse',
                'description' => 'Siapkan DRAFT edit/perubahan data gudang yang sudah ada untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'warehouse_id' => ['type' => 'INTEGER', 'description' => 'ID numerik gudang.'],
                        'name'         => ['type' => 'STRING', 'description' => 'Nama gudang baru (opsional).'],
                        'code'         => ['type' => 'STRING', 'description' => 'Kode gudang baru (opsional).'],
                        'address'      => ['type' => 'STRING', 'description' => 'Alamat gudang baru (opsional).'],
                        'phone'        => ['type' => 'STRING', 'description' => 'Telepon gudang baru (opsional).'],
                        'is_active'    => ['type' => 'INTEGER', 'description' => 'Status aktif: 1 aktif, 0 nonaktif (opsional).'],
                    ],
                    'required' => ['warehouse_id'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_create_category',
                'description' => 'Siapkan DRAFT penambahan kategori produk baru untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'name' => ['type' => 'STRING', 'description' => 'Nama kategori baru.'],
                    ],
                    'required' => ['name'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_update_category',
                'description' => 'Siapkan DRAFT perubahan nama kategori yang sudah ada untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'category_id' => ['type' => 'INTEGER', 'description' => 'ID numerik kategori.'],
                        'name'        => ['type' => 'STRING', 'description' => 'Nama kategori baru.'],
                    ],
                    'required' => ['category_id', 'name'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_create_unit',
                'description' => 'Siapkan DRAFT penambahan satuan baru untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'name'          => ['type' => 'STRING', 'description' => 'Nama satuan baru (mis. Pcs, Kg, Dus).'],
                        'allow_decimal' => ['type' => 'BOOLEAN', 'description' => 'Apakah satuan boleh desimal (default false).'],
                    ],
                    'required' => ['name'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_update_unit',
                'description' => 'Siapkan DRAFT perubahan satuan yang sudah ada untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'unit_id'       => ['type' => 'INTEGER', 'description' => 'ID numerik satuan.'],
                        'name'          => ['type' => 'STRING', 'description' => 'Nama satuan baru.'],
                        'allow_decimal' => ['type' => 'BOOLEAN', 'description' => 'Apakah satuan boleh desimal (opsional).'],
                    ],
                    'required' => ['unit_id', 'name'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_archive_restore_entity',
                'description' => 'Siapkan DRAFT arsipkan atau pulihkan master data (product, warehouse, category, unit) untuk dikonfirmasi Owner.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'entity_type' => ['type' => 'STRING', 'description' => 'Jenis data: product, warehouse, category, atau unit.'],
                        'action'      => ['type' => 'STRING', 'description' => 'Aksi: archive (arsipkan) atau restore (pulihkan).'],
                        'id'          => ['type' => 'INTEGER', 'description' => 'ID numerik entitas.'],
                    ],
                    'required' => ['entity_type', 'action', 'id'],
                ],
            ];

            $declarations[] = [
                'name'        => 'prepare_reverse_transaction',
                'description' => 'Siapkan DRAFT pembatalan (reversal) transaksi stok untuk dikonfirmasi Owner. Gunakan transaction_no dari list_recent_transactions (mis. OUT-202612-0016); nomor dokumen luar (reference_no, mis. nomor surat jalan) juga diterima.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'transaction_no' => ['type' => 'STRING', 'description' => 'Nomor transaksi (mis. IN-202612-0001) atau nomor dokumen luar (reference_no).'],
                        'reason_notes'   => ['type' => 'STRING', 'description' => 'Alasan pembatalan/reversal wajib diisi.'],
                    ],
                    'required' => ['transaction_no', 'reason_notes'],
                ],
            ];
        }

        if ($isOwner) {
            $declarations[] = [
                'name'        => 'list_suppliers',
                'description' => 'Ambil daftar supplier aktif (id, nama, kontak, nomor WhatsApp, lama pengiriman, produk yang dipasok, PO terbuka) dan status WhatsApp agen.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'search' => ['type' => 'STRING', 'description' => 'Kata kunci nama supplier/kontak (opsional).'],
                    ],
                ],
            ];
            $declarations[] = [
                'name'        => 'get_supplier_messages',
                'description' => 'Baca percakapan WhatsApp dengan supplier (pesan terkirim dan balasan supplier beserta ringkasannya). Isi supplier_id atau po_no.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'supplier_id' => ['type' => 'INTEGER', 'description' => 'ID supplier dari list_suppliers.'],
                        'po_no'       => ['type' => 'STRING', 'description' => 'Nomor pesanan, mis. PO-202612-0005.'],
                    ],
                ],
            ];
            $declarations[] = [
                'name'        => 'prepare_supplier_message',
                'description' => 'Siapkan DRAFT pesan WhatsApp ke supplier (mis. kirim pesanan, tanya ketersediaan/tanggal kirim). Pesan baru terkirim setelah pengguna menekan konfirmasi.',
                'parameters'  => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'supplier_id' => ['type' => 'INTEGER', 'description' => 'ID supplier dari list_suppliers.'],
                        'message'     => ['type' => 'STRING', 'description' => 'Isi pesan WhatsApp lengkap, sopan, Bahasa Indonesia, sebut nama toko dan detail barang bila relevan.'],
                        'po_no'       => ['type' => 'STRING', 'description' => 'Nomor pesanan terkait (opsional).'],
                    ],
                    'required'   => ['supplier_id', 'message'],
                ],
            ];
        }

        // Aksi yang dimatikan Owner di Pengaturan Otonomi tidak diberikan ke agen sama sekali.
        return array_values(array_filter(
            $declarations,
            static fn (array $d): bool => $settingsSvc->chatToolDenial($tenantId, (string) $d['name']) === null
        ));
    }

    /**
     * Eksekusi tool dengan validasi izin.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function execute(string $toolName, array $args, int $userId, int $tenantId, string $userRole = ''): array
    {
        $denied = (new AgentSettingsService())->chatToolDenial($tenantId, $toolName, $args);
        if ($denied !== null) {
            return ['error' => $denied];
        }

        return match ($toolName) {
            'get_dashboard_summary'          => $this->execDashboardSummary($userId, $tenantId),
            'get_accessible_warehouses'      => $this->execAccessibleWarehouses($userId, $tenantId),
            'check_stock_matrix'             => $this->execStockMatrix($args, $userId, $tenantId),
            'check_warehouse_stock'          => $this->execWarehouseStock($args, $userId, $tenantId),
            'search_products'                => $this->execSearchProducts($args, $userId, $tenantId),
            'get_low_stock_report'           => $this->execLowStock($args, $userId, $tenantId),
            'get_movement_summary'           => $this->execMovementSummary($args, $userId, $tenantId),
            'get_stock_card'                 => $this->execStockCard($args, $userId, $tenantId),
            'list_recent_transactions'       => $this->execRecentTransactions($args, $userId, $tenantId),
            'list_categories_and_units'      => $this->execCategoriesAndUnits($userRole),
            'get_restock_recommendations'    => $this->execRestockRecommendations($args, $userId, $tenantId),
            'prepare_restock_plan'           => $this->execPrepareRestockPlan($args, $userId, $tenantId),
            'prepare_stock_transaction'      => $this->execPrepareStockTransaction($args, $userId, $tenantId),
            'prepare_update_min_stock'       => $this->execPrepareUpdateMinStock($args, $userId, $tenantId, $userRole),
            'prepare_create_product'         => $this->execPrepareCreateProduct($args, $userId, $tenantId, $userRole),
            'prepare_update_product'         => $this->execPrepareUpdateProduct($args, $userId, $tenantId, $userRole),
            'prepare_create_warehouse'       => $this->execPrepareCreateWarehouse($args, $userId, $tenantId, $userRole),
            'prepare_update_warehouse'       => $this->execPrepareUpdateWarehouse($args, $userId, $tenantId, $userRole),
            'prepare_create_category'        => $this->execPrepareCreateCategory($args, $userId, $tenantId, $userRole),
            'prepare_update_category'        => $this->execPrepareUpdateCategory($args, $userId, $tenantId, $userRole),
            'prepare_create_unit'            => $this->execPrepareCreateUnit($args, $userId, $tenantId, $userRole),
            'prepare_update_unit'            => $this->execPrepareUpdateUnit($args, $userId, $tenantId, $userRole),
            'prepare_archive_restore_entity' => $this->execPrepareArchiveRestore($args, $userId, $tenantId, $userRole),
            'prepare_reverse_transaction'    => $this->execPrepareReverseTransaction($args, $userId, $tenantId, $userRole),
            'list_suppliers'                 => $this->execListSuppliers($args, $tenantId, $userRole),
            'get_supplier_messages'          => $this->execSupplierMessages($args, $tenantId, $userRole),
            'prepare_supplier_message'       => $this->execPrepareSupplierMessage($args, $userId, $tenantId, $userRole),
            'send_whatsapp_file'             => $this->execSendWhatsAppFile($args, $tenantId),
            'send_stock_card_pdf'            => $this->execSendStockCardPdf($args, $userId, $tenantId),
            default                          => ['error' => 'Tool tidak dikenal: ' . $toolName],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execListSuppliers(array $args, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengakses data supplier.'];
        }
        $svc  = new SupplierService();
        $rows = $svc->list($tenantId, 'active', (string) ($args['search'] ?? ''));
        $out  = [];
        foreach (array_slice($rows, 0, 30) as $r) {
            $products = array_column(array_slice($svc->products($tenantId, (int) $r['id']), 0, 8), 'name');
            $out[]    = [
                'id'             => (int) $r['id'],
                'name'           => (string) $r['name'],
                'contact_name'   => $r['contact_name'],
                'whatsapp'       => $r['phone'] !== null ? SupplierService::formatPhone($r['phone']) : null,
                'lead_time_days' => (int) $r['lead_time_days'],
                'products'       => $products,
                'open_po_count'  => (int) $r['open_po_count'],
                'unread_replies' => (int) $r['unread_count'],
            ];
        }

        return [
            'suppliers'          => $out,
            'whatsapp_connected' => (new WhatsAppGateway())->isConnected($tenantId),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execSupplierMessages(array $args, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat membaca percakapan supplier.'];
        }
        $supplierId = isset($args['supplier_id']) ? (int) $args['supplier_id'] : null;
        $poId       = null;
        if (! empty($args['po_no'])) {
            $po = \Config\Database::connect()->table('purchase_orders')->select('id')->where('tenant_id', $tenantId)->where('po_no', trim((string) $args['po_no']))->get()->getRowArray();
            if (! is_array($po)) {
                return ['error' => 'Pesanan ' . $args['po_no'] . ' tidak ditemukan.'];
            }
            $poId = (int) $po['id'];
        }
        if ($supplierId === null && $poId === null) {
            return ['error' => 'Isi supplier_id atau po_no.'];
        }

        helper('format');
        $msgs = (new SupplierMessageService())->thread($tenantId, $supplierId, $poId, 20);

        return ['messages' => array_map(static fn (array $m): array => [
            'from'     => $m['direction'] === 'out' ? 'toko' : 'supplier',
            'supplier' => $m['supplier_name'],
            'po_no'    => $m['po_no'],
            'status'   => $m['status'],
            'text'     => mb_substr((string) $m['body'], 0, 600),
            'summary'  => $m['agent_summary'],
            'at_wib'   => format_wib($m['created_at']),
        ], $msgs)];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareSupplierMessage(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengirim pesan ke supplier.'];
        }
        $supplier = (new SupplierService())->find($tenantId, (int) ($args['supplier_id'] ?? 0));
        if ($supplier === null || $supplier['archived_at'] !== null) {
            return ['error' => 'Supplier tidak ditemukan. Panggil list_suppliers untuk mendapatkan ID yang benar.'];
        }
        if (empty($supplier['phone'])) {
            return ['error' => 'Supplier ' . $supplier['name'] . ' belum punya nomor WhatsApp. Minta pengguna melengkapinya di menu Supplier.'];
        }
        $message = trim(str_replace("\r\n", "\n", (string) ($args['message'] ?? '')));
        if ($message === '' || mb_strlen($message) > SupplierMessageService::MAX_LENGTH) {
            return ['error' => 'Isi pesan kosong atau terlalu panjang (maks ' . SupplierMessageService::MAX_LENGTH . ' karakter).'];
        }
        $poId = null;
        $poNo = trim((string) ($args['po_no'] ?? ''));
        if ($poNo !== '') {
            $po = \Config\Database::connect()->table('purchase_orders')->select('id')->where('tenant_id', $tenantId)->where('po_no', $poNo)->get()->getRowArray();
            if (! is_array($po)) {
                return ['error' => 'Pesanan ' . $poNo . ' tidak ditemukan.'];
            }
            $poId = (int) $po['id'];
        }

        $connected = (new WhatsAppGateway())->isConnected($tenantId);
        $lines     = [
            'Ke: ' . $supplier['name'] . ' (' . SupplierService::formatPhone($supplier['phone']) . ')',
            $poNo !== '' ? 'Pesanan: ' . $poNo : null,
            $connected ? 'Dikirim langsung dari WhatsApp toko setelah Anda konfirmasi.' : 'WhatsApp agen belum tersambung: setelah konfirmasi, pesan dibuka di WhatsApp Anda.',
            '———',
        ];
        $lines = array_values(array_filter($lines, static fn ($l) => $l !== null));
        foreach (explode("\n", $message) as $ln) {
            $lines[] = $ln === '' ? ' ' : $ln;
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'supplier_message',
            'Draft Pesan WhatsApp ke ' . $supplier['name'],
            $lines,
            ['supplier_id' => (int) $supplier['id'], 'message' => $message, 'po_id' => $poId]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * @return array<string, mixed>
     */
    private function execDashboardSummary(int $userId, int $tenantId): array
    {
        $data = (new TenantDashboardService($this->permissions))->getDashboard($userId, $tenantId);

        return [
            'kpis'                => $data['kpis'] ?? [],
            'low_stock_items'     => array_slice($data['low_stock_items'] ?? [], 0, 10),
            'recent_transactions' => array_slice($data['recent_transactions'] ?? [], 0, 8),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function execAccessibleWarehouses(int $userId, int $tenantId): array
    {
        $warehouses = $this->permissions->getAccessibleWarehouses($userId, $tenantId);
        $mapped     = array_map(static fn (array $w): array => [
            'id'   => (int) $w['id'],
            'code' => (string) ($w['code'] ?? ''),
            'name' => (string) ($w['name'] ?? ''),
        ], $warehouses);

        return ['warehouses' => $mapped, 'count' => count($mapped)];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execStockMatrix(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'stock.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin stock.view'];
        }

        $search = trim((string) ($args['search'] ?? ''));
        $limit  = max(1, min(30, (int) ($args['limit'] ?? 15)));
        $res    = (new InventoryService($this->permissions))->getMatrix($userId, $search, $tenantId, 1, $limit);

        return [
            'total_products' => $res['total'] ?? 0,
            'warehouses'     => array_map(static fn (array $w): array => [
                'id'   => (int) $w['id'],
                'code' => (string) ($w['code'] ?? ''),
                'name' => (string) ($w['name'] ?? ''),
            ], $res['warehouses'] ?? []),
            'items' => $res['products'] ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execWarehouseStock(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'stock.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin stock.view'];
        }

        $warehouseId  = (int) ($args['warehouse_id'] ?? 0);
        $search       = trim((string) ($args['search'] ?? ''));
        $statusFilter = trim((string) ($args['status'] ?? ''));

        $res = (new InventoryService($this->permissions))->getWarehouseStock(
            $userId,
            $warehouseId,
            $search,
            $statusFilter,
            $tenantId,
            1,
            25
        );

        if ($res === null) {
            return ['error' => 'Gudang tidak ditemukan atau Anda tidak memiliki akses ke gudang tersebut.'];
        }

        return [
            'warehouse' => [
                'id'   => (int) $res['warehouse']['id'],
                'code' => (string) ($res['warehouse']['code'] ?? ''),
                'name' => (string) ($res['warehouse']['name'] ?? ''),
            ],
            'total_items' => $res['total'] ?? 0,
            'items'       => $res['items'] ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execSearchProducts(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'stock.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin stock.view'];
        }

        $search = trim((string) ($args['search'] ?? ''));
        $res    = (new ProductService())->list($search, null, 'active', 'name_asc', 20);
        $items  = array_map(static fn (array $p): array => [
            'id'             => (int) $p['id'],
            'sku'            => (string) ($p['sku'] ?? ''),
            'name'           => (string) ($p['name'] ?? ''),
            'category_name'  => (string) ($p['category_name'] ?? ''),
            'unit_name'      => (string) ($p['unit_name'] ?? ''),
            'purchase_price' => (string) ($p['purchase_price'] ?? '0'),
            'sale_price'     => (string) ($p['sale_price'] ?? '0'),
        ], $res['items'] ?? []);

        return ['items' => $items, 'count' => count($items)];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execLowStock(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'report.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin report.view'];
        }

        $wid = isset($args['warehouse_id']) && (int) $args['warehouse_id'] > 0 ? (int) $args['warehouse_id'] : null;
        $res = (new ReportService($this->permissions))->lowStockPaginated($userId, $wid, 1, 25, $tenantId);

        return ['total' => $res['total'] ?? 0, 'items' => $res['items'] ?? []];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execMovementSummary(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'report.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin report.view'];
        }

        $wid      = isset($args['warehouse_id']) && (int) $args['warehouse_id'] > 0 ? (int) $args['warehouse_id'] : null;
        $dateFrom = isset($args['date_from']) && $args['date_from'] !== '' ? (string) $args['date_from'] : null;
        $dateTo   = isset($args['date_to']) && $args['date_to'] !== '' ? (string) $args['date_to'] : null;

        $res = (new ReportService($this->permissions))->movementSummaryPaginated(
            $userId,
            $wid,
            $dateFrom,
            $dateTo,
            1,
            25,
            $tenantId
        );

        return ['total' => $res['total'] ?? 0, 'items' => $res['items'] ?? []];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execStockCard(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'report.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin report.view'];
        }

        $wid      = (int) ($args['warehouse_id'] ?? 0);
        $pid      = (int) ($args['product_id'] ?? 0);
        $dateFrom = isset($args['date_from']) && $args['date_from'] !== '' ? (string) $args['date_from'] : null;
        $dateTo   = isset($args['date_to']) && $args['date_to'] !== '' ? (string) $args['date_to'] : null;

        $card = (new ReportService($this->permissions))->stockCard($userId, $wid, $pid, $dateFrom, $dateTo, $tenantId, 1, 20);
        if ($card['product'] === null) {
            return ['error' => 'Produk atau gudang tidak ditemukan / tidak dapat diakses.'];
        }

        return [
            'warehouse'       => $card['warehouse']['name'] ?? '',
            'product'         => [
                'id'   => (int) $card['product']['id'],
                'sku'  => (string) ($card['product']['sku'] ?? ''),
                'name' => (string) ($card['product']['name'] ?? ''),
            ],
            'opening_balance' => $card['opening_balance'],
            'total_in'        => $card['total_in'],
            'total_out'       => $card['total_out'],
            'closing_balance' => $card['closing_balance'],
            'summary'         => $card['summary'] ?? [],
            'movements'       => $card['movements'] ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execRecentTransactions(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'transaction.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin transaction.view'];
        }

        $filters = [
            'type'         => (string) ($args['type'] ?? ''),
            'warehouse_id' => isset($args['warehouse_id']) ? (int) $args['warehouse_id'] : 0,
            'date_from'    => (string) ($args['date_from'] ?? ''),
            'date_to'      => (string) ($args['date_to'] ?? ''),
        ];

        $res = (new TransactionQueryService($this->permissions))->listTransactions($userId, $filters, 1, 15);

        return [
            'total' => $res['total'] ?? 0,
            'items' => array_map(static fn (array $t): array => [
                'transaction_no'   => (string) ($t['transaction_no'] ?? ''),
                'reference_no'     => (string) ($t['reference_no'] ?? ''),
                'status'           => (string) ($t['status'] ?? ''),
                'type'             => (string) ($t['type'] ?? ''),
                'transaction_date' => (string) ($t['transaction_date'] ?? ''),
                'warehouse_name'   => (string) ($t['warehouse_name'] ?? ''),
                'creator_name'     => (string) ($t['creator_name'] ?? ''),
                'notes'            => (string) ($t['notes'] ?? ''),
            ], $res['items'] ?? []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function execCategoriesAndUnits(string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengakses daftar master kategori dan satuan.'];
        }

        $categories = array_map(static fn (array $c): array => [
            'id'   => (int) $c['id'],
            'name' => (string) ($c['name'] ?? ''),
        ], (new CategoryService())->list('active'));

        $units = array_map(static fn (array $u): array => [
            'id'            => (int) $u['id'],
            'name'          => (string) ($u['name'] ?? ''),
            'allow_decimal' => (int) ($u['allow_decimal'] ?? 0) === 1,
        ], (new UnitService())->list('active'));

        return ['categories' => $categories, 'units' => $units];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execRestockRecommendations(array $args, int $userId, int $tenantId): array
    {
        if (! $this->permissions->hasPermission($userId, 'stock.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin stock.view'];
        }

        $warehouseId = isset($args['warehouse_id']) && (int) $args['warehouse_id'] > 0 ? (int) $args['warehouse_id'] : null;
        $res         = (new RestockService($this->permissions))->recommend(
            $userId,
            $tenantId,
            $warehouseId,
            (int) ($args['lookback_days'] ?? RestockService::DEFAULT_LOOKBACK_DAYS),
            (int) ($args['cover_days'] ?? RestockService::DEFAULT_COVER_DAYS),
            ! isset($args['only_needed']) || (bool) $args['only_needed']
        );

        if (! $res['ok']) {
            return ['error' => $res['error'] ?? 'Gagal menghitung rekomendasi restock.'];
        }

        unset($res['ok']);
        $res['count']       = count($res['items'] ?? []);
        $res['instruction'] = 'Jelaskan dasar perhitungan singkat (urgensi, sisa hari, rata-rata pemakaian, barang yang sudah dipesan/on_order_qty). Bila pengguna ingin restock, panggil prepare_restock_plan satu kali per gudang dengan recommended_qty sebagai qty.';

        return $res;
    }

    /**
     * Model bisa menebak product_id yang ternyata milik produk lain, jadi nama atau SKU yang ia sebut harus cocok.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $product
     */
    private static function productMismatch(array $item, array $product): ?string
    {
        $normal = static fn (mixed $text): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $text)));
        $given  = $normal($item['product_name'] ?? '');
        if ($given !== '' && in_array($given, [$normal($product['name']), $normal($product['sku'])], true)) {
            return null;
        }

        return 'Produk ID ' . $product['id'] . ' adalah "' . $product['name'] . '" (' . $product['sku'] . '), tidak cocok dengan product_name "' . $given . '". Cari ID dan nama lengkap yang benar memakai tool baca, lalu ulangi. Jangan menebak ID.';
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareRestockPlan(array $args, int $userId, int $tenantId): array
    {
        $warehouseId = (int) ($args['warehouse_id'] ?? 0);
        $rawItems    = is_array($args['items'] ?? null) ? $args['items'] : [];
        $notes       = trim((string) ($args['notes'] ?? ''));

        if (! $this->permissions->hasPermission($userId, 'stock.in', $tenantId)) {
            return ['error' => 'Anda tidak memiliki izin untuk mencatat stok masuk.'];
        }
        if (! $this->permissions->hasWarehouseAccess($userId, $warehouseId, $tenantId)) {
            return ['error' => 'Anda tidak memiliki akses ke gudang tersebut.'];
        }
        if ($rawItems === []) {
            return ['error' => 'Daftar produk restock tidak boleh kosong.'];
        }

        $db        = Database::connect();
        $warehouse = $db->table('warehouses')
            ->select('id, code, name')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->where('archived_at IS NULL', null, false)
            ->get()
            ->getRowArray();
        if (! is_array($warehouse)) {
            return ['error' => 'Gudang tidak ditemukan atau sudah diarsipkan.'];
        }

        $productIds = array_values(array_unique(array_filter(array_map(
            static fn ($it): int => (int) ($it['product_id'] ?? 0),
            $rawItems
        ))));
        if ($productIds === []) {
            return ['error' => 'product_id tidak valid.'];
        }

        $rows = $db->table('products p')
            ->select('p.id, p.sku, p.name, p.purchase_price, u.name AS unit_name, u.allow_decimal, COALESCE(ws.quantity, 0) AS current_qty', false)
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->join('warehouse_stocks ws', 'ws.tenant_id = p.tenant_id AND ws.product_id = p.id AND ws.warehouse_id = ' . (int) $warehouseId, 'left')
            ->where('p.tenant_id', $tenantId)
            ->where('p.archived_at IS NULL', null, false)
            ->whereIn('p.id', $productIds)
            ->get()
            ->getResultArray();
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        $editable = [];
        $seen     = [];
        foreach ($rawItems as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            if (! isset($byId[$pid])) {
                return ['error' => 'Produk ID ' . $pid . ' tidak ditemukan atau diarsipkan.'];
            }
            if (isset($seen[$pid])) {
                continue;
            }
            $seen[$pid] = true;

            $prod         = $byId[$pid];
            if (($mismatch = self::productMismatch($it, $prod)) !== null) {
                return ['error' => $mismatch];
            }
            $allowDecimal = (int) $prod['allow_decimal'] === 1;
            $qty          = (float) ($it['qty'] ?? 0);
            $qty          = $allowDecimal ? round($qty, 2) : (float) ceil($qty - 1e-9);
            if ($qty <= 0) {
                return ['error' => 'Jumlah restock harus lebih dari 0 untuk ' . $prod['name'] . '.'];
            }

            $editable[] = [
                'product_id'     => $pid,
                'sku'            => (string) $prod['sku'],
                'name'           => (string) $prod['name'],
                'unit_name'      => (string) $prod['unit_name'],
                'allow_decimal'  => $allowDecimal,
                'current_qty'    => (float) $prod['current_qty'],
                'qty'            => $qty,
                'purchase_price' => (float) ($prod['purchase_price'] ?? 0),
                'reason'         => mb_substr(trim((string) ($it['reason'] ?? '')), 0, 120),
            ];
        }

        $totalCost    = array_sum(array_map(static fn (array $e): float => $e['qty'] * $e['purchase_price'], $editable));
        $summaryLines = [
            'Gudang: ' . $warehouse['name'] . ' (' . $warehouse['code'] . ')',
            count($editable) . ' produk · estimasi biaya Rp ' . number_format($totalCost, 0, ',', '.'),
        ];
        if ($notes !== '') {
            $summaryLines[] = 'Catatan: ' . $notes;
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'restock_plan',
            'Draft Pesanan Restock',
            $summaryLines,
            [
                'warehouse_id' => $warehouseId,
                'items'        => $editable,
                'notes'        => $notes,
                'source'       => 'chat',
            ],
            ['editable_items' => $editable]
        );

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'instruction'    => 'Sampaikan bahwa draft pesanan siap. Pengguna bisa mencentang produk dan mengubah jumlah di kartu. Jelaskan bahwa menyetujui berarti membuat pesanan pembelian; stok baru bertambah saat barang diterima di menu Pesanan.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareStockTransaction(array $args, int $userId, int $tenantId): array
    {
        $type        = trim((string) ($args['type'] ?? ''));
        $warehouseId = (int) ($args['warehouse_id'] ?? 0);
        $rawItems    = is_array($args['items'] ?? null) ? $args['items'] : [];
        $txDate      = trim((string) ($args['transaction_date'] ?? date('Y-m-d')));
        $notes       = trim((string) ($args['notes'] ?? ''));
        $reason      = null;
        if ($type === TransactionType::ADJUSTMENT) {
            $reason = trim((string) ($args['reason'] ?? ''));
            if ($reason === '') {
                $reason = AdjustmentReason::STOCK_OPNAME;
            }
            if (! in_array($reason, AdjustmentReason::ALL, true)) {
                return ['error' => 'Alasan penyesuaian harus salah satu dari: ' . implode(', ', AdjustmentReason::ALL) . '.'];
            }
        }

        $permMap = [
            TransactionType::IN         => 'stock.in',
            TransactionType::OUT        => 'stock.out',
            TransactionType::ADJUSTMENT => 'stock.adjust',
        ];
        if (! isset($permMap[$type])) {
            return ['error' => 'Tipe transaksi harus in, out, atau adjustment.'];
        }
        if (! $this->permissions->hasPermission($userId, $permMap[$type], $tenantId)) {
            return ['error' => 'Anda tidak memiliki izin untuk tipe transaksi ' . $type . '.'];
        }
        if (! $this->permissions->hasWarehouseAccess($userId, $warehouseId, $tenantId)) {
            return ['error' => 'Anda tidak memiliki akses ke gudang tersebut.'];
        }
        if ($rawItems === []) {
            return ['error' => 'Daftar item transaksi tidak boleh kosong.'];
        }

        $db        = Database::connect();
        $warehouse = $db->table('warehouses')
            ->select('id, code, name')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->where('archived_at IS NULL', null, false)
            ->get()
            ->getRowArray();
        if (! is_array($warehouse)) {
            return ['error' => 'Gudang tidak ditemukan atau sudah diarsipkan.'];
        }

        $productIds = array_values(array_unique(array_filter(array_map(
            static fn ($it): int => (int) ($it['product_id'] ?? 0),
            $rawItems
        ))));
        if ($productIds === []) {
            return ['error' => 'product_id tidak valid.'];
        }

        $products = $db->table('products p')
            ->select('p.id, p.sku, p.name, p.purchase_price, p.selling_price, u.name AS unit_name, u.allow_decimal')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('p.tenant_id', $tenantId)
            ->where('p.archived_at IS NULL', null, false)
            ->whereIn('p.id', $productIds)
            ->get()
            ->getResultArray();
        $byId = [];
        foreach ($products as $p) {
            $byId[(int) $p['id']] = $p;
        }

        $resolvedItems = [];
        $summaryLines  = [
            'Gudang: ' . $warehouse['name'] . ' (' . $warehouse['code'] . ')',
            'Tanggal: ' . $txDate,
        ];

        foreach ($rawItems as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            if (! isset($byId[$pid])) {
                return ['error' => 'Produk ID ' . $pid . ' tidak ditemukan atau diarsipkan.'];
            }
            $prod = $byId[$pid];
            if (($mismatch = self::productMismatch($it, $prod)) !== null) {
                return ['error' => $mismatch];
            }
            $qty  = (float) ($it['qty'] ?? 0);
            if ($type === TransactionType::ADJUSTMENT) {
                if ($qty < 0) {
                    return ['error' => 'Jumlah stok opname tidak boleh negatif untuk ' . $prod['name'] . '.'];
                }
            } elseif ($qty <= 0) {
                return ['error' => 'Jumlah barang harus lebih dari 0 untuk ' . $prod['name'] . '.'];
            }

            $itemPayload = [
                'product_id' => $pid,
                'quantity'   => (string) $qty,
            ];
            $priceText = '';
            if ($type === TransactionType::OUT && isset($it['unit_price'])) {
                $itemPayload['unit_price'] = (string) ((float) $it['unit_price']);
                $priceText                 = ' @ Rp ' . number_format((float) $it['unit_price'], 0, ',', '.');
            }

            $resolvedItems[] = $itemPayload;
            $qtyLabel        = $type === TransactionType::ADJUSTMENT ? 'Stok fisik = ' . $qty : 'Qty: ' . $qty;
            $summaryLines[]  = '• ' . $prod['name'] . ' (' . $prod['sku'] . ') — ' . $qtyLabel . ' ' . $prod['unit_name'] . $priceText;
        }

        if ($reason !== null) {
            $summaryLines[] = 'Alasan: ' . (AdjustmentReason::labels()[$reason] ?? $reason);
        }
        if ($notes !== '') {
            $summaryLines[] = 'Catatan: ' . $notes;
        }

        $typeLabels = [
            TransactionType::IN         => 'Draft Transaksi Stok Masuk',
            TransactionType::OUT        => 'Draft Transaksi Stok Keluar',
            TransactionType::ADJUSTMENT => 'Draft Stok Opname (Penyesuaian)',
        ];

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'stock_transaction',
            $typeLabels[$type],
            $summaryLines,
            [
                'type'         => $type,
                'warehouse_id' => $warehouseId,
                'items'        => $resolvedItems,
                'meta'         => [
                    'transaction_date' => $txDate,
                    'notes'            => $notes !== '' ? $notes : null,
                    'reason'           => $reason,
                ],
            ]
        );

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'instruction'    => 'Tampilkan ringkasan draft ini kepada pengguna dan minta mereka menekan tombol Konfirmasi & Simpan.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareUpdateMinStock(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengubah batas minimum stok.'];
        }

        $warehouseId = (int) ($args['warehouse_id'] ?? 0);
        $productId   = (int) ($args['product_id'] ?? 0);
        $minStock    = (float) ($args['min_stock'] ?? -1);
        if ($minStock < 0) {
            return ['error' => 'Nilai minimum stok harus >= 0.'];
        }

        $db        = Database::connect();
        $warehouse = $db->table('warehouses')->select('id, code, name')->where('tenant_id', $tenantId)->where('id', $warehouseId)->where('archived_at IS NULL', null, false)->get()->getRowArray();
        $product   = $db->table('products')->select('id, sku, name')->where('tenant_id', $tenantId)->where('id', $productId)->where('archived_at IS NULL', null, false)->get()->getRowArray();

        if (! is_array($warehouse) || ! is_array($product)) {
            return ['error' => 'Gudang atau produk tidak ditemukan.'];
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'update_min_stock',
            'Draft Ubah Minimum Stok',
            [
                'Gudang: ' . $warehouse['name'] . ' (' . $warehouse['code'] . ')',
                'Produk: ' . $product['name'] . ' (' . $product['sku'] . ')',
                'Minimum Stok Baru: ' . $minStock,
            ],
            [
                'warehouse_id' => $warehouseId,
                'product_id'   => $productId,
                'min_stock'    => (string) $minStock,
            ]
        );

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'instruction'    => 'Minta Owner menekan tombol Konfirmasi & Simpan untuk menerapkan perubahan.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareCreateProduct(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat menambahkan produk baru.'];
        }

        $name          = trim((string) ($args['name'] ?? ''));
        $unitId        = (int) ($args['unit_id'] ?? 0);
        $categoryId    = isset($args['category_id']) && (int) $args['category_id'] > 0 ? (int) $args['category_id'] : null;
        $sku           = strtoupper(trim((string) ($args['sku'] ?? '')));
        $purchasePrice = max(0, (float) ($args['purchase_price'] ?? 0));
        $sellingPrice  = max(0, (float) ($args['selling_price'] ?? 0));
        $minStock      = max(0, (float) ($args['default_min_stock'] ?? 0));

        if ($name === '' || $unitId <= 0) {
            return ['error' => 'Nama produk dan unit_id wajib diisi.'];
        }

        $productSvc = new ProductService();
        $skuAuto    = $sku === '';
        if ($skuAuto) {
            $sku = $productSvc->suggestSku();
        } else {
            // SKU wajib unik: tolak SKU yang sudah dipakai produk atau draft lain, beri saran pengganti.
            if (mb_strlen($sku) > 64) {
                return ['error' => 'SKU maksimal 64 karakter.'];
            }
            $taken = $productSvc->findBySku($sku);
            if ($taken !== null || $productSvc->isSkuReserved($sku)) {
                $owner = $taken !== null ? 'produk "' . $taken['name'] . '"' : 'draft produk lain yang belum dikonfirmasi';
                $suggest = $productSvc->suggestSku();

                return [
                    'error'         => 'SKU ' . $sku . ' sudah dipakai ' . $owner . '. SKU wajib unik. Panggil ulang tool ini tanpa sku agar dibuat otomatis, atau gunakan SKU lain (saran: ' . $suggest . ').',
                    'suggested_sku' => $suggest,
                ];
            }
        }

        $db   = Database::connect();
        $unit = $db->table('units')->select('id, name')->where('tenant_id', $tenantId)->where('id', $unitId)->where('archived_at IS NULL', null, false)->get()->getRowArray();
        if (! is_array($unit)) {
            return ['error' => 'Satuan tidak ditemukan.'];
        }

        $catName = '-';
        if ($categoryId !== null) {
            $cat = $db->table('categories')->select('id, name')->where('tenant_id', $tenantId)->where('id', $categoryId)->where('archived_at IS NULL', null, false)->get()->getRowArray();
            if (! is_array($cat)) {
                return ['error' => 'Kategori tidak ditemukan.'];
            }
            $catName = (string) $cat['name'];
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'create_product',
            'Draft Produk Baru',
            [
                'Nama: ' . $name,
                'SKU: ' . $sku,
                'Satuan: ' . $unit['name'] . ' | Kategori: ' . $catName,
                'Harga Beli: Rp ' . number_format($purchasePrice, 0, ',', '.') . ' | Harga Jual: Rp ' . number_format($sellingPrice, 0, ',', '.'),
            ],
            [
                'name'              => $name,
                'sku'               => $sku,
                'sku_auto'          => $skuAuto,
                'unit_id'           => $unitId,
                'category_id'       => $categoryId,
                'purchase_price'    => (string) $purchasePrice,
                'selling_price'     => (string) $sellingPrice,
                'default_min_stock' => (string) $minStock,
            ]
        );

        $productSvc->reserveSku($sku);

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'sku'            => $sku,
            'instruction'    => 'Minta Owner menekan tombol Konfirmasi & Simpan untuk membuat produk baru. Sebutkan SKU persis seperti di draft (' . $sku . ').',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareUpdateProduct(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengubah data produk.'];
        }

        $productId = (int) ($args['product_id'] ?? 0);
        $existing  = Database::connect()->table('products')
            ->where('tenant_id', $tenantId)
            ->where('id', $productId)
            ->get()
            ->getRowArray();

        if (! is_array($existing)) {
            return ['error' => 'Produk tidak ditemukan.'];
        }

        $name          = isset($args['name']) ? trim((string) $args['name']) : (string) $existing['name'];
        $sku           = isset($args['sku']) ? strtoupper(trim((string) $args['sku'])) : (string) $existing['sku'];
        $barcode       = array_key_exists('barcode', $args) ? $args['barcode'] : $existing['barcode'];
        $categoryId    = array_key_exists('category_id', $args) ? $args['category_id'] : $existing['category_id'];
        $unitId        = isset($args['unit_id']) ? (int) $args['unit_id'] : (int) $existing['unit_id'];
        $purchasePrice = isset($args['purchase_price']) ? max(0, (float) $args['purchase_price']) : (float) $existing['purchase_price'];
        $sellingPrice  = isset($args['selling_price']) ? max(0, (float) $args['selling_price']) : (float) $existing['selling_price'];
        $minStock      = isset($args['default_min_stock']) ? max(0, (float) $args['default_min_stock']) : (float) $existing['default_min_stock'];
        $description   = array_key_exists('description', $args) ? $args['description'] : $existing['description'];

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'update_product',
            'Draft Edit Produk: ' . $existing['name'],
            [
                'Nama: ' . $existing['name'] . ' → ' . $name,
                'SKU: ' . $sku,
                'Harga Beli: Rp ' . number_format($purchasePrice, 0, ',', '.') . ' | Harga Jual: Rp ' . number_format($sellingPrice, 0, ',', '.'),
            ],
            [
                'id'                => $productId,
                'name'              => $name,
                'sku'               => $sku,
                'barcode'           => $barcode,
                'category_id'       => $categoryId,
                'unit_id'           => $unitId,
                'purchase_price'    => (string) $purchasePrice,
                'selling_price'     => (string) $sellingPrice,
                'default_min_stock' => (string) $minStock,
                'description'       => $description,
            ]
        );

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'instruction'    => 'Minta Owner menekan tombol Konfirmasi & Simpan untuk memperbarui produk.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareCreateWarehouse(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat menambahkan gudang baru.'];
        }

        $name    = trim((string) ($args['name'] ?? ''));
        $code    = strtoupper(trim((string) ($args['code'] ?? '')));
        $address = trim((string) ($args['address'] ?? ''));
        $phone   = trim((string) ($args['phone'] ?? ''));

        if ($name === '') {
            return ['error' => 'Nama gudang wajib diisi.'];
        }

        if ($code === '') {
            $code = (new WarehouseService())->suggestCode();
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'create_warehouse',
            'Draft Gudang Baru',
            [
                'Nama: ' . $name . ' (' . $code . ')',
                'Alamat: ' . ($address !== '' ? $address : '-'),
            ],
            [
                'name'    => $name,
                'code'    => $code,
                'address' => $address !== '' ? $address : null,
                'phone'   => $phone !== '' ? $phone : null,
            ]
        );

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'instruction'    => 'Minta Owner menekan tombol Konfirmasi & Simpan untuk membuat gudang baru.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareUpdateWarehouse(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengubah data gudang.'];
        }

        $warehouseId = (int) ($args['warehouse_id'] ?? 0);
        $existing    = Database::connect()->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->get()
            ->getRowArray();

        if (! is_array($existing)) {
            return ['error' => 'Gudang tidak ditemukan.'];
        }

        $name     = isset($args['name']) ? trim((string) $args['name']) : (string) $existing['name'];
        $code     = isset($args['code']) ? strtoupper(trim((string) $args['code'])) : (string) $existing['code'];
        $address  = array_key_exists('address', $args) ? $args['address'] : $existing['address'];
        $phone    = array_key_exists('phone', $args) ? $args['phone'] : $existing['phone'];
        $isActive = isset($args['is_active']) ? (int) $args['is_active'] : (int) $existing['is_active'];

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'update_warehouse',
            'Draft Edit Gudang: ' . $existing['name'],
            [
                'Nama: ' . $existing['name'] . ' → ' . $name,
                'Kode: ' . $code . ' | Status: ' . ($isActive === 1 ? 'Aktif' : 'Nonaktif'),
            ],
            [
                'id'        => $warehouseId,
                'name'      => $name,
                'code'      => $code,
                'address'   => $address,
                'phone'     => $phone,
                'is_active' => (string) $isActive,
            ]
        );

        return [
            'status'         => 'pending_confirmation',
            'pending_action' => $pending,
            'instruction'    => 'Minta Owner menekan tombol Konfirmasi & Simpan untuk memperbarui gudang.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareCreateCategory(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat menambahkan kategori.'];
        }

        $name = trim((string) ($args['name'] ?? ''));
        if ($name === '') {
            return ['error' => 'Nama kategori wajib diisi.'];
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'create_category',
            'Draft Kategori Baru',
            ['Nama Kategori: ' . $name],
            ['name' => $name]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareUpdateCategory(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengubah kategori.'];
        }

        $id       = (int) ($args['category_id'] ?? 0);
        $name     = trim((string) ($args['name'] ?? ''));
        $existing = Database::connect()->table('categories')->where('tenant_id', $tenantId)->where('id', $id)->get()->getRowArray();

        if (! is_array($existing) || $name === '') {
            return ['error' => 'Kategori tidak ditemukan atau nama kosong.'];
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'update_category',
            'Draft Edit Kategori',
            ['Nama: ' . $existing['name'] . ' → ' . $name],
            ['id' => $id, 'name' => $name]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareCreateUnit(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat menambahkan satuan.'];
        }

        $name         = trim((string) ($args['name'] ?? ''));
        $allowDecimal = ! empty($args['allow_decimal']) ? 1 : 0;
        if ($name === '') {
            return ['error' => 'Nama satuan wajib diisi.'];
        }

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'create_unit',
            'Draft Satuan Baru',
            ['Nama Satuan: ' . $name . ' (' . ($allowDecimal ? 'Boleh desimal' : 'Bilangan bulat') . ')'],
            ['name' => $name, 'allow_decimal' => $allowDecimal]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareUpdateUnit(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengubah satuan.'];
        }

        $id       = (int) ($args['unit_id'] ?? 0);
        $name     = trim((string) ($args['name'] ?? ''));
        $existing = Database::connect()->table('units')->where('tenant_id', $tenantId)->where('id', $id)->get()->getRowArray();

        if (! is_array($existing) || $name === '') {
            return ['error' => 'Satuan tidak ditemukan atau nama kosong.'];
        }

        $allowDecimal = array_key_exists('allow_decimal', $args)
            ? (! empty($args['allow_decimal']) ? 1 : 0)
            : (int) $existing['allow_decimal'];

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'update_unit',
            'Draft Edit Satuan',
            ['Nama: ' . $existing['name'] . ' → ' . $name],
            ['id' => $id, 'name' => $name, 'allow_decimal' => $allowDecimal]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareArchiveRestore(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat mengarsipkan atau memulihkan master data.'];
        }

        $entityType = trim((string) ($args['entity_type'] ?? ''));
        $action     = trim((string) ($args['action'] ?? ''));
        $id         = (int) ($args['id'] ?? 0);

        $tableMap = [
            'product'   => 'products',
            'warehouse' => 'warehouses',
            'category'  => 'categories',
            'unit'      => 'units',
        ];
        if (! isset($tableMap[$entityType]) || ! in_array($action, ['archive', 'restore'], true)) {
            return ['error' => 'Parameter entity_type atau action tidak valid.'];
        }

        $row = Database::connect()->table($tableMap[$entityType])
            ->select('id, name')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->get()
            ->getRowArray();

        if (! is_array($row)) {
            return ['error' => 'Data ' . $entityType . ' tidak ditemukan.'];
        }

        $verbLabel = $action === 'archive' ? 'Arsipkan' : 'Pulihkan';
        $pending   = $this->actions->createPending(
            $userId,
            $tenantId,
            'archive_restore_entity',
            'Draft ' . $verbLabel . ' ' . ucfirst($entityType),
            [$verbLabel . ': ' . $row['name'] . ' (ID: ' . $id . ')'],
            [
                'entity_type' => $entityType,
                'action'      => $action,
                'id'          => $id,
                'label'       => (string) $row['name'],
            ]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execPrepareReverseTransaction(array $args, int $userId, int $tenantId, string $userRole): array
    {
        if ($userRole !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang berhak melakukan reversal transaksi.'];
        }

        // `reference_number` diterima demi kompatibilitas dengan percakapan lama.
        $ref    = trim((string) ($args['transaction_no'] ?? $args['reference_number'] ?? ''));
        $reason = trim((string) ($args['reason_notes'] ?? ''));

        if ($ref === '' || $reason === '') {
            return ['error' => 'transaction_no dan reason_notes wajib diisi.'];
        }

        $db = Database::connect();
        $tx = $db->table('stock_transactions')
            ->select('id, transaction_no, reference_no, type, transaction_date, status, warehouse_id')
            ->where('tenant_id', $tenantId)
            ->where('transaction_no', $ref)
            ->get()
            ->getRowArray();

        if (! is_array($tx)) {
            // Cocokkan dengan nomor dokumen luar; tolak bila ambigu.
            $matches = $db->table('stock_transactions')
                ->select('id, transaction_no, reference_no, type, transaction_date, status, warehouse_id')
                ->where('tenant_id', $tenantId)
                ->where('reference_no', $ref)
                ->get(3)
                ->getResultArray();
            if (count($matches) > 1) {
                return ['error' => 'Nomor ' . $ref . ' dipakai oleh beberapa transaksi (' . implode(', ', array_column($matches, 'transaction_no')) . '). Sebutkan nomor transaksinya.'];
            }
            $tx = $matches[0] ?? null;
        }

        if (! is_array($tx)) {
            return ['error' => 'Transaksi dengan nomor ' . $ref . ' tidak ditemukan. Ambil transaction_no dari list_recent_transactions.'];
        }
        if ($tx['type'] === TransactionType::REVERSAL) {
            return ['error' => 'Transaksi ' . $tx['transaction_no'] . ' adalah reversal dan tidak bisa dibatalkan lagi.'];
        }
        if ($tx['status'] !== 'posted') {
            return ['error' => 'Transaksi ' . $tx['transaction_no'] . ' sudah dibatalkan sebelumnya.'];
        }
        if (! $this->permissions->hasWarehouseAccess($userId, (int) $tx['warehouse_id'], $tenantId)) {
            return ['error' => 'Anda tidak memiliki akses ke gudang transaksi ini.'];
        }

        $typeLabels = [
            TransactionType::IN         => 'stok masuk',
            TransactionType::OUT        => 'stok keluar',
            TransactionType::ADJUSTMENT => 'penyesuaian',
        ];

        $pending = $this->actions->createPending(
            $userId,
            $tenantId,
            'reverse_transaction',
            'Draft Reversal Transaksi: ' . $tx['transaction_no'],
            array_values(array_filter([
                'No. Transaksi: ' . $tx['transaction_no'] . ' (' . ($typeLabels[$tx['type']] ?? $tx['type']) . ', ' . $tx['transaction_date'] . ')',
                ! empty($tx['reference_no']) ? 'No. Dokumen: ' . $tx['reference_no'] : null,
                'Alasan Reversal: ' . $reason,
            ])),
            [
                'transaction_id' => (int) $tx['id'],
                'transaction_no' => (string) $tx['transaction_no'],
                'reason_notes'   => $reason,
            ]
        );

        return ['status' => 'pending_confirmation', 'pending_action' => $pending];
    }

    /**
     * Buat PDF kartu stok resmi (template yang sama dengan ekspor web) dan kirim ke WhatsApp peminta.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execSendStockCardPdf(array $args, int $userId, int $tenantId): array
    {
        if ($this->whatsappRecipient === '') {
            return ['error' => 'Pengiriman berkas hanya tersedia lewat WhatsApp.'];
        }
        if (! $this->permissions->hasPermission($userId, 'report.view', $tenantId)) {
            return ['error' => 'Akses ditolak: butuh izin report.view'];
        }

        $wid      = (int) ($args['warehouse_id'] ?? 0);
        $pid      = (int) ($args['product_id'] ?? 0);
        $dateFrom = isset($args['date_from']) && $args['date_from'] !== '' ? (string) $args['date_from'] : null;
        $dateTo   = isset($args['date_to']) && $args['date_to'] !== '' ? (string) $args['date_to'] : null;
        foreach ([$dateFrom, $dateTo] as $date) {
            if ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                return ['error' => 'Format tanggal harus YYYY-MM-DD.'];
            }
        }

        // perPage 0: semua pergerakan, sama seperti ekspor PDF di web.
        $card = (new ReportService($this->permissions))->stockCard($userId, $wid, $pid, $dateFrom, $dateTo, $tenantId, 1, 0);
        if ($card['product'] === null || $card['warehouse'] === null) {
            return ['error' => 'Produk atau gudang tidak ditemukan / tidak dapat diakses.'];
        }

        $tenantRow  = Database::connect()->table('tenants')->select('name')->where('id', $tenantId)->get()->getRowArray();
        $tenantName = is_array($tenantRow) && ($tenantRow['name'] ?? '') !== '' ? (string) $tenantRow['name'] : 'Agenstok';

        helper('format');
        $html = view('reports/stock_card_pdf', [
            'card'       => $card,
            'tenantName' => $tenantName,
            'dateFrom'   => $dateFrom ?? '',
            'dateTo'     => $dateTo ?? '',
        ]);

        try {
            $dompdf = new \Dompdf\Dompdf(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => false]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            $pdf = (string) $dompdf->output();
        } catch (\Throwable $e) {
            log_message('error', 'Gagal membuat PDF kartu stok: ' . $e->getMessage());

            return ['error' => 'PDF kartu stok gagal dibuat. Coba lagi sebentar lagi.'];
        }

        $sku      = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $card['product']['sku']) ?? '', '-');
        $fileName = 'kartu-stok-' . ($sku !== '' ? $sku : (string) $pid) . '.pdf';
        $caption  = trim((string) ($args['caption'] ?? ''));
        if ($caption === '') {
            $caption = 'Kartu stok ' . $card['product']['name'] . ' di ' . $card['warehouse']['name'] . '.';
        }

        $gateway = $this->gateway ?? new WhatsAppGateway();
        $res     = $gateway->sendDocument(
            $tenantId,
            $this->whatsappRecipient,
            base64_encode($pdf),
            $fileName,
            'application/pdf',
            $caption
        );
        if (! ($res['ok'] ?? false)) {
            return ['error' => (string) ($res['error'] ?? 'Berkas gagal dikirim.')];
        }

        return [
            'ok'        => true,
            'sent'      => true,
            'file_name' => $fileName,
            'message'   => 'PDF kartu stok ' . $card['product']['name'] . ' sudah dikirim ke WhatsApp pengguna.',
        ];
    }

    /**
     * Buat PDF laporan (Dompdf) dan kirim ke WhatsApp peminta.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function execSendWhatsAppFile(array $args, int $tenantId): array
    {
        if ($this->whatsappRecipient === '') {
            return ['error' => 'Pengiriman berkas hanya tersedia lewat WhatsApp.'];
        }
        $title   = trim((string) ($args['title'] ?? ''));
        $content = trim((string) ($args['content'] ?? ''));
        if ($title === '' || $content === '' || strlen($content) > 20000) {
            return ['error' => 'Judul dan isi laporan wajib diisi (isi maks 20.000 karakter).'];
        }

        $lines = array_map(
            static fn (string $line): string => '<p>' . esc(trim($line)) . '</p>',
            array_filter(explode("\n", $content), static fn (string $line): bool => trim($line) !== '')
        );
        $html = '<html><head><meta charset="utf-8"><style>'
            . 'body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#14201a}'
            . 'h1{font-size:18px;margin:0 0 4px}.meta{color:#5b6b62;font-size:11px;margin-bottom:14px}'
            . 'p{margin:0 0 6px;line-height:1.5}</style></head><body>'
            . '<h1>' . esc($title) . '</h1>'
            . '<div class="meta">Agenstok &middot; ' . date('d-m-Y H:i') . ' WIB</div>'
            . implode('', $lines)
            . '</body></html>';

        try {
            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4');
            $dompdf->render();
            $pdf = (string) $dompdf->output();
        } catch (\Throwable $e) {
            log_message('error', 'Gagal membuat PDF laporan: ' . $e->getMessage());

            return ['error' => 'PDF gagal dibuat. Coba lagi sebentar lagi.'];
        }

        $fileName = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)) ?? '', '-') . '.pdf';
        $gateway  = $this->gateway ?? new WhatsAppGateway();
        $res      = $gateway->sendDocument(
            $tenantId,
            $this->whatsappRecipient,
            base64_encode($pdf),
            $fileName === '.pdf' ? 'laporan.pdf' : $fileName,
            'application/pdf',
            trim((string) ($args['caption'] ?? ''))
        );
        if (! ($res['ok'] ?? false)) {
            return ['error' => (string) ($res['error'] ?? 'Berkas gagal dikirim.')];
        }

        return ['ok' => true, 'sent' => true, 'file_name' => $fileName, 'message' => 'PDF ' . $title . ' sudah dikirim ke WhatsApp pengguna.'];
    }
}
