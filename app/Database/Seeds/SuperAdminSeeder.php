<?php

namespace App\Database\Seeds;

use App\Enums\UserRole;
use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run()
    {
        $email    = trim((string) env('SUPERADMIN_EMAIL', ''));
        $password = (string) env('SUPERADMIN_PASSWORD', '');
        $name     = trim((string) env('SUPERADMIN_NAME', 'Super Admin'));

        if ($email === '' || $password === '') {
            throw new RuntimeException('SUPERADMIN_EMAIL dan SUPERADMIN_PASSWORD harus diisi di .env.');
        }

        $email = strtolower($email);
        $now   = gmdate('Y-m-d H:i:s');

        $existing = $this->db->table('users')
            ->where('tenant_id IS NULL', null, false)
            ->where('email', $email)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $this->db->table('users')->insert([
            'uuid'                 => Uuid::v4(),
            'tenant_id'            => null,
            'role'                 => UserRole::SUPER_ADMIN,
            'name'                 => $name !== '' ? $name : 'Super Admin',
            'email'                => $email,
            'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
    }
}
