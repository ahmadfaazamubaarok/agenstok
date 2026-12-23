<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Filters\AuthFilter;
use App\Libraries\AuthService;
use App\Libraries\TenantContext;
use App\Models\TenantEntityModel;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\App;
use Config\Services;

final class AuthFlowTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $budiTenantId;
    private int $sarahTenantId;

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

        $this->sarahTenantId = (int) $tenants->insert([
            'name'      => 'Toko Sarah',
            'subdomain' => 'sarah',
            'status'    => TenantStatus::ACTIVE,
            'plan'      => 'standard',
        ], true);

        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'tenant_id'            => null,
            'role'                 => UserRole::SUPER_ADMIN,
            'name'                 => 'Super Admin',
            'email'                => 'super@stoq.test',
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
            'email'                => 'budi@toko.test',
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
        parent::tearDown();
    }

    public function testSuperAdminLoginSucceedsOnPlatformAndFailsOnTenant(): void
    {
        TenantContext::setPlatform('app.localhost');
        $auth = new AuthService();

        $ok = $auth->attemptLogin('super@stoq.test', 'Secret123!', '127.0.0.1');
        $this->assertTrue($ok['ok']);
        $this->assertNull(session()->get('auth_tenant_id'));
        $this->assertSame(UserRole::SUPER_ADMIN, session()->get('auth_role'));

        $auth->logout();

        TenantContext::setTenant(['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'], 'budi.localhost');
        $fail = $auth->attemptLogin('super@stoq.test', 'Secret123!', '127.0.0.2');
        $this->assertFalse($fail['ok']);
    }

    public function testTenantUserIsolatedToOwnSubdomainAndMustChangePassword(): void
    {
        TenantContext::setTenant(['id' => $this->sarahTenantId, 'name' => 'Toko Sarah', 'subdomain' => 'sarah'], 'sarah.localhost');
        $auth = new AuthService();

        $wrongTenant = $auth->attemptLogin('budi@toko.test', 'BudiPass123!', '127.0.0.3');
        $this->assertFalse($wrongTenant['ok']);

        TenantContext::setTenant(['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'], 'budi.localhost');
        $login = $auth->attemptLogin('budi@toko.test', 'BudiPass123!', '127.0.0.4');
        $this->assertTrue($login['ok']);
        $this->assertTrue($login['must_change_password']);

        // AuthFilter should redirect to /account/password when must_change_password = true
        $request  = new IncomingRequest(new App(), new URI('http://budi.localhost:5000/dashboard'), null, new UserAgent());
        $response = (new AuthFilter())->before($request);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/account/password', $response->getHeaderLine('Location'));

        // Changing password clears must_change_password
        $userId  = (int) session()->get('auth_user_id');
        $changed = $auth->changePassword($userId, 'BudiPass123!', 'NewBudiPass123!');
        $this->assertTrue($changed['ok']);
        $this->assertFalse((bool) session()->get('auth_must_change_password'));
    }

    public function testAuthFilterForcesLogoutOnTenantSessionMismatch(): void
    {
        TenantContext::setTenant(['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'], 'budi.localhost');
        $auth = new AuthService();
        $auth->attemptLogin('budi@toko.test', 'BudiPass123!', '127.0.0.5');

        // Switch host context to Sarah's tenant while keeping Budi's session
        TenantContext::setTenant(['id' => $this->sarahTenantId, 'name' => 'Toko Sarah', 'subdomain' => 'sarah'], 'sarah.localhost');
        $request  = new IncomingRequest(new App(), new URI('http://sarah.localhost:5000/dashboard'), null, new UserAgent());
        $response = (new AuthFilter())->before($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/login', $response->getHeaderLine('Location'));
        $this->assertNull(session()->get('auth_user_id'));
    }

    public function testLoginThrottlingBlocksAfterFiveFailedAttempts(): void
    {
        TenantContext::setPlatform('app.localhost');
        $auth = new AuthService();

        for ($i = 0; $i < 5; $i++) {
            $res = $auth->attemptLogin('super@stoq.test', 'WrongPass!', '10.0.0.99');
            $this->assertFalse($res['ok']);
            $this->assertSame(lang('Auth.invalidCredentials'), $res['error']);
        }

        $throttled = $auth->attemptLogin('super@stoq.test', 'Secret123!', '10.0.0.99');
        $this->assertFalse($throttled['ok']);
        $this->assertSame(lang('Auth.tooManyAttempts'), $throttled['error']);

        // Pemilik akun dari jaringan lain tidak ikut terblokir.
        $this->assertTrue($auth->attemptLogin('super@stoq.test', 'Secret123!', '10.0.0.100')['ok']);
    }

    public function testWithInputNeverKeepsPasswords(): void
    {
        service('superglobals')->setPostArray(['email' => 'a@b.test', 'password' => 'Rahasia1!', 'owner_password' => 'Rahasia2!']);
        redirect()->to('/login')->withInput();

        $this->assertSame(['email' => 'a@b.test'], session()->getFlashdata('_ci_old_input')['post']);
        service('superglobals')->setPostArray([]);
    }
}
