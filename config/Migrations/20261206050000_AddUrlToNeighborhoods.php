<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddUrlToNeighborhoods extends BaseMigration
{
    /**
     * Adds neighborhoods.url
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('neighborhoods')
            ->addColumn('url', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->update();
    }
}
