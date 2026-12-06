<?php
declare(strict_types=1);

use App\Model\Entity\Event;
use Cake\Utility\Text;
use Migrations\BaseMigration;

class ReplaceRegionsWithNeighborhoods extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Replaces regions with neighborhoods and expands the locations table
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('neighborhoods')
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
            ->addColumn('slug', 'string', [
                'limit' => 255,
                'null' => false,
            ])
            ->addIndex(['name'])
            ->create();

        $this->table('locations')
            ->addColumn('slug', 'string', [
                'after' => 'name',
                'default' => '',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('address', 'string', [
                'after' => 'slug',
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('neighborhood_id', 'integer', [
                'after' => 'address',
                'default' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('autosuggest', 'boolean', [
                'after' => 'neighborhood_id',
                'default' => true,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'null' => true,
            ])
            ->addIndex(['neighborhood_id'])
            ->addForeignKey('neighborhood_id', 'neighborhoods', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'CASCADE',
            ])
            ->update();

        // Give existing locations their slugs
        foreach ($this->fetchAll('SELECT id, name FROM locations') as $location) {
            $this->getUpdateBuilder()
                ->update('locations')
                ->set('slug', Event::getLocationSlug($location['name']))
                ->where(['id' => $location['id']])
                ->execute();
        }

        $this->table('tags')
            ->removeColumn('is_region')
            ->update();
    }

    /**
     * Reverses this migration, aside from restoring any dropped data
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('tags')
            ->addColumn('is_region', 'boolean', [
                'after' => 'user_id',
                'default' => false,
                'null' => false,
            ])
            ->update();

        $this->table('locations')
            ->dropForeignKey('neighborhood_id')
            ->update();

        $this->table('locations')
            ->removeIndex(['neighborhood_id'])
            ->removeColumn('slug')
            ->removeColumn('address')
            ->removeColumn('neighborhood_id')
            ->removeColumn('autosuggest')
            ->removeColumn('created')
            ->removeColumn('modified')
            ->update();

        $this->table('neighborhoods')->drop()->save();
    }
}
