<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateNeighborhoodWebsites extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Creates the neighborhood_websites table and populates it from each neighborhood's non-empty url
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('neighborhood_websites', [
            'collation' => 'utf8mb4_unicode_ci',
            'encoding' => 'utf8mb4',
        ])
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('neighborhood_id', 'integer', [
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('name', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('url', 'string', [
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'null' => false,
            ])
            ->addColumn('modified', 'datetime', [
                'null' => false,
            ])
            ->addIndex(['neighborhood_id'])
            ->addForeignKey('neighborhood_id', 'neighborhoods', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->create();

        $this->execute(
            "INSERT INTO neighborhood_websites (neighborhood_id, name, url, created, modified)
            SELECT id, NULL, TRIM(url), NOW(), NOW()
            FROM neighborhoods
            WHERE url IS NOT NULL AND TRIM(url) <> ''"
        );
    }

    /**
     * Drops the neighborhood_websites table
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('neighborhood_websites')->drop()->save();
    }
}
