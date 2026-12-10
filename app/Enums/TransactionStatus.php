<?php

namespace App\Enums;

final class TransactionStatus
{
    public const POSTED   = 'posted';
    public const REVERSED = 'reversed';

    /** @var list<string> */
    public const ALL = [
        self::POSTED,
        self::REVERSED,
    ];
}
