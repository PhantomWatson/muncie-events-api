<?php
namespace App\Test\TestCase\Controller\Admin;

use App\Model\Entity\Event;
use App\Model\Entity\Location;
use App\Test\Fixture\EventsFixture;
use App\Test\Fixture\LocationsFixture;
use App\Test\Fixture\NeighborhoodsFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\ApplicationTest;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Controller\Admin\LocationsController Test Case
 *
 * @link \App\Controller\Admin\LocationsController
 */
class LocationsControllerTest extends ApplicationTest
{
    use IntegrationTestTrait;

    /**
     * Fixtures
     *
     * @var array
     */
    public array $fixtures = [
        'app.Events',
        'app.Users',
        'app.Categories',
        'app.EventSeries',
        'app.Images',
        'app.Tags',
        'app.EventsImages',
        'app.EventsTags',
        'app.Locations',
        'app.Neighborhoods',
    ];

    /**
     * Tests that a non-admin user is redirected away from the index page
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testIndexRequiresAdmin()
    {
        $this->session($this->getUserSession(UsersFixture::USER_NOT_SUBSCRIBED));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
        ]);
        $this->assertRedirect();
    }

    /**
     * Tests that a logged-out visitor is redirected away from the index page
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testIndexRequiresLogin()
    {
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
        ]);
        $this->assertRedirect();
    }

    /**
     * Tests that the index page shows each location's details and the date of its most recent event
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testIndexAsAdmin()
    {
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
        ]);
        $this->assertResponseOk();

        $locations = [];
        foreach ($this->viewVariable('locations') as $location) {
            $locations[$location->id] = $location;
        }
        $this->assertCount(3, $locations);

        $location = $locations[LocationsFixture::LOCATION_WITH_NEIGHBORHOOD];
        $this->assertEquals(NeighborhoodsFixture::NEIGHBORHOOD_NAME, $location->neighborhood->name);
        $this->assertEquals('2019-03-15', $location->latest_event_date->format('Y-m-d'));
        $this->assertNull($locations[LocationsFixture::LOCATION_WITHOUT_EVENTS]->latest_event_date);
        $this->assertSame(2, $location->event_count);
        $this->assertSame(0, $locations[LocationsFixture::LOCATION_WITHOUT_EVENTS]->event_count);

        $this->assertResponseContains(EventsFixture::MERGE_LOCATION_A);
        $this->assertResponseContains('100 Test Street');
        $this->assertResponseContains(NeighborhoodsFixture::NEIGHBORHOOD_NAME);
        $this->assertResponseContains('Mar 15, 2019');
        $this->assertResponseContains('✅');
        $this->assertResponseContains('❌');
    }

    /**
     * Provides each sortable column and the ID of the location expected to be listed first
     *
     * @return array
     */
    public static function sortProvider(): array
    {
        return [
            'address' => ['Locations.address', 'desc', LocationsFixture::LOCATION_WITHOUT_AUTOSUGGEST],
            'autosuggest' => ['Locations.autosuggest', 'asc', LocationsFixture::LOCATION_WITHOUT_AUTOSUGGEST],
            'latest event' => ['latest_event_date', 'desc', LocationsFixture::LOCATION_WITH_NEIGHBORHOOD],
            'name' => ['Locations.name', 'desc', LocationsFixture::LOCATION_WITHOUT_EVENTS],
            'neighborhood' => ['Neighborhoods.name', 'desc', LocationsFixture::LOCATION_WITH_NEIGHBORHOOD],
        ];
    }

