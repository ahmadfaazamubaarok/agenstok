<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Filters\AuthFilter;
use App\Filters\TenantFilter;
use App\Libraries\AuthService;
use App\Libraries\PlatformDashboardService;
use App\Libraries\TenantContext;
use App\Libraries\TenantProvisioningService;
use App\Libraries\TenantService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\App;
use Config\Services;

final class TenantProvisioningTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $superAdminId;

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        session()->destroy();
        Services::cache()->clean();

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
        $this->superAdminId = (int) $this->db->insertID();
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function testCreateTenantProvisionsOwnerUnitsLimitsAndAllowsOwnerLogin(): void
    {
        $service = new TenantProvisioningService();
        $result  = $service->createTenant([
            'name'           => 'CV Maju Jaya',
            'subdomain'      => 'maju-jaya',
            'plan'           => 'standard',
            'max_warehouses' => '3',
            'max_users'      => '10',
            'max_products'   => '500',
            'owner_name'     => 'Andi',
            'owner_email'    => 'andi@majujaya.test',
            'owner_password' => 'AwalPass123!',
        ], $this->superAdminId);

        $this->assertTrue($result['ok']);
        $tenantId = (int) $result['tenant_id'];

        $tenant = $this->db->table('tenants')->where('id', $tenantId)->get()->getRowArray();
        $this->assertSame('standard', $tenant['plan']);
        $this->assertSame(3, (int) $tenant['max_warehouses']);
        $this->assertSame(10, (int) $tenant['max_users']);
        $this->assertSame(500, (int) $tenant['max_products']);

        $units = $this->db->table('units')->where('tenant_id', $tenantId)->orderBy('name', 'ASC')->get()->getResultArray();
        $this->assertCount(5, $units);

        // Owner resolves subdomain and logs in, forced to change password
        $request = new IncomingRequest(new App(), new URI('http://maju-jaya.localhost:5000/login'), null, new UserAgent());
        $request->setHeader('Host', 'maju-jaya.localhost:5000');
        $this->assertNull((new TenantFilter())->before($request));

        $login = (new AuthService())->attemptLogin('andi@majujaya.test', 'AwalPass123!', '127.0.0.10');
        $this->assertTrue($login['ok']);
        $this->assertTrue($login['must_change_password']);

        $dashReq  = new IncomingRequest(new App(), new URI('http://maju-jaya.localhost:5000/dashboard'), null, new UserAgent());
        $dashResp = (new AuthFilter())->before($dashReq);
        $this->assertInstanceOf(RedirectResponse::class, $dashResp);
        $this->assertStringContainsString('/account/password', $dashResp->getHeaderLine('Location'));
    }

    public function testRejectsInvalidReservedAndDuplicateSubdomains(): void
    {
        $service = new TenantProvisioningService();

        $reserved = $service->createTenant([
            'name'           => 'Test',
            'subdomain'      => 'admin',
            'plan'           => 'trial',
            'owner_name'     => 'A',
            'owner_email'    => 'a@test.com',
            'owner_password' => 'Password123!',
        ], $this->superAdminId);
        $this->assertFalse($reserved['ok']);
        $this->assertArrayHasKey('subdomain', $reserved['errors']);

        $ok = $service->createTenant([
            'name'           => 'Toko Satu',
            'subdomain'      => 'toko-satu',
            'plan'           => 'trial',
            'owner_name'     => 'Satu',
            'owner_email'    => 'satu@test.com',
            'owner_password' => 'Password123!',
        ], $this->superAdminId);
        $this->assertTrue($ok['ok']);

        $dup = $service->createTenant([
            'name'           => 'Toko Satu Lagi',
            'subdomain'      => 'toko-satu',
            'plan'           => 'trial',
            'owner_name'     => 'Dua',
            'owner_email'    => 'dua@test.com',
            'owner_password' => 'Password123!',
        ], $this->superAdminId);
        $this->assertFalse($dup['ok']);
        $this->assertArrayHasKey('subdomain', $dup['errors']);
    }

    public function testSuspendTenantBlocksAccessAndResetOwnerPasswordWorks(): void
    {
        $created = (new TenantProvisioningService())->createTenant([
            'name'           => 'Toko Dua',
            'subdomain'      => 'toko-dua',
            'plan'           => 'trial',
            'owner_name'     => 'Dua',
            'owner_email'    => 'dua@test.com',
            'owner_password' => 'Password123!',
        ], $this->superAdminId);
        $tenantId = (int) $created['tenant_id'];

        $tenantService = new TenantService();
        $reset         = $tenantService->resetOwnerPassword($tenantId, $this->superAdminId);
        $this->assertTrue($reset['ok']);
        $tempPass = (string) $reset['temporary_password'];
        $this->assertGreaterThanOrEqual(12, strlen($tempPass));

        $statusRes = $tenantService->updateStatus($tenantId, TenantStatus::SUSPENDED, $this->superAdminId);
        $this->assertTrue($statusRes['ok']);

        $request = new IncomingRequest(new App(), new URI('http://toko-dua.localhost:5000/login'), null, new UserAgent());
        $request->setHeader('Host', 'toko-dua.localhost:5000');
        $filterResp = (new TenantFilter())->before($request);
        $this->assertInstanceOf(ResponseInterface::class, $filterResp);
        $this->assertSame(403, $filterResp->getStatusCode());

        // Reactivate and verify temp password works
        $tenantService->updateStatus($tenantId, TenantStatus::ACTIVE, $this->superAdminId);
        $this->assertNull((new TenantFilter())->before($request));

        $login = (new AuthService())->attemptLogin('dua@test.com', $tempPass, '127.0.0.11');
        $this->assertTrue($login['ok']);
        $this->assertTrue($login['must_change_password']);

        $stats = (new PlatformDashboardService())->getStats();
        $this->assertSame(1, $stats['total_tenants']);
        $this->assertSame(1, $stats['active_tenants']);
        $this->assertSame(1, $stats['total_users']);
    }

    public function testUpdateTenantWithSubdomainAndOwnerIdentity(): void
    {
        $created = (new TenantProvisioningService())->createTenant([
            'name'           => 'Toko Lama',
            'subdomain'      => 'toko-lama',
            'plan'           => 'trial',
            'owner_name'     => 'Owner Lama',
            'owner_email'    => 'lama@test.com',
            'owner_password' => 'Password123!',
        ], $this->superAdminId);
        $this->assertTrue($created['ok']);
        $tenantId = (int) $created['tenant_id'];

        $tenantService = new TenantService();
        $updated       = $tenantService->updateTenant($tenantId, [
            'name'           => 'Toko Baru',
            'subdomain'      => 'toko-baru',
            'plan'           => 'standard',
            'max_warehouses' => '5',
            'max_users'      => '10',
            'max_products'   => '500',
            'owner_name'     => 'Owner Baru',
            'owner_email'    => 'baru@test.com',
            'owner_password' => 'NewPassword123!',
        ], $this->superAdminId);
        $this->assertTrue($updated['ok']);

        $detail = $tenantService->findWithStats($tenantId);
        $this->assertSame('Toko Baru', $detail['tenant']['name']);
        $this->assertSame('toko-baru', $detail['tenant']['subdomain']);
        $this->assertSame('standard', $detail['tenant']['plan']);
        $this->assertSame('Owner Baru', $detail['owner']['name']);
        $this->assertSame('baru@test.com', $detail['owner']['email']);
        $version = $this->db->table('users')->select('session_version')->where('tenant_id', $tenantId)->where('role', 'owner')->get()->getRowArray()['session_version'];
        $this->assertSame(2, (int) $version, 'Ganti password owner harus memutus sesi lama.');

        TenantContext::setTenant($detail['tenant'], 'toko-baru.localhost');
        $login = (new AuthService())->attemptLogin('baru@test.com', 'NewPassword123!', '127.0.0.12');
        $this->assertTrue($login['ok']);
    }
}
