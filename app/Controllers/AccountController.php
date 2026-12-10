<?php

namespace App\Controllers;

use App\Enums\UserRole;
use App\Libraries\AuthService;
use App\Libraries\TenantContext;
use CodeIgniter\HTTP\RedirectResponse;

class AccountController extends BaseController
{
    public function passwordForm(): string
    {
        return view('account/password', [
            'title'      => lang('Auth.changePasswordTitle'),
            'mustChange' => (bool) session()->get('auth_must_change_password'),
        ]);
    }

    public function updatePassword(): RedirectResponse
    {
        $currentPassword = (string) $this->request->getPost('current_password');
        $newPassword     = (string) $this->request->getPost('new_password');
        $confirmPassword = (string) $this->request->getPost('confirm_password');

        if ($newPassword !== $confirmPassword) {
            return redirect()->back()->with('error', lang('Auth.passwordMismatch'));
        }

        $userId = (int) session()->get('auth_user_id');
        $result = (new AuthService())->changePassword($userId, $currentPassword, $newPassword);

        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error'] ?? lang('Auth.currentPasswordInvalid'));
        }

        $role   = (string) session()->get('auth_role');
        $target = (TenantContext::isPlatform() && $role === UserRole::SUPER_ADMIN)
            ? '/admin/dashboard'
            : '/dashboard';

        return redirect()->to($target)->with('success', lang('Auth.passwordUpdated'));
    }
}
