<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Libraries\AuthService;
use App\Libraries\GoogleOAuthService;
use App\Libraries\TenantContext;
use App\Models\TenantEntityModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\GoogleAuth;
use Config\Services;

final class GoogleAuthTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $budiTenantId;

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        session()->destroy();
        Services::cache()->clean();

        $tenants = new TenantEntityModel();
        $this->budiTenantId = (int) $tenants->insert([
            'name'      => 'Toko Budi',
            'subdomain' => 'budi',
            'status'    => TenantStatus::ACTIVE,
            'plan'      => 'trial',
        ], true);

        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'tenant_id'            => null,
            'role'                 => UserRole::SUPER_ADMIN,
            'name'                 => 'Super Admin',
            'email'                => 'super@gmail.com',
            'password_hash'        => password_hash('Secret123!', PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);

        $this->db->table('users')->insert([
            'tenant_id'            => $this->budiTenantId,
            'role'                 => UserRole::OWNER,
            'name'                 => 'Budi',
            'email'                => 'budi@gmail.com',
            'password_hash'        => password_hash('BudiPass123!', PASSWORD_DEFAULT),
            'must_change_password' => 1,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        Services::cache()->clean();
        parent::tearDown();
    }

    public function testGoogleConfigBuildUrlAndDefaultUnconfigured(): void
    {
        $cfg = new GoogleAuth();
        $cfg->clientId     = '';
        $cfg->clientSecret = '';
        $this->assertFalse($cfg->isConfigured());

        $cfg->clientId     = 'test-client-id';
        $cfg->clientSecret = 'test-client-secret';
        $cfg->redirectUri  = '';
        $this->assertTrue($cfg->isConfigured());
        $this->assertSame(
            'http://localhost:5000/auth/google/callback',
            $cfg->resolveRedirectUri('http', ':5000', 'app.localhost', 'localhost')
        );
        $this->assertSame(
            'https://app.stoq.id/auth/google/callback',
            $cfg->resolveRedirectUri('https', '', 'app.stoq.id', 'stoq.id')
        );

        $oauth = new GoogleOAuthService($cfg);
        $url   = $oauth->buildAuthorizationUrl('state123', 'http://app.localhost:5000/auth/google/callback');
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $url);
        $this->assertStringContainsString('client_id=test-client-id', $url);
        $this->assertStringContainsString('state=state123', $url);
    }

    public function testAttemptGoogleLoginRespectsTenantContext(): void
    {
        $auth = new AuthService();

        TenantContext::setPlatform('app.localhost');
        $okPlatform = $auth->attemptGoogleLogin('super@gmail.com', '127.0.0.1');
        $this->assertTrue($okPlatform['ok']);
        $this->assertSame(UserRole::SUPER_ADMIN, session()->get('auth_role'));

        // Tenant user cannot log in on platform host directly; login terpusat
        // mengembalikan redirect_subdomain agar sesi dibuat di subdomain tenant.
        $centralCtx = $auth->attemptGoogleLogin('budi@gmail.com', '127.0.0.1');
        $this->assertTrue($centralCtx['ok']);
        $this->assertSame('budi', $centralCtx['redirect_subdomain']);
        $this->assertNull(session()->get('auth_tenant_id'));

        // Tenant user logs in on own tenant subdomain
        session()->destroy();
        TenantContext::setTenant(['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'], 'budi.localhost');
        $okTenant = $auth->attemptGoogleLogin('budi@gmail.com', '127.0.0.1');
        $this->assertTrue($okTenant['ok']);
        $this->assertSame($this->budiTenantId, session()->get('auth_tenant_id'));
        $this->assertFalse((bool) session()->get('auth_must_change_password'));
    }

    public function testAttemptGoogleLoginRejectsUnregisteredEmail(): void
    {
        TenantContext::setTenant(['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'], 'budi.localhost');
        $res = (new AuthService())->attemptGoogleLogin('stranger@gmail.com', '127.0.0.1');

        $this->assertFalse($res['ok']);
        $this->assertNull(session()->get('auth_user_id'));
    }

    /**
     * Regresi: dulu Services::curlrequest() dipanggil di luar try, sehingga
     * HTTPException::forMissingCurl() lolos ke handler global dan memunculkan
     * halaman "Whoops" di produksi saat ekstensi curl tidak tersedia.
     */
    public function testExchangeCodeReturnsErrorInsteadOfThrowingWhenHttpClientFails(): void
    {
        $cfg               = new \Config\GoogleAuth();
        $cfg->clientId     = 'test-client-id';
        $cfg->clientSecret = 'test-client-secret';

        $failingClient = $this->createMock(\CodeIgniter\HTTP\CURLRequest::class);
        $failingClient->method('request')
            ->willThrowException(new \RuntimeException('curl unavailable'));

        $service = new \App\Libraries\GoogleOAuthService($cfg, $failingClient);
        $result  = $service->exchangeCodeForUser('fake-code', 'https://app.example.test/auth/google/callback');

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function testExchangeCodeReturnsErrorOnNon200TokenResponse(): void
    {
        $cfg               = new \Config\GoogleAuth();
        $cfg->clientId     = 'test-client-id';
        $cfg->clientSecret = 'test-client-secret';

        $response = new \CodeIgniter\HTTP\Response(new \Config\App());
        $response->setStatusCode(400);
        $response->setBody('{"error":"invalid_grant"}');

        $client = $this->createMock(\CodeIgniter\HTTP\CURLRequest::class);
        $client->method('request')->willReturn($response);

        $service = new \App\Libraries\GoogleOAuthService($cfg, $client);
        $result  = $service->exchangeCodeForUser('fake-code', 'https://app.example.test/auth/google/callback');

        $this->assertFalse($result['ok']);
        $this->assertSame(lang('Auth.googleTokenFailed'), $result['error']);
    }
}
