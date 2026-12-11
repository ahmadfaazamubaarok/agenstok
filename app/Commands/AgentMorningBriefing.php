<?php

namespace App\Commands;

use App\Libraries\AgentBriefingService;
use App\Libraries\TenantContext;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * Jalankan "rapat pagi" agen gudang. Dijadwalkan via cron, contoh setiap pukul 06.00 WIB:
 *   0 6 * * * cd /path/ke/agenstok && php spark agen:rapat-pagi >> writable/logs/agen.log 2>&1
 */
class AgentMorningBriefing extends BaseCommand
{
    protected $group       = 'Agenstok';
    protected $name        = 'agen:rapat-pagi';
    protected $description = 'Agen memeriksa semua gudang dan menaruh usulan di Inbox Persetujuan.';
    protected $usage       = 'agen:rapat-pagi [--tenant=subdomain]';
    protected $options     = [
        '--tenant' => 'Hanya jalankan untuk satu tenant (subdomain).',
    ];

    public function run(array $params)
    {
        $subdomain = (string) (CLI::getOption('tenant') ?? '');
        $service   = new AgentBriefingService();

        if ($subdomain !== '') {
            $tenant = Database::connect()->table('tenants')->where('subdomain', $subdomain)->get()->getRowArray();
            if (! is_array($tenant)) {
                CLI::error('Tenant "' . $subdomain . '" tidak ditemukan.');

                return EXIT_ERROR;
            }
            $results = [$this->runOne($service, $tenant)];
        } else {
            $tenants = Database::connect()->table('tenants')->where('status', \App\Enums\TenantStatus::ACTIVE)->get()->getResultArray();
            $results = array_map(fn (array $t): array => $this->runOne($service, $t), $tenants);
        }

        $failed = 0;
        foreach ($results as $res) {
            if ($res['ok'] ?? false) {
                CLI::write('[' . $res['subdomain'] . '] ' . $res['summary'], 'green');
            } else {
                $failed++;
                CLI::write('[' . $res['subdomain'] . '] ' . ($res['error'] ?? 'gagal'), 'yellow');
            }
        }

        return $failed > 0 && $failed === count($results) ? EXIT_ERROR : EXIT_SUCCESS;
    }

    /**
     * @param array<string, mixed> $tenant
     * @return array<string, mixed>
     */
    private function runOne(AgentBriefingService $service, array $tenant): array
    {
        TenantContext::setTenant($tenant, $tenant['subdomain'] . '.cli');
        $res              = $service->run((int) $tenant['id'], 'cron');
        $res['subdomain'] = $tenant['subdomain'];
        TenantContext::reset();

        return $res;
    }
}
