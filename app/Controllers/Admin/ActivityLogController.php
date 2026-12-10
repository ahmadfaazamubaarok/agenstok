<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ActivityLogService;
use Config\Database;

class ActivityLogController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = $this->resolvePerPage();
        $filters = [
            'date_from' => (string) ($this->request->getGet('date_from') ?? ''),
            'date_to'   => (string) ($this->request->getGet('date_to') ?? ''),
            'tenant_id' => (string) ($this->request->getGet('tenant_id') ?? ''),
            'user_id'   => (string) ($this->request->getGet('user_id') ?? ''),
            'action'    => (string) ($this->request->getGet('action') ?? ''),
        ];

        $result  = (new ActivityLogService())->listAll($filters, $page, $perPage);
        $db      = Database::connect();
        $tenants = $db->table('tenants')
            ->select('id, name, subdomain')
            ->orderBy('name', 'ASC')
            ->limit(500)
            ->get()
            ->getResultArray();

        $userBuilder = $db->table('users')
            ->select('id, name, tenant_id')
            ->orderBy('name', 'ASC');
        if ($filters['tenant_id'] === 'platform') {
            $userBuilder->where('tenant_id IS NULL', null, false);
        } elseif ($filters['tenant_id'] !== '') {
            $userBuilder->where('tenant_id', (int) $filters['tenant_id']);
        }
        $users = $userBuilder->limit(500)->get()->getResultArray();

        return view('admin/activity_logs/index', [
            'title'   => 'Activity Log',
            'logs'    => $result['items'],
            'total'   => $result['total'],
            'page'    => $result['page'],
            'perPage' => $result['per_page'],
            'filters' => $filters,
            'tenants' => $tenants,
            'users'   => $users,
        ]);
    }
}
