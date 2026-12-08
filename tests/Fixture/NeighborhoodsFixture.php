<?php
namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * NeighborhoodsFixture
 */
class NeighborhoodsFixture extends TestFixture
{
    const NEIGHBORHOOD_ID = 1;
    const NEIGHBORHOOD_NAME = 'Test Neighborhood';

    public array $records = [
        [
            'id' => self::NEIGHBORHOOD_ID,
            'name' => self::NEIGHBORHOOD_NAME,
            'search_name' => 'testneighborhood',
            'slug' => 'test-neighborhood',
        ],
    ];
}
