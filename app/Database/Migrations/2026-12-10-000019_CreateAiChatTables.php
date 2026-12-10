<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAiChatTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('ai_chat_sessions')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'uuid' => [
                    'type'       => 'CHAR',
                    'constraint' => 36,
                ],
                'tenant_id' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                ],
                'user_id' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                ],
                'channel' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'default'    => 'web',
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 140,
                    'default'    => 'Percakapan Baru',
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                ],
                'updated_at' => [
                    'type' => 'DATETIME',
                ],
            ]);

            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('uuid', 'uq_ai_chat_sessions_uuid');
            $this->forge->addKey(['tenant_id', 'user_id', 'updated_at'], false, false, 'idx_ai_sessions_tenant_user_upd');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_ai_sessions_tenant');
            $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_ai_sessions_user');
            $this->forge->createTable('ai_chat_sessions', true, [
                'ENGINE'  => 'InnoDB',
                'CHARSET' => 'utf8mb4',
                'COLLATE' => 'utf8mb4_unicode_ci',
            ]);
        }

        if (! $this->db->tableExists('ai_chat_messages')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'session_id' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                ],
                'tenant_id' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                ],
                'role' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 16,
                ],
                'content' => [
                    'type' => 'TEXT',
                ],
                'meta_json' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                ],
            ]);

            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['session_id', 'id'], false, false, 'idx_ai_messages_session_id');
            $this->forge->addKey(['tenant_id', 'created_at'], false, false, 'idx_ai_messages_tenant_created');
            $this->forge->addForeignKey('session_id', 'ai_chat_sessions', 'id', 'CASCADE', 'CASCADE', 'fk_ai_messages_session');
            $this->forge->createTable('ai_chat_messages', true, [
                'ENGINE'  => 'InnoDB',
                'CHARSET' => 'utf8mb4',
                'COLLATE' => 'utf8mb4_unicode_ci',
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('ai_chat_messages', true);
        $this->forge->dropTable('ai_chat_sessions', true);
    }
}
