<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddRegionsAndLocations extends BaseMigration
{
    public bool $autoId = false;

    public function change(): void
    {
        $this->table('tags')
            ->addColumn('is_region', 'boolean', [
                'after' => 'user_id',
                'default' => false,
                'null' => false,
            ])
            ->update();

        $this->table('locations')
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
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('locations_tags')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('location_id', 'integer', [
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('tag_id', 'integer', [
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(['location_id', 'tag_id'], ['unique' => true])
            ->addIndex(['tag_id'])
            ->addForeignKey('location_id', 'locations', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->create();
    }
}
