<?php

namespace App\Libraries;

/**
 * Holds the resolved tenant/platform context for the current request.
 * Set once by TenantFilter and read-only for the rest of the request.
 */
final class TenantContext
{
    private static string $mode = 'none'; // 'none' | 'landing' | 'platform' | 'tenant'

    /** @var array<string, mixed>|null */
    private static ?array $tenant = null;

    private static string $host = '';

    public static function setLanding(string $host): void
    {
        self::$mode   = 'landing';
        self::$tenant = null;
        self::$host   = $host;
    }

    public static function setPlatform(string $host): void
    {
        self::$mode   = 'platform';
        self::$tenant = null;
        self::$host   = $host;
    }

    /**
     * @param array<string, mixed> $tenant
     */
    public static function setTenant(array $tenant, string $host): void
    {
        self::$mode   = 'tenant';
        self::$tenant = $tenant;
        self::$host   = $host;
    }

    public static function reset(): void
    {
        self::$mode   = 'none';
        self::$tenant = null;
        self::$host   = '';
    }

    public static function isLanding(): bool
    {
        return self::$mode === 'landing';
    }

    public static function isPlatform(): bool
    {
        return self::$mode === 'platform';
    }

    public static function isTenant(): bool
    {
        return self::$mode === 'tenant' && self::$tenant !== null;
    }

    public static function id(): ?int
    {
        if (! self::isTenant()) {
            return null;
        }

        return (int) self::$tenant['id'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function tenant(): ?array
    {
        return self::$tenant;
    }

    public static function name(): string
    {
        if (self::isPlatform()) {
            return 'Stokpedia Platform';
        }

        return (string) (self::$tenant['name'] ?? 'Stokpedia');
    }

    public static function subdomain(): string
    {
        return (string) (self::$tenant['subdomain'] ?? '');
    }

    public static function host(): string
    {
        return self::$host;
    }
}
