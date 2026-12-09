<?php
declare(strict_types=1);

use App\Model\Entity\Event;
use Migrations\BaseMigration;

class AddVirtualUrlToEvents extends BaseMigration
{
    /**
     * Adds events.virtual_url and copies the URLs of existing virtual events into it from events.address
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('events')
            ->addColumn('virtual_url', 'string', [
                'after' => 'location_details',
                'default' => '',
                'limit' => 255,
                'null' => false,
            ])
            ->update();

        // Matches on events.location, since events might not have had their location_id values populated yet
        $this->execute(sprintf(
            "UPDATE events SET virtual_url = TRIM(address) WHERE TRIM(location) = '%s'",
            Event::VIRTUAL_LOCATION
        ));
    }

    /**
     * Reverses this migration
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('events')
            ->removeColumn('virtual_url')
            ->update();
    }
}
