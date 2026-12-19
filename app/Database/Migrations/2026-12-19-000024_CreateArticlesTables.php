<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateArticlesTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('article_categories')) {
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
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'slug' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                ],
                'description' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'sort_order' => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                ],
                'updated_at' => [
                    'type' => 'DATETIME',
                ],
            ]);

            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('uuid', 'uq_article_categories_uuid');
            $this->forge->addUniqueKey('slug', 'uq_article_categories_slug');
            $this->forge->addKey(['is_active', 'sort_order'], false, false, 'idx_article_categories_active_sort');
            $this->forge->createTable('article_categories', true, [
                'ENGINE'  => 'InnoDB',
                'CHARSET' => 'utf8mb4',
                'COLLATE' => 'utf8mb4_unicode_ci',
            ]);
        }

        if (! $this->db->tableExists('articles')) {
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
                'category_id' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                    'null'     => true,
                ],
                'author_id' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                    'null'     => true,
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 180,
                ],
                'slug' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 200,
                ],
                'excerpt' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 320,
                    'null'       => true,
                ],
                'content' => [
                    'type' => 'MEDIUMTEXT',
                ],
                'cover_image' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'status' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'default'    => 'draft',
                ],
                'is_featured' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                ],
                'sort_order' => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                'view_count' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'published_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                ],
                'updated_at' => [
                    'type' => 'DATETIME',
                ],
            ]);

            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('uuid', 'uq_articles_uuid');
            $this->forge->addUniqueKey('slug', 'uq_articles_slug');
            $this->forge->addKey(['status', 'published_at'], false, false, 'idx_articles_status_pub');
            $this->forge->addKey(['category_id', 'status', 'sort_order'], false, false, 'idx_articles_cat_status_sort');
            $this->forge->addKey(['status', 'is_featured'], false, false, 'idx_articles_featured');
            $this->forge->addForeignKey('category_id', 'article_categories', 'id', 'SET NULL', 'CASCADE', 'fk_articles_category');
            $this->forge->addForeignKey('author_id', 'users', 'id', 'SET NULL', 'CASCADE', 'fk_articles_author');
            $this->forge->createTable('articles', true, [
                'ENGINE'  => 'InnoDB',
                'CHARSET' => 'utf8mb4',
                'COLLATE' => 'utf8mb4_unicode_ci',
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('articles', true);
        $this->forge->dropTable('article_categories', true);
    }
}
