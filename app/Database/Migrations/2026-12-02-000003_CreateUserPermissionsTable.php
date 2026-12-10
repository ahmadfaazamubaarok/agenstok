<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateUserPermissionsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'tenant_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'user_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'permission_key' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
            ],
        ]);

        $this->forge->addPrimaryKey(['user_id', 'permission_key']);
        $this->forge->addKey('tenant_id', false, false, 'idx_user_permissions_tenant');
        $this->forge->addForeignKey(
            ['tenant_id', 'user_id'],
            'users',
            ['tenant_id', 'id'],
            'CASCADE',
            'CASCADE',
            'fk_user_permissions_user'
        );
        $this->forge->createTable('user_permissions', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('user_permissions', true);
    }
}