    /**
     * Tests that the index page can be sorted by each of its columns
     *
     * @param string $sort Field to sort by
     * @param string $direction Sort direction
     * @param int $expectedFirstId ID of the location expected to be listed first
     * @return void
     * @throws \PHPUnit\Exception
     */
    #[DataProvider('sortProvider')]
    public function testIndexSorting(string $sort, string $direction, int $expectedFirstId)
    {
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
            '?' => ['direction' => $direction, 'sort' => $sort],
        ]);
        $this->assertResponseOk();

        $locations = iterator_to_array($this->viewVariable('locations'), false);
        $this->assertEquals($expectedFirstId, $locations[0]->id);
    }

    /**
     * Tests that the index page is paginated
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testIndexPagination()
    {
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
            '?' => ['limit' => 2, 'page' => 2],
        ]);
        $this->assertResponseOk();

        $locations = iterator_to_array($this->viewVariable('locations'), false);
        $this->assertCount(1, $locations);
        $this->assertEquals(LocationsFixture::LOCATION_WITHOUT_EVENTS, $locations[0]->id);
    }

    /**
     * Provides filter strings and the IDs of the locations expected to match them
     *
     * @return array
     */
    public static function filterProvider(): array
    {
        return [
            'address substring' => ['200 test', [LocationsFixture::LOCATION_WITHOUT_AUTOSUGGEST]],
            'name substring' => ['unused', [LocationsFixture::LOCATION_WITHOUT_EVENTS]],
            'no match' => ['nonexistent', []],
            'wildcards are literal' => ['%', []],
        ];
    }

    /**
     * Tests that the index page only shows locations whose name or address contains the filter string
     *
     * @param string $filter Filter string
     * @param int[] $expectedIds IDs of the locations expected to be listed
     * @return void
     * @throws \PHPUnit\Exception
     */
    #[DataProvider('filterProvider')]
    public function testIndexFilter(string $filter, array $expectedIds)
    {
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
            '?' => ['filter' => $filter],
        ]);
        $this->assertResponseOk();

        $ids = [];
        foreach ($this->viewVariable('locations') as $location) {
            $ids[] = $location->id;
        }
        $this->assertEquals($expectedIds, $ids);
    }

    /**
     * Tests that sorting and pagination links keep the filter applied
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testIndexFilterPersistsInLinks()
    {
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
            '?' => ['filter' => 'venue', 'limit' => 1],
        ]);
        $this->assertResponseOk();
        $this->assertResponseRegExp('/href="[^"]*filter=venue[^"]*sort=Locations\.address/');
        $this->assertResponseRegExp('/data-url="[^"]*filter=venue[^"]*page=2|data-url="[^"]*page=2[^"]*filter=venue/');
    }

    /**
     * Tests that a non-admin user is redirected away from the merge action, and that no events are changed
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeRequiresAdmin()
    {
        $this->session($this->getUserSession(UsersFixture::USER_NOT_SUBSCRIBED));
        $this->post(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'merge',
            ],
            [
                'target_location' => EventsFixture::MERGE_LOCATION_A,
                'destination_location' => EventsFixture::MERGE_LOCATION_B,
            ]
        );
        $this->assertRedirect();

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        /** @var Event $event */
        $event = $eventsTable->get(EventsFixture::EVENT_AT_MERGE_LOCATION_A);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $event->location);
    }

    /**
     * Tests a successful merge as an admin
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeSuccess()
    {
        $this->enableRetainFlashMessages();
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->post(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'merge',
            ],
            [
                'target_location' => EventsFixture::MERGE_LOCATION_A,
                'destination_location' => EventsFixture::MERGE_LOCATION_B,
            ]
        );
        $this->assertResponseOk();
        $this->assertFlashMessage(sprintf(
            'Updated 2 events from "%s" to "%s".',
            EventsFixture::MERGE_LOCATION_A,
            EventsFixture::MERGE_LOCATION_B
        ));

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        foreach ([EventsFixture::EVENT_AT_MERGE_LOCATION_A, EventsFixture::EVENT_AT_MERGE_LOCATION_A_2] as $eventId) {
            /** @var Event $event */
            $event = $eventsTable->get($eventId);
            $this->assertEquals(EventsFixture::MERGE_LOCATION_B, $event->location);
            $this->assertEquals(EventsFixture::MERGE_LOCATION_B_SLUG, $event->location_slug);
        }
    }

    /**
     * Tests that merging is rejected when the target and destination are the same
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeFailsWhenTargetAndDestinationAreTheSame()
    {
        $this->enableRetainFlashMessages();
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->post(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'merge',
            ],
            [
                'target_location' => EventsFixture::MERGE_LOCATION_A,
                'destination_location' => EventsFixture::MERGE_LOCATION_A,
            ]
        );
        $this->assertResponseOk();
        $this->assertFlashMessage('Cannot merge "' . EventsFixture::MERGE_LOCATION_A . '" into itself.');

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        /** @var Event $event */
        $event = $eventsTable->get(EventsFixture::EVENT_AT_MERGE_LOCATION_A);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $event->location);
    }

    /**
     * Tests that merging is rejected when either location name is blank
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeFailsWithBlankLocation()
    {
        $this->enableRetainFlashMessages();
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->post(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'merge',
            ],
            [
                'target_location' => '',
                'destination_location' => EventsFixture::MERGE_LOCATION_B,
            ]
        );
        $this->assertResponseOk();
        $this->assertFlashMessage('No target location was selected.');

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        /** @var Event $event */
        $event = $eventsTable->get(EventsFixture::EVENT_AT_MERGE_LOCATION_A);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $event->location);
    }

    /**
     * Tests that merging is rejected when a location name doesn't match any known location
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeFailsWithUnknownLocation()
    {
        $this->enableRetainFlashMessages();
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->post(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'merge',
            ],
            [
                'target_location' => 'Nonexistent Location',
                'destination_location' => EventsFixture::MERGE_LOCATION_B,
            ]
        );
        $this->assertResponseOk();
        $this->assertFlashMessage('The location "Nonexistent Location" could not be found.');

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        /** @var Event $event */
        $event = $eventsTable->get(EventsFixture::EVENT_AT_MERGE_LOCATION_B);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_B, $event->location);
    }

    /**
     * Tests that the virtual event location cannot be part of a merge
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeFailsWithVirtualLocation()
    {
        $this->enableRetainFlashMessages();
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->post(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'merge',
            ],
            [
                'target_location' => Event::VIRTUAL_LOCATION,
                'destination_location' => EventsFixture::MERGE_LOCATION_B,
            ]
        );
        $this->assertResponseOk();
        $this->assertFlashMessage('"' . Event::VIRTUAL_LOCATION . '" cannot be part of a location merge.');

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        /** @var Event $event */
        $event = $eventsTable->get(EventsFixture::EVENT_AT_MERGE_LOCATION_B);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_B, $event->location);
    }

    /**
     * Tests that an admin can view the merge form, which lists the names of events' locations
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testMergeForm()
    {
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
        $this->get([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'merge',
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains(EventsFixture::MERGE_LOCATION_A);
        $this->assertResponseContains(EventsFixture::MERGE_LOCATION_B);
    }

    /**
     * Tests that an admin can update each editable field
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditSuccess()
    {
        $this->sendEdit(['address' => '', 'autosuggest' => false, 'name' => ' Renamed Venue ']);
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $location = $this->getLocation();
        $this->assertNull($location->address);
        $this->assertFalse($location->autosuggest);
        $this->assertEquals('Renamed Venue', $location->name);
        $this->assertEquals('renamed-venue', $location->slug);
    }

    /**
     * Tests that a location's neighborhood can be removed and then set again
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditNeighborhood()
    {
        $this->sendEdit(['neighborhood_id' => '']);
        $this->assertResponseOk();
        $this->assertNull($this->getLocation()->neighborhood_id);

        $this->sendEdit(['neighborhood_id' => (string)NeighborhoodsFixture::NEIGHBORHOOD_ID]);
        $this->assertResponseOk();
        $this->assertSame(NeighborhoodsFixture::NEIGHBORHOOD_ID, $this->getLocation()->neighborhood_id);
    }

    /**
     * Tests that a location can't be moved to a neighborhood that doesn't exist
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditFailsWithUnknownNeighborhood()
    {
        $this->sendEdit(['neighborhood_id' => '999999']);
        $this->assertResponseCode(422);
        $this->assertResponseContains('That neighborhood does not exist.');
        $this->assertSame(NeighborhoodsFixture::NEIGHBORHOOD_ID, $this->getLocation()->neighborhood_id);
    }

    /**
     * Tests that an invalid value is rejected with an error message
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditFailsWithBlankName()
    {
        $this->sendEdit(['name' => '  ']);
        $this->assertResponseCode(422);
        $this->assertResponseContains('Location name cannot be blank.');
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $this->getLocation()->name);
    }

    /**
     * Tests that requests lacking the AJAX header are rejected, as protection against CSRF
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditRequiresAjax()
    {
        $this->sendEdit(['name' => 'Renamed Venue'], UsersFixture::ADMIN_USER, []);
        $this->assertResponseCode(400);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $this->getLocation()->name);
    }

    /**
     * Tests that a non-admin user cannot edit locations
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditRequiresAdmin()
    {
        $this->sendEdit(['name' => 'Renamed Venue'], UsersFixture::USER_NOT_SUBSCRIBED);
        $this->assertRedirect();
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $this->getLocation()->name);
    }

    /**
     * Tests that deleting a location also deletes its events, and only its events
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testDeleteSuccess()
    {
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $eventCount = $eventsTable->find()->count();

        $this->sendDelete();
        $this->assertResponseOk();

        $this->assertFalse(
            TableRegistry::getTableLocator()
                ->get('Locations')
                ->exists(['id' => LocationsFixture::LOCATION_WITH_NEIGHBORHOOD])
        );
        $this->assertFalse($eventsTable->exists(['id' => EventsFixture::EVENT_AT_MERGE_LOCATION_A]));
        $this->assertFalse($eventsTable->exists(['id' => EventsFixture::EVENT_AT_MERGE_LOCATION_A_2]));
        $this->assertTrue($eventsTable->exists(['id' => EventsFixture::EVENT_AT_MERGE_LOCATION_B]));
        $this->assertEquals($eventCount - 2, $eventsTable->find()->count());
    }

    /**
     * Tests that delete requests lacking the AJAX header are rejected, as protection against CSRF
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testDeleteRequiresAjax()
    {
        $this->sendDelete(UsersFixture::ADMIN_USER, []);
        $this->assertResponseCode(400);
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $this->getLocation()->name);
    }

    /**
     * Tests that a non-admin user cannot delete locations
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testDeleteRequiresAdmin()
    {
        $this->sendDelete(UsersFixture::USER_NOT_SUBSCRIBED);
        $this->assertRedirect();
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $this->getLocation()->name);
    }

    /**
     * Sends a request to delete a location
     *
     * @param int $userId ID of the logged-in user
     * @param array $headers Request headers
     * @return void
     * @throws \PHPUnit\Exception
     */
    private function sendDelete(
        int $userId = UsersFixture::ADMIN_USER,
        array $headers = ['X-Requested-With' => 'XMLHttpRequest']
    ): void {
        $this->session($this->getUserSession($userId));
        $this->configRequest(['headers' => $headers]);
        $this->delete([
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'delete',
            LocationsFixture::LOCATION_WITH_NEIGHBORHOOD,
        ]);
    }

    /**
     * Sends a request to edit a location
     *
     * @param array $data Request data
     * @param int $userId ID of the logged-in user
     * @param array $headers Request headers
     * @return void
     * @throws \PHPUnit\Exception
     */
    private function sendEdit(
        array $data,
        int $userId = UsersFixture::ADMIN_USER,
        array $headers = ['X-Requested-With' => 'XMLHttpRequest']
    ): void {
        $this->session($this->getUserSession($userId));
        $this->configRequest(['headers' => $headers]);
        $this->patch(
            [
                'prefix' => 'Admin',
                'controller' => 'Locations',
                'action' => 'edit',
                LocationsFixture::LOCATION_WITH_NEIGHBORHOOD,
            ],
            $data
        );
    }

    /**
     * Returns the location that the edit tests act on
     *
     * @return \App\Model\Entity\Location
     */
    private function getLocation(): Location
    {
        /** @var Location $location */
        $location = TableRegistry::getTableLocator()
            ->get('Locations')
            ->get(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD);

        return $location;
    }
}
