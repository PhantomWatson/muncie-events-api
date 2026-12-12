<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveUrlFromNeighborhoods extends BaseMigration
{
    /**
     * Removes neighborhoods.url, which neighborhood_websites.url has replaced
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('neighborhoods')
            ->removeColumn('url')
            ->update();
    }

    /**
     * Restores neighborhoods.url, populating it with each neighborhood's first website
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('neighborhoods')
            ->addColumn('url', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->update();

        $this->execute(
            'UPDATE neighborhoods
            SET url = (
                SELECT neighborhood_websites.url
                FROM neighborhood_websites
                WHERE neighborhood_websites.neighborhood_id = neighborhoods.id
                ORDER BY neighborhood_websites.id
                LIMIT 1
            )'
        );
    }
}
