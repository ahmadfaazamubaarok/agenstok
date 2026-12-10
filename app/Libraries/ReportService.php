<?php

namespace App\Libraries;

use Config\Database;

class ReportService
{
    private PermissionService $permissions;

    public function __construct(?PermissionService $permissions = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
    }

    /**
     * 1. Current stock report (per warehouse or all accessible warehouses).
     *
     * @return list<array<string, mixed>>
     */
    public function currentStock(int $userId, ?int $warehouseId = null, string $statusFilter = '', ?int $tenantId = null): array
    {
        return $this->currentStockPaginated($userId, $warehouseId, $statusFilter, 1, 0, $tenantId)['items'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function currentStockPaginated(
        int $userId,
        ?int $warehouseId = null,
        string $statusFilter = '',
        int $page = 1,
        int $perPage = 20,
        ?int $tenantId = null
    ): array {
        $tid          = $tenantId ?? (int) TenantContext::id();
        $warehouseIds = $this->resolveFilteredWarehouseIds($userId, $warehouseId, $tid);
        if ($warehouseIds === []) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage];
        }

        $builder = Database::connect()->table('warehouse_stocks ws')
            ->select('ws.warehouse_id, w.code AS warehouse_code, w.name AS warehouse_name, ws.product_id, p.sku, p.name AS product_name, u.name AS unit_name, u.allow_decimal, ws.quantity, ws.min_stock')
            ->join('warehouses w', 'w.tenant_id = ws.tenant_id AND w.id = ws.warehouse_id')
            ->join('products p', 'p.tenant_id = ws.tenant_id AND p.id = ws.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('ws.tenant_id', $tid)
            ->whereIn('ws.warehouse_id', $warehouseIds)
            ->where('w.archived_at IS NULL', null, false)
            ->where('p.archived_at IS NULL', null, false);

        $this->applyStockStatusFilter($builder, 'ws.quantity', 'ws.min_stock', $statusFilter);

        $total = (int) $builder->countAllResults(false);
        $builder->orderBy('w.name', 'ASC')->orderBy('p.name', 'ASC');

        if ($perPage > 0) {
            $offset = max(0, ($page - 1) * $perPage);
            $builder->limit($perPage, $offset);
        }

        $rows = $builder->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['stock_status'] = InventoryService::stockStatus((float) $row['quantity'], (float) $row['min_stock']);
        }
        unset($row);

        return [
            'items'    => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * 2. Stock card (kartu stok) for one product in one warehouse over a date range.
     *
     * @return array{
     *     opening_balance: string,
     *     total_in: string,
     *     total_out: string,
     *     closing_balance: string,
     *     movements: list<array<string, mixed>>,
     *     product: array<string, mixed>|null,
     *     warehouse: array<string, mixed>|null
     * }
     */
    public function stockCard(
        int $userId,
        int $warehouseId,
        int $productId,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?int $tenantId = null,
        int $page = 1,
        int $perPage = 0
    ): array {
        $tid = $tenantId ?? (int) TenantContext::id();
        $empty = [
            'opening_balance'      => '0.000',
            'total_in'             => '0.000',
            'total_out'            => '0.000',
            'closing_balance'      => '0.000',
            'purchase_price'       => '0.00',
            'selling_price'        => '0.00',
            'total_purchase_value' => '0.00',
            'total_sales_value'    => '0.00',
            'total_cogs_value'     => '0.00',
            'total_profit_loss'    => '0.00',
            'closing_stock_value'  => '0.00',
            'total_movements'      => 0,
            'page'                 => $page,
            'per_page'             => $perPage,
            'movements'            => [],
            'product'              => null,
            'warehouse'            => null,
        ];

        if ($warehouseId <= 0 || $productId <= 0) {
            return $empty;
        }

        $warehouse = null;
        foreach ($this->permissions->getAccessibleWarehouses($userId, $tid) as $w) {
            if ((int) $w['id'] === $warehouseId) {
                $warehouse = $w;
                break;
            }
        }
        if ($warehouse === null) {
            return $empty;
        }

        $db      = Database::connect();
        $product = $db->table('products p')
            ->select('p.*, u.name AS unit_name, u.allow_decimal, c.name AS category_name')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->join('categories c', 'c.tenant_id = p.tenant_id AND c.id = p.category_id', 'left')
            ->where('p.tenant_id', $tid)
            ->where('p.id', $productId)
            ->get()
            ->getRowArray();

        if (! is_array($product)) {
            return $empty;
        }

        $openingMilli = 0;
        if ($dateFrom !== null && $dateFrom !== '') {
            $openRow = $db->table('stock_transaction_items sti')
                ->select('COALESCE(SUM(sti.qty_change), 0) AS net_qty')
                ->join('stock_transactions st', 'st.tenant_id = sti.tenant_id AND st.id = sti.transaction_id')
                ->where('sti.tenant_id', $tid)
                ->where('st.warehouse_id', $warehouseId)
                ->where('sti.product_id', $productId)
                ->where('st.transaction_date <', $dateFrom)
                ->get()
                ->getRowArray();
            $openingMilli = (int) round((float) ($openRow['net_qty'] ?? 0) * 1000);
        }

        $purchasePrice = (float) ($product['purchase_price'] ?? 0);
        $sellingPrice  = (float) ($product['selling_price'] ?? 0);

        $builder = $db->table('stock_transaction_items sti')
            ->select('sti.*, st.uuid AS transaction_uuid, st.transaction_no, st.type, st.transaction_date, st.reference_no, st.notes, u.name AS creator_name')
            ->join('stock_transactions st', 'st.tenant_id = sti.tenant_id AND st.id = sti.transaction_id')
            ->join('users u', 'u.tenant_id = st.tenant_id AND u.id = st.created_by')
            ->where('sti.tenant_id', $tid)
            ->where('st.warehouse_id', $warehouseId)
            ->where('sti.product_id', $productId);

        if ($dateFrom !== null && $dateFrom !== '') {
            $builder->where('st.transaction_date >=', $dateFrom);
        }
        if ($dateTo !== null && $dateTo !== '') {
            $builder->where('st.transaction_date <=', $dateTo);
        }

        if ($perPage > 0) {
            $aggBuilder = $db->table('stock_transaction_items sti')
                ->select(
                    'COUNT(*) AS total_rows, '
                    . 'COALESCE(SUM(CASE WHEN sti.qty_change > 0 THEN sti.qty_change ELSE 0 END), 0) AS total_in, '
                    . 'COALESCE(SUM(CASE WHEN sti.qty_change < 0 THEN ABS(sti.qty_change) ELSE 0 END), 0) AS total_out, '
                    . "COALESCE(SUM(CASE WHEN st.type = 'in' THEN sti.qty_change * " . $purchasePrice . " WHEN st.type = 'reversal' AND sti.qty_change < 0 THEN -(ABS(sti.qty_change) * " . $purchasePrice . ') ELSE 0 END), 0) AS total_purchase_value, '
                    . "COALESCE(SUM(CASE WHEN st.type = 'out' THEN ABS(sti.qty_change) * COALESCE(sti.unit_price, " . $sellingPrice . ") WHEN st.type = 'reversal' AND sti.qty_change > 0 THEN -(sti.qty_change * COALESCE(sti.unit_price, " . $sellingPrice . ')) ELSE 0 END), 0) AS total_sales_value, '
                    . "COALESCE(SUM(CASE WHEN st.type = 'out' THEN ABS(sti.qty_change) * " . $purchasePrice . " WHEN st.type = 'reversal' AND sti.qty_change > 0 THEN -(sti.qty_change * " . $purchasePrice . ') ELSE 0 END), 0) AS total_cogs_value, '
                    . "COALESCE(SUM(CASE WHEN st.type = 'out' THEN ABS(sti.qty_change) * (COALESCE(sti.unit_price, " . $sellingPrice . ') - ' . $purchasePrice . ") WHEN st.type = 'adjustment' THEN sti.qty_change * " . $purchasePrice . " WHEN st.type = 'reversal' AND sti.qty_change > 0 THEN -(sti.qty_change * (COALESCE(sti.unit_price, " . $sellingPrice . ') - ' . $purchasePrice . ')) ELSE 0 END), 0) AS total_profit_loss',
                    false
                )
                ->join('stock_transactions st', 'st.tenant_id = sti.tenant_id AND st.id = sti.transaction_id')
                ->where('sti.tenant_id', $tid)
                ->where('st.warehouse_id', $warehouseId)
                ->where('sti.product_id', $productId);

            if ($dateFrom !== null && $dateFrom !== '') {
                $aggBuilder->where('st.transaction_date >=', $dateFrom);
            }
            if ($dateTo !== null && $dateTo !== '') {
                $aggBuilder->where('st.transaction_date <=', $dateTo);
            }

            $aggRow             = $aggBuilder->get()->getRowArray() ?? [];
            $totalMovements     = (int) ($aggRow['total_rows'] ?? 0);
            $inMilli            = (int) round((float) ($aggRow['total_in'] ?? 0) * 1000);
            $outMilli           = (int) round((float) ($aggRow['total_out'] ?? 0) * 1000);
            $totalPurchaseValue = (float) ($aggRow['total_purchase_value'] ?? 0);
            $totalSalesValue    = (float) ($aggRow['total_sales_value'] ?? 0);
            $totalCogsValue     = (float) ($aggRow['total_cogs_value'] ?? 0);
            $totalProfitLoss    = (float) ($aggRow['total_profit_loss'] ?? 0);

            $offset    = max(0, ($page - 1) * $perPage);
            $movements = $builder->orderBy('st.id', 'ASC')->limit($perPage, $offset)->get()->getResultArray();
            $this->enrichStockCardMovements($movements, $purchasePrice, $sellingPrice);
        } else {
            $movements      = $builder->orderBy('st.id', 'ASC')->get()->getResultArray();
            $totalMovements = count($movements);
            $summary        = $this->enrichStockCardMovements($movements, $purchasePrice, $sellingPrice);
            $inMilli        = $summary['in_milli'];
            $outMilli       = $summary['out_milli'];
            $totalPurchaseValue = $summary['total_purchase_value'];
            $totalSalesValue    = $summary['total_sales_value'];
            $totalCogsValue     = $summary['total_cogs_value'];
            $totalProfitLoss    = $summary['total_profit_loss'];
        }

        $closingMilli      = $openingMilli + $inMilli - $outMilli;
        $closingStockValue = ($closingMilli / 1000) * $purchasePrice;

        return [
            'opening_balance'      => number_format($openingMilli / 1000, 3, '.', ''),
            'total_in'             => number_format($inMilli / 1000, 3, '.', ''),
            'total_out'            => number_format($outMilli / 1000, 3, '.', ''),
            'closing_balance'      => number_format($closingMilli / 1000, 3, '.', ''),
            'purchase_price'       => number_format($purchasePrice, 2, '.', ''),
            'selling_price'        => number_format($sellingPrice, 2, '.', ''),
            'total_purchase_value' => number_format($totalPurchaseValue, 2, '.', ''),
            'total_sales_value'    => number_format($totalSalesValue, 2, '.', ''),
            'total_cogs_value'     => number_format($totalCogsValue, 2, '.', ''),
            'total_profit_loss'    => number_format($totalProfitLoss, 2, '.', ''),
            'closing_stock_value'  => number_format($closingStockValue, 2, '.', ''),
            'total_movements'      => $totalMovements,
            'page'                 => $page,
            'per_page'             => $perPage,
            'movements'            => $movements,
            'product'              => $product,
            'warehouse'            => $warehouse,
        ];
    }

    /**
     * 3. Movement summary per product over date range.
     *
     * @return list<array<string, mixed>>
     */
    public function movementSummary(
        int $userId,
        ?int $warehouseId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?int $tenantId = null
    ): array {
        return $this->movementSummaryPaginated($userId, $warehouseId, $dateFrom, $dateTo, 1, 0, $tenantId)['items'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function movementSummaryPaginated(
        int $userId,
        ?int $warehouseId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        int $page = 1,
        int $perPage = 20,
        ?int $tenantId = null
    ): array {
        $tid          = $tenantId ?? (int) TenantContext::id();
        $warehouseIds = $this->resolveFilteredWarehouseIds($userId, $warehouseId, $tid);
        if ($warehouseIds === []) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage];
        }

        $db      = Database::connect();
        $builder = $db->table('stock_transaction_items sti')
            ->select('p.id AS product_id, p.sku, p.name AS product_name, u.name AS unit_name, u.allow_decimal, COALESCE(SUM(CASE WHEN sti.qty_change > 0 THEN sti.qty_change ELSE 0 END), 0) AS total_in, COALESCE(SUM(CASE WHEN sti.qty_change < 0 THEN ABS(sti.qty_change) ELSE 0 END), 0) AS total_out')
            ->join('stock_transactions st', 'st.tenant_id = sti.tenant_id AND st.id = sti.transaction_id')
            ->join('products p', 'p.tenant_id = sti.tenant_id AND p.id = sti.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('sti.tenant_id', $tid)
            ->whereIn('st.warehouse_id', $warehouseIds);

        if ($dateFrom !== null && $dateFrom !== '') {
            $builder->where('st.transaction_date >=', $dateFrom);
        }
        if ($dateTo !== null && $dateTo !== '') {
            $builder->where('st.transaction_date <=', $dateTo);
        }

        $countBuilder = $db->table('stock_transaction_items sti')
            ->select('COUNT(DISTINCT sti.product_id) AS total_rows', false)
            ->join('stock_transactions st', 'st.tenant_id = sti.tenant_id AND st.id = sti.transaction_id')
            ->where('sti.tenant_id', $tid)
            ->whereIn('st.warehouse_id', $warehouseIds);
        if ($dateFrom !== null && $dateFrom !== '') {
            $countBuilder->where('st.transaction_date >=', $dateFrom);
        }
        if ($dateTo !== null && $dateTo !== '') {
            $countBuilder->where('st.transaction_date <=', $dateTo);
        }
        $total = (int) ($countBuilder->get()->getRowArray()['total_rows'] ?? 0);

        $builder->groupBy('p.id, p.sku, p.name, u.name, u.allow_decimal')
            ->orderBy('p.name', 'ASC');

        if ($perPage > 0) {
            $offset = max(0, ($page - 1) * $perPage);
            $builder->limit($perPage, $offset);
        }

        return [
            'items'    => $builder->get()->getResultArray(),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * 4. Low stock & out-of-stock report.
     *
     * @return list<array<string, mixed>>
     */
    public function lowStock(int $userId, ?int $warehouseId = null, ?int $tenantId = null): array
    {
        return $this->lowStockPaginated($userId, $warehouseId, 1, 0, $tenantId)['items'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function lowStockPaginated(
        int $userId,
        ?int $warehouseId = null,
        int $page = 1,
        int $perPage = 20,
        ?int $tenantId = null
    ): array {
        return $this->currentStockPaginated($userId, $warehouseId, 'low_or_out', $page, $perPage, $tenantId);
    }

    /**
     * @param list<string>       $headers
     * @param list<list<string>> $rows
     */
    public function toCsv(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            $safeRow = array_map([$this, 'escapeCsvCell'], $row);
            fputcsv($fp, $safeRow);
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    private function escapeCsvCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (in_array($value[0], ['=', '+', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '@'], true)) {
            return "'" . $value;
        }
        if ($trimmed !== '' && $trimmed[0] === '-' && ! is_numeric($trimmed)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * @param list<array<string, mixed>> $movements
     * @return array{in_milli: int, out_milli: int, total_purchase_value: float, total_sales_value: float, total_cogs_value: float, total_profit_loss: float}
     */
    private function enrichStockCardMovements(array &$movements, float $purchasePrice, float $sellingPrice): array
    {
        $inMilli            = 0;
        $outMilli           = 0;
        $totalPurchaseValue = 0.0;
        $totalSalesValue    = 0.0;
        $totalCogsValue     = 0.0;
        $totalProfitLoss    = 0.0;

        foreach ($movements as &$m) {
            $chgMilli = (int) round((float) $m['qty_change'] * 1000);
            $chg      = $chgMilli / 1000;
            $qtyIn    = $chgMilli > 0 ? $chg : 0.0;
            $qtyOut   = $chgMilli < 0 ? abs($chg) : 0.0;

            if ($chgMilli >= 0) {
                $inMilli += $chgMilli;
            } else {
                $outMilli += abs($chgMilli);
            }

            $txType     = (string) $m['type'];
            $unitPrice  = 0.0;
            $totalValue = 0.0;
            $profitLoss = 0.0;

            if ($txType === 'in') {
                $unitPrice           = $purchasePrice;
                $totalValue          = $qtyIn * $purchasePrice;
                $totalPurchaseValue += $totalValue;
            } elseif ($txType === 'out') {
                $unitPrice        = $m['unit_price'] !== null ? (float) $m['unit_price'] : $sellingPrice;
                $totalValue       = $qtyOut * $unitPrice;
                $cogs             = $qtyOut * $purchasePrice;
                $profitLoss       = $totalValue - $cogs;
                $totalSalesValue += $totalValue;
                $totalCogsValue  += $cogs;
                $totalProfitLoss += $profitLoss;
            } elseif ($txType === 'adjustment') {
                $unitPrice = $purchasePrice;
                if ($chgMilli < 0) {
                    $totalValue       = $qtyOut * $purchasePrice;
                    $profitLoss       = -$totalValue;
                    $totalProfitLoss += $profitLoss;
                } else {
                    $totalValue       = $qtyIn * $purchasePrice;
                    $profitLoss       = $totalValue;
                    $totalProfitLoss += $profitLoss;
                }
            } elseif ($txType === 'reversal') {
                if ($chgMilli > 0) {
                    $unitPrice        = $m['unit_price'] !== null ? (float) $m['unit_price'] : $sellingPrice;
                    $totalValue       = $qtyIn * $unitPrice;
                    $cogs             = $qtyIn * $purchasePrice;
                    $profitLoss       = -($totalValue - $cogs);
                    $totalSalesValue -= $totalValue;
                    $totalCogsValue  -= $cogs;
                    $totalProfitLoss += $profitLoss;
                } else {
                    $unitPrice           = $purchasePrice;
                    $totalValue          = $qtyOut * $purchasePrice;
                    $totalPurchaseValue -= $totalValue;
                }
            }

            $m['qty_in']      = number_format($qtyIn, 3, '.', '');
            $m['qty_out']     = number_format($qtyOut, 3, '.', '');
            $m['unit_price']  = number_format($unitPrice, 2, '.', '');
            $m['total_value'] = number_format($totalValue, 2, '.', '');
            $m['profit_loss'] = number_format($profitLoss, 2, '.', '');
        }
        unset($m);

        return [
            'in_milli'             => $inMilli,
            'out_milli'            => $outMilli,
            'total_purchase_value' => $totalPurchaseValue,
            'total_sales_value'    => $totalSalesValue,
            'total_cogs_value'     => $totalCogsValue,
            'total_profit_loss'    => $totalProfitLoss,
        ];
    }

    /**
     * @param \CodeIgniter\Database\BaseBuilder $builder
     */
    private function applyStockStatusFilter($builder, string $qtyExpr, string $minExpr, string $statusFilter): void
    {
        if ($statusFilter === 'out') {
            $builder->where("{$qtyExpr} <= 0", null, false);
        } elseif ($statusFilter === 'low') {
            $builder->where("{$qtyExpr} > 0 AND {$minExpr} > 0 AND {$qtyExpr} <= {$minExpr}", null, false);
        } elseif ($statusFilter === 'available') {
            $builder->where("{$qtyExpr} > 0 AND ({$minExpr} <= 0 OR {$qtyExpr} > {$minExpr})", null, false);
        } elseif ($statusFilter === 'low_or_out') {
            $builder->where("({$qtyExpr} <= 0 OR ({$minExpr} > 0 AND {$qtyExpr} <= {$minExpr}))", null, false);
        }
    }

    /**
     * @return list<int>
     */
    private function resolveFilteredWarehouseIds(int $userId, ?int $warehouseId, int $tenantId): array
    {
        $accessible = $this->permissions->getAccessibleWarehouseIds($userId, $tenantId);
        if ($warehouseId !== null && $warehouseId > 0) {
            return in_array($warehouseId, $accessible, true) ? [$warehouseId] : [];
        }

        return $accessible;
    }
}
