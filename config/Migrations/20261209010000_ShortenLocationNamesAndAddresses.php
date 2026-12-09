<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class ShortenLocationNamesAndAddresses extends BaseMigration
{
    /**
     * Reduces the maximum length of locations.name and locations.address to 100 characters
     *
     * @return void
     */
    public function up(): void
    {
        $this->changeLimits(100);
    }

    /**
     * Reverses this migration
     *
     * @return void
     */
    public function down(): void
    {
        $this->changeLimits(255);
    }

    /**
     * Sets the maximum length of locations.name and locations.address
     *
     * @param int $limit Maximum number of characters
     * @return void
     */
    private function changeLimits(int $limit): void
    {
        $this->table('locations')
            ->changeColumn('address', 'string', [
                'default' => null,
                'limit' => $limit,
                'null' => true,
            ])
            ->changeColumn('name', 'string', [
                'limit' => $limit,
                'null' => false,
            ])
            ->update();
    }
}
