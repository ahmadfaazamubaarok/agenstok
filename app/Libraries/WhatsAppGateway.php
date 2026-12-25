<?php

namespace App\Libraries;

use Closure;

/**
 * Klien ke layanan wa-gateway (Baileys / WhatsApp Web perangkat tertaut).
 *
 * Satu sesi WhatsApp per tenant (kunci "t{tenantId}"). Pemilik toko menautkan nomornya dengan
 * memindai QR. Bila gateway tidak dikonfigurasi atau mati, aplikasi memakai cadangan tautan wa.me.
 */
class WhatsAppGateway
{
    private string $baseUrl;
    private string $token;
    /** @var Closure(string, string, ?array): ?array{status: int, body: string} */
    private Closure $transport;

    /**
     * @param (Closure(string, string, ?array): ?array{status: int, body: string})|null $transport
     */
    public function __construct(?string $baseUrl = null, ?string $token = null, ?Closure $transport = null)
    {
        $this->baseUrl   = rtrim($baseUrl ?? (string) (env('WA_GATEWAY_URL') ?: ''), '/');
        $this->token     = $token ?? (string) (env('WA_GATEWAY_TOKEN') ?: '');
        $this->transport = $transport ?? Closure::fromCallable([$this, 'httpRequest']);
    }

    public static function sessionKey(int $tenantId): string
    {
        return 't' . $tenantId;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->token !== '';
    }

    public function validToken(string $token): bool
    {
        return $this->token !== '' && hash_equals($this->token, $token);
    }

    /**
     * @return array{state: string, qr?: string|null, phone?: string|null, name?: string|null, error?: string|null, available: bool}
     */
    public function status(int $tenantId): array
    {
        if (! $this->isConfigured()) {
            return ['state' => 'unavailable', 'available' => false, 'error' => 'Gateway WhatsApp belum dikonfigurasi.'];
        }
        $res = $this->call('GET', '/sessions/' . self::sessionKey($tenantId));
        if ($res === null) {
            return ['state' => 'unavailable', 'available' => false, 'error' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }

        return [
            'state'     => (string) ($res['state'] ?? 'disconnected'),
            'qr'        => $res['qr'] ?? null,
            'phone'     => $res['me']['phone'] ?? null,
            'name'      => $res['me']['name'] ?? null,
            'error'     => $res['error'] ?? null,
            'available' => true,
        ];
    }

    public function isConnected(int $tenantId): bool
    {
        return $this->status($tenantId)['state'] === 'connected';
    }

    /** Mulai sesi (memunculkan QR bila belum tertaut). */
    public function start(int $tenantId): bool
    {
        return $this->isConfigured() && $this->call('POST', '/sessions/' . self::sessionKey($tenantId) . '/start', []) !== null;
    }

    public function logout(int $tenantId): bool
    {
        return $this->isConfigured() && $this->call('POST', '/sessions/' . self::sessionKey($tenantId) . '/logout', []) !== null;
    }

    /**
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function send(int $tenantId, string $phone, string $text): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Gateway WhatsApp belum dikonfigurasi.'];
        }
        $res = $this->call('POST', '/sessions/' . self::sessionKey($tenantId) . '/send', ['to' => $phone, 'text' => $text]);
        if ($res === null) {
            return ['ok' => false, 'error' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Pesan gagal dikirim.')];
        }

        return ['ok' => true, 'id' => (string) ($res['id'] ?? '')];
    }

    /**
     * Kirim pesan suara / voice note (MP3/OGG base64) melalui gateway.
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function sendAudio(int $tenantId, string $phone, string $base64, string $mimeType = 'audio/mpeg', bool $ptt = true): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Gateway WhatsApp belum dikonfigurasi.'];
        }
        $res = $this->call('POST', '/sessions/' . self::sessionKey($tenantId) . '/send-audio', [
            'to'       => $phone,
            'base64'   => $base64,
            'mimetype' => $mimeType,
            'ptt'      => $ptt,
        ]);
        if ($res === null) {
            return ['ok' => false, 'error' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Audio gagal dikirim.')];
        }

        return ['ok' => true, 'id' => (string) ($res['id'] ?? '')];
    }

    /**
     * Kirim gambar (JPEG/PNG/WebP base64, caption opsional) melalui gateway.
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function sendImage(int $tenantId, string $phone, string $base64, string $mimeType = 'image/jpeg', string $caption = ''): array
    {
        return $this->sendMedia($tenantId, $phone, 'send-image', $base64, $mimeType, $caption, '');
    }

    /**
     * Kirim dokumen (mis. PDF kartu stok) melalui gateway.
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function sendDocument(int $tenantId, string $phone, string $base64, string $fileName, string $mimeType = 'application/pdf', string $caption = ''): array
    {
        return $this->sendMedia($tenantId, $phone, 'send-document', $base64, $mimeType, $caption, $fileName);
    }

    /**
     * @return array{ok: bool, id?: string, error?: string}
     */
    private function sendMedia(int $tenantId, string $phone, string $action, string $base64, string $mimeType, string $caption, string $fileName): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Gateway WhatsApp belum dikonfigurasi.'];
        }
        if ($base64 === '' || strlen($base64) > 22_000_000) {
            return ['ok' => false, 'error' => 'Ukuran berkas tidak valid (maks 16 MB).'];
        }
        $res = $this->call('POST', '/sessions/' . self::sessionKey($tenantId) . '/' . $action, [
            'to'        => $phone,
            'base64'    => $base64,
            'mimetype'  => $mimeType,
            'caption'   => $caption,
            'file_name' => $fileName,
        ]);
        if ($res === null) {
            return ['ok' => false, 'error' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Berkas gagal dikirim.')];
        }

        return ['ok' => true, 'id' => (string) ($res['id'] ?? '')];
    }

    /** Tautan cadangan wa.me dengan teks terisi (dibuka manual oleh pengguna). */
    public static function waLink(string $phone, string $text): string
    {
        return 'https://wa.me/' . rawurlencode($phone) . '?text=' . rawurlencode($text);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>|null
     */
    private function call(string $method, string $path, ?array $body = null): ?array
    {
        $raw = ($this->transport)($method, $this->baseUrl . $path, $body);
        if ($raw === null) {
            return null;
        }
        $decoded = json_decode($raw['body'], true);
        if (! is_array($decoded)) {
            return null;
        }
        if ($raw['status'] >= 500 && ! isset($decoded['error'])) {
            return null;
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{status: int, body: string}|null
     */
    private function httpRequest(string $method, string $url, ?array $body): ?array
    {
        $headers = "Accept: application/json\r\nX-Gateway-Token: " . $this->token . "\r\n";
        $content = null;
        if ($body !== null) {
            $content  = json_encode($body, JSON_UNESCAPED_UNICODE);
            $headers .= "Content-Type: application/json\r\n";
        }
        $context = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => $headers,
            'content'       => $content ?? '',
            'timeout'       => 20,
            'ignore_errors' => true,
        ]]);

        $result = @file_get_contents($url, false, $context);
        if ($result === false) {
            log_message('error', 'WhatsAppGateway: gagal menghubungi ' . $url . ': ' . (error_get_last()['message'] ?? '-'));

            return null;
        }
        $status = 200;
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }

        return ['status' => $status, 'body' => $result];
    }
}
