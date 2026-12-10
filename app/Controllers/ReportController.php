<?php

namespace App\Controllers;

use App\Libraries\PermissionService;
use App\Libraries\ReportService;
use App\Models\ProductModel;
use CodeIgniter\HTTP\ResponseInterface;

class ReportController extends BaseController
{
    public function stock(): string|ResponseInterface
    {
        helper('format');

        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $status      = (string) ($this->request->getGet('status') ?? '');
        $page        = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage     = $this->resolvePerPage();
        $reportSvc   = new ReportService();

        if ($this->request->getGet('export') === 'csv') {
            $rows    = $reportSvc->currentStock($userId, $warehouseId > 0 ? $warehouseId : null, $status);
            $csvRows = array_map(static fn (array $r): array => [
                (string) $r['warehouse_code'],
                (string) $r['warehouse_name'],
                (string) $r['sku'],
                (string) $r['product_name'],
                (string) $r['quantity'],
                (string) $r['min_stock'],
                (string) $r['unit_name'],
                (string) $r['stock_status'],
            ], $rows);

            return $this->csvResponse('laporan-stok.csv', ['Kode Gudang', 'Gudang', 'SKU', 'Produk', 'Stok', 'Min Stok', 'Satuan', 'Status'], $csvRows);
        }

        $result = $reportSvc->currentStockPaginated($userId, $warehouseId > 0 ? $warehouseId : null, $status, $page, $perPage);

        return view('reports/stock', [
            'title'       => 'Laporan Stok Saat Ini',
            'rows'        => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'perPage'     => $result['per_page'],
            'warehouses'  => (new PermissionService())->getAccessibleWarehouses($userId),
            'warehouseId' => $warehouseId,
            'status'      => $status,
        ]);
    }

