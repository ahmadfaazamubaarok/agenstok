<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Tenant extends BaseConfig
{
    public string $baseDomain = 'localhost';

    public string $appHost = 'app.localhost';

    /**
     * Subdomain regex: 3-30 lowercase alphanumeric + hyphen, cannot start/end with hyphen.
     */
    public string $subdomainPattern = '/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$/';

    /**
     * Reserved subdomains that tenants cannot claim.
     *
     * @var list<string>
     */
    public array $reservedSubdomains = [
        'www',
        'app',
        'admin',
        'api',
        'mail',
        'smtp',
        'static',
        'assets',
        'cdn',
        'staging',
        'dev',
        'test',
        'demo',
        'support',
        'help',
        'docs',
        'blog',
        'status',
    ];
}
