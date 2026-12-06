<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddLocationIdToEvents extends BaseMigration
{
    /**
     * Adds events.location_id, which references locations.id
     *
     * No foreign key is added because the events table uses MyISAM, which doesn't support them.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('events')
            ->addColumn('location_id', 'integer', [
                'after' => 'description',
                'default' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(['location_id'])
            ->update();
    }
}
