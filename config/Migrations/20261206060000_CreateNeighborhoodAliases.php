<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateNeighborhoodAliases extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Creates the neighborhood_aliases table, which holds alternate names for neighborhoods
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('neighborhood_aliases', [
            'collation' => 'utf8mb4_unicode_ci',
            'encoding' => 'utf8mb4',
        ])
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('name', 'string', [
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('search_name', 'string', [
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('neighborhood_id', 'integer', [
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(['search_name'], ['unique' => true])
            ->addIndex(['neighborhood_id'])
            ->addForeignKey('neighborhood_id', 'neighborhoods', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->create();
    }
}
