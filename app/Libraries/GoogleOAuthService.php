<?php

namespace App\Libraries;

use CodeIgniter\HTTP\CURLRequest;
use Config\GoogleAuth;
use Config\Services;
use Throwable;

class GoogleOAuthService
{
    private const AUTH_ENDPOINT     = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT    = 'https://oauth2.googleapis.com/token';
    private const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';

    private GoogleAuth $config;
    private ?CURLRequest $httpClient;

    public function __construct(?GoogleAuth $config = null, ?CURLRequest $httpClient = null)
    {
        $this->config     = $config ?? config(GoogleAuth::class);
        $this->httpClient = $httpClient;
    }

    public function isConfigured(): bool
    {
        return $this->config->isConfigured();
    }

    public function buildAuthorizationUrl(string $state, string $redirectUri): string
    {
        $query = http_build_query([
            'client_id'     => $this->config->clientId,
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'prompt'        => 'select_account',
            'access_type'   => 'online',
        ], '', '&', PHP_QUERY_RFC3986);

        return self::AUTH_ENDPOINT . '?' . $query;
    }

    /**
     * @return array{ok: bool, email?: string, name?: string, sub?: string, error?: string}
     */
    public function exchangeCodeForUser(string $code, string $redirectUri): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok'    => false,
                'error' => lang('Auth.googleNotConfigured'),
            ];
        }

        try {
            $tokenData = $this->requestToken($code, $redirectUri);
            if ($tokenData === null) {
                return [
                    'ok'    => false,
                    'error' => lang('Auth.googleTokenFailed'),
                ];
            }

            $accessToken = (string) ($tokenData['access_token'] ?? '');
            if ($accessToken === '') {
                return [
                    'ok'    => false,
                    'error' => lang('Auth.googleTokenFailed'),
                ];
            }

            $profile = $this->requestUserInfo($accessToken);
            if ($profile === null) {
                return [
                    'ok'    => false,
                    'error' => lang('Auth.googleProfileFailed'),
                ];
            }

            $email         = strtolower(trim((string) ($profile['email'] ?? '')));
            $emailVerified = ($profile['email_verified'] ?? false) === true;

            if ($email === '' || ! $emailVerified) {
                return [
                    'ok'    => false,
                    'error' => lang('Auth.googleEmailUnverified'),
                ];
            }

            return [
                'ok'    => true,
                'email' => $email,
                'name'  => trim((string) ($profile['name'] ?? '')),
                'sub'   => trim((string) ($profile['sub'] ?? '')),
            ];
        } catch (Throwable $e) {
            log_message('error', 'Google OAuth gagal: ' . $e->getMessage());

            return [
                'ok'    => false,
                'error' => lang('Auth.googleTokenFailed'),
            ];
        }
    }

    /**
     * Tukar authorization code menjadi access token.
     *
     * @return array<string, mixed>|null
     */
    private function requestToken(string $code, string $redirectUri): ?array
    {
        $body = [
            'code'          => $code,
            'client_id'     => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'redirect_uri'  => $redirectUri,
            'grant_type'    => 'authorization_code',
        ];

        $response = $this->post(self::TOKEN_ENDPOINT, $body);
        if ($response === null || $response['status'] !== 200) {
            return null;
        }

        $decoded = json_decode($response['body'], true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Ambil profil pengguna dari endpoint userinfo.
     *
     * @return array<string, mixed>|null
     */
    private function requestUserInfo(string $accessToken): ?array
    {
        $response = $this->get(self::USERINFO_ENDPOINT, $accessToken);
        if ($response === null || $response['status'] !== 200) {
            return null;
        }

        $decoded = json_decode($response['body'], true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, string> $form
     * @return array{status: int, body: string}|null
     */
    private function post(string $url, array $form): ?array
    {
        if ($this->httpClient !== null) {
            $response = $this->httpClient->request('POST', $url, [
                'form_params' => $form,
                'http_errors' => false,
            ]);

            return [
                'status' => $response->getStatusCode(),
                'body'   => (string) $response->getBody(),
            ];
        }

        if (function_exists('curl_version')) {
            $client   = Services::curlrequest(['timeout' => 10]);
            $response = $client->request('POST', $url, [
                'form_params' => $form,
                'http_errors' => false,
            ]);

            return [
                'status' => $response->getStatusCode(),
                'body'   => (string) $response->getBody(),
            ];
        }

        return $this->streamRequest($url, $form, []);
    }

    /**
     * @return array{status: int, body: string}|null
     */
    private function get(string $url, string $accessToken): ?array
    {
        if ($this->httpClient !== null) {
            $response = $this->httpClient->request('GET', $url, [
                'headers'     => ['Authorization' => 'Bearer ' . $accessToken],
                'http_errors' => false,
            ]);

            return [
                'status' => $response->getStatusCode(),
                'body'   => (string) $response->getBody(),
            ];
        }

        if (function_exists('curl_version')) {
            $client   = Services::curlrequest(['timeout' => 10]);
            $response = $client->request('GET', $url, [
                'headers'     => ['Authorization' => 'Bearer ' . $accessToken],
                'http_errors' => false,
            ]);

            return [
                'status' => $response->getStatusCode(),
                'body'   => (string) $response->getBody(),
            ];
        }

        return $this->streamRequest($url, null, ['Authorization: Bearer ' . $accessToken]);
    }

    /**
     * Fallback tanpa ekstensi cURL: pakai PHP stream wrapper.
     *
     * @param array<string, string>|null $form
     * @param list<string>               $headers
     * @return array{status: int, body: string}|null
     */
    private function streamRequest(string $url, ?array $form, array $headers): ?array
    {
        $allHeaders = array_merge($headers, ['Content-Type: application/x-www-form-urlencoded']);
        $payload    = null;

        if ($form !== null) {
            $payload = http_build_query($form, '', '&', PHP_QUERY_RFC3986);
            $allHeaders[] = 'Content-Length: ' . strlen($payload);
        }

        $context = stream_context_create([
            'http' => [
                'method'        => $form === null ? 'GET' : 'POST',
                'header'        => implode("\r\n", $allHeaders),
                'content'       => $payload ?? '',
                'timeout'       => 10,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return null;
        }

        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                    $status = (int) $m[1];
                }
            }
        }

        return [
            'status' => $status,
            'body'   => $body,
        ];
    }
}
