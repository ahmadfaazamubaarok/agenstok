<?php

namespace App\Filters;

use App\Libraries\PermissionService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $userId = session()->get('auth_user_id');
        if ($userId === null || empty($arguments)) {
            return $this->forbidden();
        }

        $permService = new PermissionService();
        foreach ($arguments as $permissionKey) {
            if ($permService->hasPermission((int) $userId, (string) $permissionKey)) {
                return null;
            }
        }

        return $this->forbidden();
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function forbidden(): ResponseInterface
    {
        return Services::response()
            ->setStatusCode(403)
            ->setBody(view('errors/stoq/forbidden'));
    }
}
