<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddIsMappableToLocations extends BaseMigration
{
    /**
     * Adds locations.is_mappable, which is TRUE if Google Maps recognizes the location's address, FALSE if it doesn't,
     * and NULL if that hasn't been (or couldn't be) checked, or if the location has no address
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('locations')
            ->addColumn('is_mappable', 'boolean', [
                'after' => 'address',
                'default' => null,
                'null' => true,
            ])
            ->update();
    }

    /**
     * Removes locations.is_mappable
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('locations')
            ->removeColumn('is_mappable')
            ->update();
    }
}
