<?php

namespace App\Enums;

final class PermissionKey
{
    public const STOCK_VIEW       = 'stock.view';
    public const STOCK_IN         = 'stock.in';
    public const STOCK_OUT        = 'stock.out';
    public const STOCK_ADJUST     = 'stock.adjust';
    public const TRANSACTION_VIEW = 'transaction.view';
    public const REPORT_VIEW      = 'report.view';

    /** @var list<string> */
    public const ALL = [
        self::STOCK_VIEW,
        self::STOCK_IN,
        self::STOCK_OUT,
        self::STOCK_ADJUST,
        self::TRANSACTION_VIEW,
        self::REPORT_VIEW,
    ];
}
