<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Filters\PermissionFilter;
use App\Filters\RoleFilter;
use App\Libraries\PermissionService;
use App\Libraries\TenantContext;
use App\Libraries\TenantProvisioningService;
use App\Libraries\TenantUserService;
use App\Libraries\WarehouseService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\App;
use Config\Services;

final class WarehouseAdminPermissionTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantAId;
    private int $ownerAId;
    private int $tenantBId;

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
        $superId = (int) $this->db->insertID();

        $prov = new TenantProvisioningService();
        $resA = $prov->createTenant([
            'name'           => 'Tenant A',
            'subdomain'      => 'tenanta',
            'plan'           => 'trial',
            'max_users'      => '2', // 1 owner + 1 warehouse admin
            'owner_name'     => 'Owner A',
            'owner_email'    => 'a@tenanta.test',
            'owner_password' => 'Password123!',
        ], $superId);

        $resB = $prov->createTenant([
            'name'           => 'Tenant B',
            'subdomain'      => 'tenantb',
            'plan'           => 'standard',
            'owner_name'     => 'Owner B',
            'owner_email'    => 'b@tenantb.test',
            'owner_password' => 'Password123!',
        ], $superId);

        $this->tenantAId = (int) $resA['tenant_id'];
        $this->ownerAId  = (int) $resA['owner_id'];
        $this->tenantBId = (int) $resB['tenant_id'];
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function testWarehouseAdminPermissionsAndWarehouseScoping(): void
    {
        TenantContext::setTenant(['id' => $this->tenantAId, 'name' => 'Tenant A', 'subdomain' => 'tenanta'], 'tenanta.localhost');

        $whService   = new WarehouseService();
        $userService = new TenantUserService();
        $permService = new PermissionService();

        $wh1 = (int) $whService->create(['code' => 'GDG-1', 'name' => 'Gudang Satu'], $this->ownerAId)['id'];
        $wh2 = (int) $whService->create(['code' => 'GDG-2', 'name' => 'Gudang Dua'], $this->ownerAId)['id'];

        $created = $userService->createWarehouseAdmin([
            'name'        => 'Admin Satu',
            'email'       => 'admin1@tenanta.test',
            'password'    => 'AdminPass123!',
            'warehouses'  => [(string) $wh1],
            'permissions' => [PermissionKey::STOCK_VIEW, PermissionKey::STOCK_IN],
        ], $this->ownerAId);

        $this->assertTrue($created['ok']);
        $adminId = (int) $created['id'];

        // Max users = 2 (1 owner + 1 admin), so 2nd admin must be rejected
        $overLimit = $userService->createWarehouseAdmin([
            'name'        => 'Admin Dua',
            'email'       => 'admin2@tenanta.test',
            'password'    => 'AdminPass123!',
            'warehouses'  => [(string) $wh1],
            'permissions' => [PermissionKey::STOCK_VIEW],
        ], $this->ownerAId);
        $this->assertFalse($overLimit['ok']);
        $this->assertSame(lang('Catalog.planLimitReached'), $overLimit['errors']['general']);

        // Warehouse Admin checks
        $this->assertTrue($permService->hasPermission($adminId, PermissionKey::STOCK_VIEW));
        $this->assertTrue($permService->hasPermission($adminId, PermissionKey::STOCK_IN));
        $this->assertFalse($permService->hasPermission($adminId, PermissionKey::STOCK_OUT));
        $this->assertTrue($permService->hasWarehouseAccess($adminId, $wh1));
        $this->assertFalse($permService->hasWarehouseAccess($adminId, $wh2));
        $this->assertSame([$wh1], $permService->getAccessibleWarehouseIds($adminId));

        // Owner automatically has all permissions and all warehouses
        $this->assertTrue($permService->hasPermission($this->ownerAId, PermissionKey::STOCK_OUT));
        $this->assertTrue($permService->hasWarehouseAccess($this->ownerAId, $wh2));

        // Update permissions & warehouses: takes effect immediately from DB
        $userService->updateWarehouseAdmin($adminId, [
            'name'        => 'Admin Satu',
            'email'       => 'admin1@tenanta.test',
            'warehouses'  => [(string) $wh2],
            'permissions' => [PermissionKey::STOCK_OUT],
        ], $this->ownerAId);

        $this->assertFalse($permService->hasPermission($adminId, PermissionKey::STOCK_IN));
        $this->assertTrue($permService->hasPermission($adminId, PermissionKey::STOCK_OUT));
        $this->assertFalse($permService->hasWarehouseAccess($adminId, $wh1));
        $this->assertTrue($permService->hasWarehouseAccess($adminId, $wh2));

        // Filters enforce 403 for missing role / missing permission
        session()->set([
            'auth_user_id'   => $adminId,
            'auth_tenant_id' => $this->tenantAId,
            'auth_role'      => UserRole::WAREHOUSE_ADMIN,
        ]);

        $req = new IncomingRequest(new App(), new URI('http://tenanta.localhost:5000/users'), null, new UserAgent());

        $roleResp = (new RoleFilter())->before($req, [UserRole::OWNER]);
        $this->assertInstanceOf(ResponseInterface::class, $roleResp);
        $this->assertSame(403, $roleResp->getStatusCode());

        $permDenyResp = (new PermissionFilter())->before($req, [PermissionKey::STOCK_IN]);
        $this->assertInstanceOf(ResponseInterface::class, $permDenyResp);
        $this->assertSame(403, $permDenyResp->getStatusCode());

        $permAllowResp = (new PermissionFilter())->before($req, [PermissionKey::STOCK_OUT]);
        $this->assertNull($permAllowResp);

        // Tenant B cannot see Tenant A's Warehouse Admin
        TenantContext::setTenant(['id' => $this->tenantBId, 'name' => 'Tenant B', 'subdomain' => 'tenantb'], 'tenantb.localhost');
        $this->assertNull($userService->findWarehouseAdmin($adminId));
    }
}
