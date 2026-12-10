<?php

namespace App\Enums;

final class TransactionType
{
    public const IN         = 'in';
    public const OUT        = 'out';
    public const ADJUSTMENT = 'adjustment';
    public const REVERSAL   = 'reversal';

    /** @var list<string> */
    public const ALL = [
        self::IN,
        self::OUT,
        self::ADJUSTMENT,
        self::REVERSAL,
    ];
}
