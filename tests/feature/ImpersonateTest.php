<?php

namespace Tests\Feature;

use App\Controllers\Admin\TenantController;
use App\Controllers\ImpersonateController;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Filters\AuthFilter;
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

final class ImpersonateTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $superId;
    private int $budiTenantId;
    private int $budiOwnerId;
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
            'plan'      => 'standard',
        ], true);

        $this->sarahTenantId = (int) $tenants->insert([
            'name'      => 'Toko Sarah',
            'subdomain' => 'sarah',
            'status'    => TenantStatus::SUSPENDED,
            'plan'      => 'trial',
        ], true);

        $budiRow        = $tenants->find($this->budiTenantId);
        $sarahRow       = $tenants->find($this->sarahTenantId);
        $budiUuid       = (string) ($budiRow['uuid'] ?? '');
        $sarahUuid      = (string) ($sarahRow['uuid'] ?? '');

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
        $this->superId = (int) $this->db->insertID();

        $this->db->table('users')->insert([
            'tenant_id'            => $this->budiTenantId,
            'role'                 => UserRole::OWNER,
            'name'                 => 'Budi Santoso',
            'email'                => 'budi@toko.test',
            'password_hash'        => password_hash('BudiPass123!', PASSWORD_DEFAULT),
            'must_change_password' => 1,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $this->budiOwnerId = (int) $this->db->insertID();
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        Services::cache()->clean();
        parent::tearDown();
    }

    public function testSuperAdminImpersonatesActiveTenantAndExitsCleanly(): void
    {
        TenantContext::setPlatform('app.localhost');
        session()->set([
            'auth_user_id'   => $this->superId,
            'auth_tenant_id' => null,
            'auth_role'      => UserRole::SUPER_ADMIN,
            'auth_user_name' => 'Super Admin',
        ]);

        $budiUuid  = (string) ($this->db->table('tenants')->select('uuid')->where('id', $this->budiTenantId)->get()->getRowArray()['uuid'] ?? '');
        $adminCtrl = new TenantController();
        $adminCtrl->initController(
            new IncomingRequest(new App(), new URI('http://app.localhost/admin/tenants/' . $budiUuid . '/impersonate'), null, new UserAgent()),
            Services::response(),
            Services::logger()
        );

        $startRes = $adminCtrl->impersonate($budiUuid);
        $this->assertInstanceOf(RedirectResponse::class, $startRes);

        $redirectUrl = $startRes->getHeaderLine('Location');
        $this->assertStringStartsWith('http://budi.localhost/impersonate/enter?token=', $redirectUrl);

        parse_str((string) parse_url($redirectUrl, PHP_URL_QUERY), $query);
        $token = (string) ($query['token'] ?? '');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $token);

        // Wrong tenant cannot consume token
        session()->remove(['auth_user_id', 'auth_tenant_id', 'auth_role', 'auth_user_name', 'auth_must_change_password', 'impersonator_id', 'impersonator_name']);
        TenantContext::setTenant(['id' => $this->sarahTenantId, 'name' => 'Toko Sarah', 'subdomain' => 'sarah'], 'sarah.localhost');
        $sarahReq = new IncomingRequest(new App(), new URI('http://sarah.localhost/impersonate/enter?token=' . $token), null, new UserAgent());
        $sarahReq->setGlobal('get', ['token' => $token]);
        $impCtrl = new ImpersonateController();
        $impCtrl->initController($sarahReq, Services::response(), Services::logger());
        $wrongRes = $impCtrl->enter();
        $this->assertStringContainsString('/login', $wrongRes->getHeaderLine('Location'));
        $this->assertNull(session()->get('auth_user_id'));

        // Re-issue token and enter on Budi's subdomain
        TenantContext::setPlatform('app.localhost');
        session()->set([
            'auth_user_id'   => $this->superId,
            'auth_tenant_id' => null,
            'auth_role'      => UserRole::SUPER_ADMIN,
            'auth_user_name' => 'Super Admin',
        ]);
        $startRes2 = $adminCtrl->impersonate($budiUuid);
        parse_str((string) parse_url($startRes2->getHeaderLine('Location'), PHP_URL_QUERY), $query2);
        $token2 = (string) ($query2['token'] ?? '');

        session()->remove(['auth_user_id', 'auth_tenant_id', 'auth_role', 'auth_user_name', 'auth_must_change_password', 'impersonator_id', 'impersonator_name']);
        TenantContext::setTenant(['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'], 'budi.localhost');
        $budiReq = new IncomingRequest(new App(), new URI('http://budi.localhost/impersonate/enter?token=' . $token2), null, new UserAgent());
        $budiReq->setGlobal('get', ['token' => $token2]);
        $impCtrl->initController($budiReq, Services::response(), Services::logger());
        $enterRes = $impCtrl->enter();

        $this->assertStringContainsString('/dashboard', $enterRes->getHeaderLine('Location'));
        $this->assertSame($this->budiOwnerId, session()->get('auth_user_id'));
        $this->assertSame($this->budiTenantId, session()->get('auth_tenant_id'));
        $this->assertSame(UserRole::OWNER, session()->get('auth_role'));
        $this->assertSame($this->superId, session()->get('impersonator_id'));

        // AuthFilter allows access to /dashboard without forcing password change
        $dashReq = new IncomingRequest(new App(), new URI('http://budi.localhost/dashboard'), null, new UserAgent());
        $filterRes = (new AuthFilter())->before($dashReq);
        $this->assertNull($filterRes);

        // Exit impersonation redirects back to platform tenant detail
        $exitReq = new IncomingRequest(new App(), new URI('http://budi.localhost/impersonate/exit'), null, new UserAgent());
        $impCtrl->initController($exitReq, Services::response(), Services::logger());
        $exitRes = $impCtrl->exit();
        $this->assertSame('http://app.localhost/admin/tenants/' . $budiUuid, $exitRes->getHeaderLine('Location'));
        $this->assertNull(session()->get('auth_user_id'));
        $this->assertNull(session()->get('impersonator_id'));
    }

    public function testCannotImpersonateSuspendedTenant(): void
    {
        TenantContext::setPlatform('app.localhost');
        session()->set([
            'auth_user_id'   => $this->superId,
            'auth_tenant_id' => null,
            'auth_role'      => UserRole::SUPER_ADMIN,
            'auth_user_name' => 'Super Admin',
        ]);

        $sarahUuid = (string) ($this->db->table('tenants')->select('uuid')->where('id', $this->sarahTenantId)->get()->getRowArray()['uuid'] ?? '');
        $adminCtrl = new TenantController();
        $adminCtrl->initController(
            new IncomingRequest(new App(), new URI('http://app.localhost/admin/tenants/' . $sarahUuid . '/impersonate'), null, new UserAgent()),
            Services::response(),
            Services::logger()
        );

        $res = $adminCtrl->impersonate($sarahUuid);
        $this->assertInstanceOf(RedirectResponse::class, $res);
        $this->assertNotEmpty(session()->getFlashdata('error'));
    }

    public function testImpersonationEndsWhenSuperAdminIsRevoked(): void
    {
        $budi  = ['id' => $this->budiTenantId, 'name' => 'Toko Budi', 'subdomain' => 'budi'];
        $check = function () use ($budi): ?RedirectResponse {
            TenantContext::setTenant($budi, 'budi.localhost');
            session()->set([
                'auth_user_id'                 => $this->budiOwnerId,
                'auth_tenant_id'               => $this->budiTenantId,
                'impersonator_id'              => $this->superId,
                'impersonator_session_version' => 1,
            ]);

            return (new AuthFilter())->before(new IncomingRequest(new App(), new URI('http://budi.localhost/dashboard'), null, new UserAgent()));
        };
        $users = fn () => $this->db->table('users')->where('id', $this->superId);

        $this->assertNull($check());

        $users()->update(['session_version' => 2]);
        $this->assertStringContainsString('/login', $check()->getHeaderLine('Location'));
        $this->assertNull(session()->get('impersonator_id'));

        $users()->update(['session_version' => 1, 'is_active' => 0]);
        $this->assertStringContainsString('/login', $check()->getHeaderLine('Location'));
    }
}
