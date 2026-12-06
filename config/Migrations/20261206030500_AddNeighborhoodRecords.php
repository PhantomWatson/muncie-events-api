<?php
declare(strict_types=1);

use Cake\ORM\TableRegistry;
use Migrations\BaseMigration;

class AddNeighborhoodRecords extends BaseMigration
{
    /**
     * Change Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/migrations/5/guides/writing-migrations/migration-methods.html#the-change-method
     *
     * @return void
     */
    public function change(): void
    {
        $neighborhoods = [
            'Anthony-Northside',
            'Aultshire',
            'Ball State University',
            'Blaine',
            'Carlton',
            'Cowing Park',
            'Downtown',
            'East Central',
            'Eastside',
            'Forest Park',
            'Gatewood',
            'Gilbert',
            'Granville',
            'Halteman',
            'Industry',
            'Johnson Woods',
            'Kenmore',
            'Lantern/Pearwood/Keller',
            'Ludingwood',
            'McKinley',
            'Meadow Park',
            'Minnetrista',
            'Morningside',
            'Normandy',
            'Northview',
            'Norwood',
            'Old West End',
            'Orchard Lawn',
            'Pettigrew Acres',
            'Pine Terrace',
            'Pineview',
            'Riverside/Normal City',
            'Robinwood',
            'Saddlebrook',
            'Sky Park',
            'South Central',
            'Southeast',
            'Southside',
            'Sunset Knoll',
            'Thomas Park/Avondale',
            'University Heights',
            'Westbridge',
            'Westbrier',
            'Western Oaks',
            'Western Woods',
            'Westminster Village',
            'Westridge',
            'Westside',
            'Whitely',
            'Willow Lake',
            'Yorktowne-Breckinridge',
        ];
        $neighborhoodsTable = TableRegistry::getTableLocator()->get('Neighborhoods');
        foreach ($neighborhoods as $name) {
            if (!$neighborhoodsTable->exists(['name' => $name])) {
                $neighborhood = $neighborhoodsTable->newEntity(['name' => $name]);
                if (!$neighborhoodsTable->save($neighborhood)) {
                    throw new \RuntimeException('Failed to save neighborhood: ' . $name . ' Errors: ' . json_encode($neighborhood->getErrors()));
                }
            }
        }
    }
}
