<?php

namespace App\Enums;

final class AdjustmentReason
{
    public const STOCK_OPNAME = 'stock_opname';
    public const DAMAGED      = 'damaged';
    public const LOST         = 'lost';
    public const CORRECTION   = 'correction';
    public const OTHER        = 'other';

    /** @var list<string> */
    public const ALL = [
        self::STOCK_OPNAME,
        self::DAMAGED,
        self::LOST,
        self::CORRECTION,
        self::OTHER,
    ];

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::STOCK_OPNAME => 'Stok Opname',
            self::DAMAGED      => 'Barang Rusak',
            self::LOST         => 'Barang Hilang',
            self::CORRECTION   => 'Koreksi Pencatatan',
            self::OTHER        => 'Lainnya',
        ];
    }
}
