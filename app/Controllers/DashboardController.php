<?php

namespace App\Controllers;

use App\Enums\UserRole;
use App\Libraries\PermissionService;
use App\Libraries\TenantDashboardService;

class DashboardController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $userId      = (int) session()->get('auth_user_id');
        $isOwner     = session()->get('auth_role') === UserRole::OWNER;
        $permService = new PermissionService();
        $dashService = new TenantDashboardService();
        $dash        = $dashService->getDashboard($userId);

        $tenantId  = (int) \App\Libraries\TenantContext::id();
        $proposals = new \App\Libraries\AgentProposalService();

        return view('dashboard/index', [
            'agentPending'        => $isOwner ? $proposals->listPending($tenantId, 3) : [],
            'agentPendingCount'   => $isOwner ? $proposals->countPending($tenantId) : 0,
            'agentLastRun'        => $isOwner ? (new \App\Libraries\AgentBriefingService(null, false))->lastRun($tenantId) : null,
            'agentImpact'         => $isOwner ? (new \App\Libraries\AgentImpactService())->summary($tenantId, 30) : null,
            'title'               => 'Dashboard',
            'dash'                => $dash,
            'quest'               => $isOwner ? $dashService->getOnboardingQuest() : null,
            'isOwner'             => $isOwner,
            'permissions'         => $permService->getPermissions($userId),
            'canViewStock'        => $permService->hasPermission($userId, \App\Enums\PermissionKey::STOCK_VIEW),
            'canViewTransactions' => $permService->hasPermission($userId, \App\Enums\PermissionKey::TRANSACTION_VIEW),
            'canViewReports'      => $permService->hasPermission($userId, \App\Enums\PermissionKey::REPORT_VIEW),
        ]);
    }
}
