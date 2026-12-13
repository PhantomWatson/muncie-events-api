<?php
namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * LocationsFixture
 */
class LocationsFixture extends TestFixture
{
    const LOCATION_WITH_NEIGHBORHOOD = 1;
    const LOCATION_WITHOUT_AUTOSUGGEST = 2;
    const LOCATION_WITHOUT_EVENTS = 3;
    const SEARCHABLE_LOCATION = 4;
    const NAME_WITHOUT_EVENTS = 'Unused Test Venue';

    public array $records = [
        [
            'id' => self::LOCATION_WITH_NEIGHBORHOOD,
            'name' => EventsFixture::MERGE_LOCATION_A,
            'slug' => EventsFixture::MERGE_LOCATION_A_SLUG,
            'address' => '100 Test Street',
            'is_mappable' => true,
            'neighborhood_id' => NeighborhoodsFixture::NEIGHBORHOOD_ID,
            'autosuggest' => true,
        ],
        [
            'id' => self::LOCATION_WITHOUT_AUTOSUGGEST,
            'name' => EventsFixture::MERGE_LOCATION_B,
            'slug' => EventsFixture::MERGE_LOCATION_B_SLUG,
            'address' => '200 Test Street',
            'is_mappable' => false,
            'neighborhood_id' => null,
            'autosuggest' => false,
        ],
        [
            'id' => self::LOCATION_WITHOUT_EVENTS,
            'name' => self::NAME_WITHOUT_EVENTS,
            'slug' => 'unused-test-venue',
            'address' => null,
            'neighborhood_id' => null,
            'autosuggest' => true,
        ],
        [
            'id' => self::SEARCHABLE_LOCATION,
            'name' => EventsFixture::SEARCHABLE_LOCATION,
            'slug' => 'searchable-location',
            'address' => null,
            'neighborhood_id' => null,
            'autosuggest' => false,
        ],
    ];
}
