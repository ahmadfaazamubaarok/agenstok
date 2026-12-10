<?php

namespace App\Enums;

final class UserRole
{
    public const SUPER_ADMIN     = 'super_admin';
    public const OWNER           = 'owner';
    public const WAREHOUSE_ADMIN = 'warehouse_admin';

    /** @var list<string> */
    public const ALL = [
        self::SUPER_ADMIN,
        self::OWNER,
        self::WAREHOUSE_ADMIN,
    ];
}
