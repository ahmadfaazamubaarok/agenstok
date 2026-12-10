<?php

namespace App\Enums;

final class TenantStatus
{
    public const ACTIVE    = 'active';
    public const SUSPENDED = 'suspended';
    public const INACTIVE  = 'inactive';

    /** @var list<string> */
    public const ALL = [
        self::ACTIVE,
        self::SUSPENDED,
        self::INACTIVE,
    ];
}
