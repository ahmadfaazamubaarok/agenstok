<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class GoogleAuth extends BaseConfig
{
    public string $clientId     = '';
    public string $clientSecret = '';
    public string $redirectUri  = '';

    public function __construct()
    {
        parent::__construct();

        $this->clientId     = trim((string) env('GOOGLE_CLIENT_ID', ''));
        $this->clientSecret = trim((string) env('GOOGLE_CLIENT_SECRET', ''));
        $this->redirectUri  = trim((string) env('GOOGLE_REDIRECT_URI', ''));
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    public function resolveRedirectUri(string $scheme, string $portPart, string $appHost, string $baseDomain = ''): string
    {
        if ($this->redirectUri !== '') {
            return $this->redirectUri;
        }

        $callbackHost = ($baseDomain === 'localhost') ? 'localhost' : $appHost;

        return $scheme . '://' . $callbackHost . $portPart . '/auth/google/callback';
    }
}
