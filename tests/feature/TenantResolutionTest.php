<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Filters\TenantFilter;
use App\Libraries\TenantContext;
use App\Models\TenantEntityModel;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\App;

final class TenantResolutionTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    private function runTenantFilterForHost(string $hostHeader): ?ResponseInterface
    {
        $request = new IncomingRequest(new App(), new URI('http://' . $hostHeader . '/login'), null, new UserAgent());
        $request->setHeader('Host', $hostHeader);

        return (new TenantFilter())->before($request);
    }

    public function testResolvesPlatformHost(): void
    {
        $response = $this->runTenantFilterForHost('app.localhost:5000');

        $this->assertNull($response);
        $this->assertTrue(TenantContext::isPlatform());
        $this->assertFalse(TenantContext::isTenant());
        $this->assertNull(TenantContext::id());
    }

    public function testResolvesActiveTenantSubdomain(): void
    {
        $tenantId = (new TenantEntityModel())->insert([
            'name'      => 'Toko Budi',
            'subdomain' => 'budi',
            'status'    => TenantStatus::ACTIVE,
            'plan'      => 'trial',
        ], true);

        $response = $this->runTenantFilterForHost('budi.localhost:5000');

        $this->assertNull($response);
        $this->assertTrue(TenantContext::isTenant());
        $this->assertSame((int) $tenantId, TenantContext::id());
        $this->assertSame('budi', TenantContext::subdomain());
    }

    public function testUnknownSubdomainReturns404(): void
    {
        $response = $this->runTenantFilterForHost('tidakada.localhost:5000');

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(404, $response->getStatusCode());
        $this->assertFalse(TenantContext::isTenant());
    }

    public function testResolvesLandingHost(): void
    {
        $respBare = $this->runTenantFilterForHost('localhost:5000');
        $this->assertNull($respBare);
        $this->assertTrue(TenantContext::isLanding());
        $this->assertNull(TenantContext::id());

        TenantContext::reset();
        $respWww = $this->runTenantFilterForHost('www.localhost:5000');
        $this->assertNull($respWww);
        $this->assertTrue(TenantContext::isLanding());
    }

    public function testReservedOrInvalidSubdomainReturns404(): void
    {
        $reserved = $this->runTenantFilterForHost('admin.localhost:5000');
        $invalid  = $this->runTenantFilterForHost('-bad.localhost:5000');

        $this->assertInstanceOf(ResponseInterface::class, $reserved);
        $this->assertSame(404, $reserved->getStatusCode());
        $this->assertInstanceOf(ResponseInterface::class, $invalid);
        $this->assertSame(404, $invalid->getStatusCode());
    }

    public function testSuspendedAndInactiveTenantsAreBlocked(): void
    {
        $model = new TenantEntityModel();
        $model->insert([
            'name'      => 'Toko Suspend',
            'subdomain' => 'suspendku',
            'status'    => TenantStatus::SUSPENDED,
            'plan'      => 'trial',
        ]);
        $model->insert([
            'name'      => 'Toko Nonaktif',
            'subdomain' => 'nonaktifku',
            'status'    => TenantStatus::INACTIVE,
            'plan'      => 'trial',
        ]);

        $respSuspended = $this->runTenantFilterForHost('suspendku.localhost:5000');
        $respInactive  = $this->runTenantFilterForHost('nonaktifku.localhost:5000');

        $this->assertInstanceOf(ResponseInterface::class, $respSuspended);
        $this->assertSame(403, $respSuspended->getStatusCode());
        $this->assertInstanceOf(ResponseInterface::class, $respInactive);
        $this->assertSame(403, $respInactive->getStatusCode());
    }
}
