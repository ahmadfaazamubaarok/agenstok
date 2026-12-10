<?php

namespace App\Controllers;

use App\Enums\AdjustmentReason;
use App\Enums\TransactionType;
use App\Libraries\PermissionService;
use App\Libraries\StockService;
use App\Libraries\TenantContext;
use App\Libraries\TransactionQueryService;
use App\Models\ProductModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

class TransactionController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $userId  = (int) session()->get('auth_user_id');
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = $this->resolvePerPage();
        $filters = [
            'date_from'    => (string) ($this->request->getGet('date_from') ?? ''),
            'date_to'      => (string) ($this->request->getGet('date_to') ?? ''),
            'type'         => (string) ($this->request->getGet('type') ?? ''),
            'warehouse_id' => (string) ($this->request->getGet('warehouse_id') ?? ''),
            'product_id'   => (string) ($this->request->getGet('product_id') ?? ''),
            'created_by'   => (string) ($this->request->getGet('created_by') ?? ''),
        ];

        $result     = (new TransactionQueryService())->listTransactions($userId, $filters, $page, $perPage);
        $warehouses = (new PermissionService())->getAccessibleWarehouses($userId);
        $products   = (new ProductModel())->select('id, sku, name')->where('archived_at IS NULL', null, false)->orderBy('name', 'ASC')->findAll();
        $users      = Database::connect()->table('users')
            ->select('id, name')
            ->where('tenant_id', (int) TenantContext::id())
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();

        $permSvc    = new PermissionService();
        $canCreate  = $permSvc->hasPermission($userId, \App\Enums\PermissionKey::STOCK_IN)
            || $permSvc->hasPermission($userId, \App\Enums\PermissionKey::STOCK_OUT)
            || $permSvc->hasPermission($userId, \App\Enums\PermissionKey::STOCK_ADJUST);

        $todayWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

        return view('transactions/index', [
            'title'        => lang('Transactions.title'),
            'transactions' => $result['items'],
            'total'        => $result['total'],
            'page'         => $result['page'],
            'perPage'      => $result['per_page'],
            'filters'      => $filters,
            'warehouses'   => $warehouses,
            'products'     => $products,
            'users'        => $users,
            'reasons'      => AdjustmentReason::labels(),
            'todayWib'     => $todayWib,
            'formToken'    => $canCreate ? $this->issueFormToken() : '',
        ]);
    }

    public function show(string $uuid): string
    {
        helper('format');

        $userId = (int) session()->get('auth_user_id');
        $detail = (new TransactionQueryService())->findDetailByUuid($userId, $uuid);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Transactions.notFound'));
        }

        return view('transactions/show', [
            'title'       => lang('Transactions.detailTitle') . ' ' . $detail['transaction']['transaction_no'],
            'tx'          => $detail['transaction'],
            'items'       => $detail['items'],
            'reversedBy'  => $detail['reversed_by'],
            'reverses'    => $detail['reverses'],
            'isOwner'     => session()->get('auth_role') === 'owner',
        ]);
    }

    public function newIn(): string
    {
        return $this->renderForm(TransactionType::IN);
    }

    public function newOut(): string
    {
        return $this->renderForm(TransactionType::OUT);
    }

    public function newAdjustment(): string
    {
        return $this->renderForm(TransactionType::ADJUSTMENT);
    }

    public function postIn(): RedirectResponse
    {
        return $this->handlePost(TransactionType::IN);
    }

    public function postOut(): RedirectResponse
    {
        return $this->handlePost(TransactionType::OUT);
    }

    public function postAdjustment(): RedirectResponse
    {
        return $this->handlePost(TransactionType::ADJUSTMENT);
    }

    public function reverse(string $uuid): RedirectResponse
    {
        $userId = (int) session()->get('auth_user_id');
        $detail = (new TransactionQueryService())->findDetailByUuid($userId, $uuid);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Transactions.notFound'));
        }

        $notes  = (string) $this->request->getPost('notes');
        $result = (new StockService())->reverse($userId, (int) $detail['transaction']['id'], $notes);
        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error'] ?? 'Gagal melakukan reversal.');
        }

        $rev = \Config\Database::connect()->table('stock_transactions')
            ->select('uuid')
            ->where('id', (int) $result['transaction_id'])
            ->get()
            ->getRowArray();

        return redirect()->to('/transactions/' . ($rev['uuid'] ?? $uuid))
            ->with('success', lang('Transactions.reversedSuccess') . $result['transaction_no']);
    }

    public function warehouseProducts(): ResponseInterface
    {
        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $search      = (string) ($this->request->getGet('q') ?? '');

        if ($warehouseId <= 0) {
            return $this->response->setJSON(['products' => []]);
        }

        $products = (new TransactionQueryService())->getWarehouseProducts($userId, $warehouseId, $search);

        return $this->response->setJSON(['products' => $products]);
    }

    private function issueFormToken(): string
    {
        $token  = bin2hex(random_bytes(16));
        $tokens = (array) session()->get('stock_form_tokens');
        $tokens[] = $token;
        session()->set('stock_form_tokens', array_slice($tokens, -10));

        return $token;
    }

    private function renderForm(string $type): string
    {
        $userId     = (int) session()->get('auth_user_id');
        $warehouses = (new PermissionService())->getAccessibleWarehouses($userId);
        $token      = $this->issueFormToken();

        $title = match ($type) {
            TransactionType::IN         => lang('Transactions.inTitle'),
            TransactionType::OUT        => lang('Transactions.outTitle'),
            TransactionType::ADJUSTMENT => lang('Transactions.adjustmentTitle'),
            default                     => 'Transaksi Stok',
        };

        $todayWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

        return view('transactions/form', [
            'title'      => $title,
            'type'       => $type,
            'warehouses' => $warehouses,
            'reasons'    => AdjustmentReason::labels(),
            'todayWib'   => $todayWib,
            'formToken'  => $token,
        ]);
    }

    private function handlePost(string $type): RedirectResponse
    {
        $submittedToken = (string) $this->request->getPost('form_submission_token');
        $tokens         = (array) session()->get('stock_form_tokens');
        $idx            = array_search($submittedToken, $tokens, true);

        if ($submittedToken === '' || $idx === false) {
            return redirect()->back()->withInput()->with('error', lang('Transactions.duplicateSubmit'));
        }

        unset($tokens[$idx]);
        session()->set('stock_form_tokens', array_values($tokens));

        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) $this->request->getPost('warehouse_id');
        $rawItems    = (array) $this->request->getPost('items');

        $items = [];
        foreach ($rawItems as $row) {
            if (! is_array($row) || empty($row['product_id'])) {
                continue;
            }
            $items[] = [
                'product_id'  => (int) $row['product_id'],
                'quantity'    => $row['quantity'] ?? '',
                'counted_qty' => $row['quantity'] ?? '',
                'unit_price'  => $row['unit_price'] ?? null,
                'line_notes'  => $row['line_notes'] ?? null,
            ];
        }

        $result = (new StockService())->post($userId, $type, $warehouseId, $items, [
            'transaction_date' => (string) ($this->request->getPost('transaction_date') ?? ''),
            'reason'           => (string) ($this->request->getPost('reason') ?? ''),
            'reference_no'     => (string) ($this->request->getPost('reference_no') ?? ''),
            'notes'            => (string) ($this->request->getPost('notes') ?? ''),
        ]);

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('error', $result['error'] ?? 'Gagal mencatat transaksi.');
        }

        $tx = \Config\Database::connect()->table('stock_transactions')
            ->select('uuid')
            ->where('id', (int) $result['transaction_id'])
            ->get()
            ->getRowArray();

        return redirect()->to('/transactions/' . ($tx['uuid'] ?? ''))
            ->with('success', lang('Transactions.postedSuccess') . $result['transaction_no']);
    }
}