    public function stockCard(): string|ResponseInterface
    {
        helper('format');

        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $productId   = (int) ($this->request->getGet('product_id') ?? 0);
        $dateFrom    = (string) ($this->request->getGet('date_from') ?? '');
        $dateTo      = (string) ($this->request->getGet('date_to') ?? '');
        $page        = max(1, (int) ($this->request->getGet('page') ?? 1));
        $export      = $this->request->getGet('export');

        $reportSvc = new ReportService();
        $perPage   = in_array($export, ['pdf', 'csv'], true) ? 0 : $this->resolvePerPage();
        $card      = $reportSvc->stockCard($userId, $warehouseId, $productId, $dateFrom, $dateTo, null, $page, $perPage);

        if ($export === 'pdf' && $card['product'] !== null) {
            $html = view('reports/stock_card_pdf', [
                'card'       => $card,
                'tenantName' => (string) (\App\Libraries\TenantContext::tenant()['name'] ?? 'Stokpedia'),
                'dateFrom'   => $dateFrom,
                'dateTo'     => $dateTo,
            ]);

            $dompdf = new \Dompdf\Dompdf(['isHtml5ParserEnabled' => true]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            $filename = 'kartu-stok-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $card['product']['sku']) . '.pdf';

            return $this->response
                ->setHeader('Content-Type', 'application/pdf')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setBody((string) $dompdf->output());
        }

        if ($export === 'csv' && $card['product'] !== null) {
            $csvRows = array_map(static fn (array $m): array => [
                (string) $m['transaction_date'],
                (string) $m['qty_before'],
                (string) $m['qty_in'],
                (string) $m['qty_out'],
                (string) $m['qty_after'],
                (string) $m['unit_price'],
                (string) $m['total_value'],
                (string) $m['profit_loss'],
                (string) ($m['notes'] ?? $m['line_notes'] ?? ''),
            ], $card['movements']);

            return $this->csvResponse(
                'kartu-stok-' . $card['product']['sku'] . '.csv',
                ['Tanggal', 'Stock Awal', 'Masuk', 'Keluar', 'Sisa', 'Harga Satuan', 'Total Nilai', 'Laba / Rugi', 'Catatan'],
                $csvRows
            );
        }

        return view('reports/stock_card', [
            'title'       => 'Laporan Kartu Stok',
            'card'        => $card,
            'tenantName'  => (string) (\App\Libraries\TenantContext::tenant()['name'] ?? 'Stokpedia'),
            'warehouses'  => (new PermissionService())->getAccessibleWarehouses($userId),
            'products'    => (new ProductModel())->select('id, sku, name')->where('archived_at IS NULL', null, false)->orderBy('name', 'ASC')->findAll(),
            'warehouseId' => $warehouseId,
            'productId'   => $productId,
            'dateFrom'    => $dateFrom,
            'dateTo'      => $dateTo,
        ]);
    }

    public function movements(): string|ResponseInterface
    {
        helper('format');

        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $dateFrom    = (string) ($this->request->getGet('date_from') ?? '');
        $dateTo      = (string) ($this->request->getGet('date_to') ?? '');
        $page        = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage     = $this->resolvePerPage();

        $reportSvc = new ReportService();

        if ($this->request->getGet('export') === 'csv') {
            $rows    = $reportSvc->movementSummary($userId, $warehouseId > 0 ? $warehouseId : null, $dateFrom, $dateTo);
            $csvRows = array_map(static fn (array $r): array => [
                (string) $r['sku'],
                (string) $r['product_name'],
                (string) $r['total_in'],
                (string) $r['total_out'],
                (string) $r['unit_name'],
            ], $rows);

            return $this->csvResponse('rekap-pergerakan-stok.csv', ['SKU', 'Produk', 'Total Masuk', 'Total Keluar', 'Satuan'], $csvRows);
        }

        $result = $reportSvc->movementSummaryPaginated($userId, $warehouseId > 0 ? $warehouseId : null, $dateFrom, $dateTo, $page, $perPage);

        return view('reports/movements', [
            'title'       => 'Rekap Pergerakan Stok',
            'rows'        => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'perPage'     => $result['per_page'],
            'warehouses'  => (new PermissionService())->getAccessibleWarehouses($userId),
            'warehouseId' => $warehouseId,
            'dateFrom'    => $dateFrom,
            'dateTo'      => $dateTo,
        ]);
    }

    public function lowStock(): string|ResponseInterface
    {
        helper('format');

        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $page        = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage     = $this->resolvePerPage();
        $reportSvc   = new ReportService();

        if ($this->request->getGet('export') === 'csv') {
            $rows    = $reportSvc->lowStock($userId, $warehouseId > 0 ? $warehouseId : null);
            $csvRows = array_map(static fn (array $r): array => [
                (string) $r['warehouse_code'],
                (string) $r['warehouse_name'],
                (string) $r['sku'],
                (string) $r['product_name'],
                (string) $r['quantity'],
                (string) $r['min_stock'],
                (string) $r['unit_name'],
                (string) $r['stock_status'],
            ], $rows);

            return $this->csvResponse('laporan-stok-menipis.csv', ['Kode Gudang', 'Gudang', 'SKU', 'Produk', 'Stok', 'Min Stok', 'Satuan', 'Status'], $csvRows);
        }

        $result = $reportSvc->lowStockPaginated($userId, $warehouseId > 0 ? $warehouseId : null, $page, $perPage);

        return view('reports/low_stock', [
            'title'       => 'Laporan Produk Menipis & Habis',
            'rows'        => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'perPage'     => $result['per_page'],
            'warehouses'  => (new PermissionService())->getAccessibleWarehouses($userId),
            'warehouseId' => $warehouseId,
        ]);
    }

    /**
     * @param list<string>       $headers
     * @param list<list<string>> $rows
     */
    private function csvResponse(string $filename, array $headers, array $rows): ResponseInterface
    {
        $safeFilename = preg_replace('/[^A-Za-z0-9_.-]+/', '-', $filename) ?: 'export.csv';
        $csv          = (new ReportService())->toCsv($headers, $rows);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $safeFilename . '"')
            ->setBody($csv);
    }
}
