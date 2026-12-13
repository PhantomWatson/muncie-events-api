<?php
namespace App\Test\TestCase\Controller;

use App\Model\Entity\Event;
use App\Test\Fixture\CategoriesFixture;
use App\Test\Fixture\EventsFixture;
use App\Test\Fixture\LocationsFixture;
use App\Test\Fixture\NeighborhoodsFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\ApplicationTest;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the location fields of the event form
 */
class EventFormLocationTest extends ApplicationTest
{
    public array $fixtures = [
        'app.Categories',
        'app.Events',
        'app.EventsImages',
        'app.EventSeries',
        'app.EventsTags',
        'app.Images',
        'app.Locations',
        'app.Neighborhoods',
        'app.Tags',
        'app.Users',
    ];

    /**
     * Sets up this set of tests
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        // Set once per test, since building the session isn't possible after a request has been made
        $this->session($this->getUserSession(UsersFixture::ADMIN_USER));
    }

    /**
     * Tests that the form suggests each autosuggestable name once and offers neighborhoods
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testFormViewVariables()
    {
        $this->addSecondLocationWithSameName();
        $this->get(['controller' => 'Events', 'action' => 'add']);
        $this->assertResponseOk();
        $this->assertEquals(
            [EventsFixture::MERGE_LOCATION_A, LocationsFixture::NAME_WITHOUT_EVENTS],
            $this->viewVariable('locationNames')
        );
        $this->assertResponseContains('name="neighborhood_id"');
        $this->assertResponseContains(NeighborhoodsFixture::NEIGHBORHOOD_NAME);
    }

    /**
     * Tests that the edit form is loaded with the event's location selected
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditFormSelectsCurrentLocation()
    {
        $this->get(['controller' => 'Events', 'action' => 'edit', EventsFixture::EVENT_AT_MERGE_LOCATION_A]);
        $this->assertResponseOk();
        $this->assertSame(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD, $this->viewVariable('selectedLocationId'));
        $this->assertCount(1, $this->viewVariable('locationMatches'));
    }

    /**
     * Tests that the user chooses which of two same-named locations an event is associated with
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testAddAtSelectedExistingLocation()
    {
        $secondId = $this->addSecondLocationWithSameName();
        $this->addEvent(['location' => EventsFixture::MERGE_LOCATION_A, 'location_id' => (string)$secondId]);
        $this->assertRedirect();

        $event = $this->getNewestEvent();
        $this->assertSame($secondId, $event->location_id);
        $this->assertEquals('999 Other Street', $event->location_address);
        $this->assertEquals(5, $this->countLocations());
    }

    /**
     * Tests that a new location is created along with its event
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testAddWithNewLocation()
    {
        $this->addEvent([
            'address' => '5 New Street',
            'location' => 'Brand New Venue',
            'neighborhood_id' => (string)NeighborhoodsFixture::NEIGHBORHOOD_ID,
        ]);
        $this->assertRedirect();

        /** @var \App\Model\Entity\Location $location */
        $location = TableRegistry::getTableLocator()
            ->get('Locations')
            ->find()
            ->where(['name' => 'Brand New Venue'])
            ->firstOrFail();
        $this->assertEquals('5 New Street', $location->address);
        $this->assertSame(NeighborhoodsFixture::NEIGHBORHOOD_ID, $location->neighborhood_id);

        $event = $this->getNewestEvent();
        $this->assertSame($location->id, $event->location_id);
        $this->assertEquals('Brand New Venue', $event->location_name);
        $this->assertEquals('5 New Street', $event->location_address);
    }

    /**
     * Tests that an existing name never results in a second location, whatever else is submitted
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testAddDoesNotDuplicateExistingName()
    {
        $this->addEvent([
            'address' => 'A different address',
            'location' => strtoupper(EventsFixture::MERGE_LOCATION_A),
        ]);
        $this->assertRedirect();
        $this->assertSame(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD, $this->getNewestEvent()->location_id);
        $this->assertEquals(4, $this->countLocations());
    }

    /**
     * Provides submissions whose location can't be determined or created
     *
     * @return array
     */
    public static function badLocationProvider(): array
    {
        return [
            'ambiguous name' => [['location' => EventsFixture::MERGE_LOCATION_A]],
            'name too long' => [['location' => str_repeat('a', 101)]],
            'unknown neighborhood' => [['location' => 'Brand New Venue', 'neighborhood_id' => '999999']],
        ];
    }

    /**
     * Tests that no event is created or updated when its location can't be determined or created
     *
     * @param array $data Location data
     * @return void
     * @throws \PHPUnit\Exception
     */
    #[DataProvider('badLocationProvider')]
    public function testBadLocationPreventsSaving(array $data)
    {
        $this->addSecondLocationWithSameName();
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $eventCount = $eventsTable->find()->count();

        $this->addEvent($data);
        $this->assertResponseOk();
        $this->assertEquals($eventCount, $eventsTable->find()->count());

        $this->editEvent($data + ['title' => 'Should not be saved']);
        $this->assertResponseOk();
        $this->assertFalse($eventsTable->exists(['title' => 'Should not be saved']));
        $this->assertEquals(5, $this->countLocations());
    }

    /**
     * Tests that a new location isn't left behind when its event fails to save
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testFailedEventDoesNotLeaveNewLocation()
    {
        $this->addEvent(['location' => 'Brand New Venue', 'title' => '']);
        $this->assertResponseOk();
        $this->assertEquals(4, $this->countLocations());
    }

    /**
     * Tests that a lone location's missing neighborhood is filled in by a submission, but its blank address isn't
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testBlankNeighborhoodOfOnlyMatchIsFilledIn()
    {
        $this->addEvent([
            'location' => LocationsFixture::NAME_WITHOUT_EVENTS,
            'location_id' => (string)LocationsFixture::LOCATION_WITHOUT_EVENTS,
            'neighborhood_id' => (string)NeighborhoodsFixture::NEIGHBORHOOD_ID,
        ]);
        $this->assertRedirect();

        $location = TableRegistry::getTableLocator()
            ->get('Locations')
            ->get(LocationsFixture::LOCATION_WITHOUT_EVENTS);
        $this->assertNull($location->address);
        $this->assertSame(NeighborhoodsFixture::NEIGHBORHOOD_ID, $location->neighborhood_id);
        $this->assertEquals(4, $this->countLocations());
    }

    /**
     * Tests that entering an address for a name whose location has a blank address creates a new location
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testNewAddressLeavesBlankLocationUnaltered()
    {
        $this->addEvent([
            'address' => '3 Filled Street',
            'location' => LocationsFixture::NAME_WITHOUT_EVENTS,
            'location_id' => 'new',
        ]);
        $this->assertRedirect();

        $location = TableRegistry::getTableLocator()
            ->get('Locations')
            ->get(LocationsFixture::LOCATION_WITHOUT_EVENTS);
        $this->assertNull($location->address);
        $this->assertEquals(5, $this->countLocations());
        $newest = $this->getNewestEvent();
        $this->assertEquals('3 Filled Street', $newest->location_address);
        $this->assertNotEquals(LocationsFixture::LOCATION_WITHOUT_EVENTS, $newest->location_id);
    }

    /**
     * Tests that a new address's location gets the submitted neighborhood, which may be none, not the existing one's
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testNewAddressUsesSubmittedNeighborhood()
    {
        $locationsTable = TableRegistry::getTableLocator()->get('Locations');
        $existing = $locationsTable->get(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD);
        foreach (['', (string)NeighborhoodsFixture::NEIGHBORHOOD_ID] as $i => $neighborhoodId) {
            $this->addEvent([
                'address' => $i . ' Unique Street',
                'location' => $existing->name,
                'location_id' => 'new',
                'neighborhood_id' => $neighborhoodId,
            ]);
            $this->assertRedirect();

            $newLocation = $locationsTable->get($this->getNewestEvent()->location_id);
            $this->assertNotEquals($existing->id, $newLocation->id);
            $this->assertEquals($neighborhoodId === '' ? null : (int)$neighborhoodId, $newLocation->neighborhood_id);
        }
    }

    /**
     * Tests that a new address can't duplicate the blank address of a location with the same name
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testNewAddressCannotDuplicateExistingAddress()
    {
        $this->addEvent([
            'address' => '',
            'location' => LocationsFixture::NAME_WITHOUT_EVENTS,
            'location_id' => 'new',
        ]);
        $this->assertResponseOk();
        $this->assertEquals(4, $this->countLocations());
    }

    /**
     * Tests that a submission can't replace an address or neighborhood that a location already has
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testExistingFieldsAreNotOverwritten()
    {
        $locationsTable = TableRegistry::getTableLocator()->get('Locations');
        $original = $locationsTable->get(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD);

        $this->editEvent([
            'address' => 'Replacement',
            'location' => EventsFixture::MERGE_LOCATION_A,
            'neighborhood_id' => '999999',
        ]);
        $this->assertRedirect();

        $location = $locationsTable->get(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD);
        $this->assertEquals($original->address, $location->address);
        $this->assertSame($original->neighborhood_id, $location->neighborhood_id);
    }

    /**
     * Tests that a location isn't updated when the event fails to save
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testFailedEventDoesNotUpdateLocation()
    {
        $this->addEvent([
            'address' => '3 Filled Street',
            'location' => LocationsFixture::NAME_WITHOUT_EVENTS,
            'title' => '',
        ]);
        $this->assertResponseOk();
        $this->assertNull(
            TableRegistry::getTableLocator()
                ->get('Locations')
                ->get(LocationsFixture::LOCATION_WITHOUT_EVENTS)
                ->address
        );
    }

    /**
     * Tests that editing an event can move it to a new location
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testEditWithNewLocation()
    {
        $this->editEvent(['address' => '', 'location' => 'Brand New Venue']);
        $this->assertRedirect();

        $event = $this->getEditedEvent();
        $this->assertEquals('Brand New Venue', $event->location_name);
        $this->assertEquals('brand-new-venue', $event->associated_location->slug);
        $this->assertNotEquals(LocationsFixture::LOCATION_WITH_NEIGHBORHOOD, $event->location_id);
        $this->assertEquals(5, $this->countLocations());
    }

    /**
     * Tests that virtual events share one location while keeping their own URLs
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testVirtualEventsShareOneLocation()
    {
        // A virtual location with a URL, as created before virtual events shared a location
        $locationsTable = TableRegistry::getTableLocator()->get('Locations');
        $locationsTable->saveOrFail($locationsTable->newEntity([
            'address' => 'https://example.com/a',
            'name' => Event::VIRTUAL_LOCATION,
        ]));

        $locationIds = [];
        foreach (['https://example.com/a', 'https://example.com/b'] as $url) {
            $this->addEvent(['address' => $url, 'location' => Event::VIRTUAL_LOCATION]);
            $this->assertRedirect();
            $event = $this->getNewestEvent();
            $this->assertEquals($url, $event->location_address);
            $locationIds[] = $event->location_id;
        }

        $this->editEvent(['address' => 'https://example.com/c', 'location' => Event::VIRTUAL_LOCATION]);
        $this->assertRedirect();
        $event = $this->getEditedEvent();
        $this->assertEquals('https://example.com/c', $event->location_address);
        $locationIds[] = $event->location_id;

        $this->assertCount(1, array_unique($locationIds));
        $this->assertNull($locationsTable->get($locationIds[0])->address);
        $this->assertEquals(6, $this->countLocations());
    }

    /**
     * Tests that a duplicated event keeps its location and, if virtual, its URL
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testDuplicateKeepsLocation()
    {
        $this->addEvent(['address' => 'https://example.com', 'location' => Event::VIRTUAL_LOCATION]);
        $original = $this->getNewestEvent();

        $this->post(
            ['controller' => 'Events', 'action' => 'duplicate', $original->id],
            ['date' => date('Y-m-d', strtotime('+2 days'))]
        );
        $this->assertRedirect();

        $duplicate = $this->getNewestEvent();
        $this->assertNotEquals($original->id, $duplicate->id);
        $this->assertSame($original->location_id, $duplicate->location_id);
        $this->assertEquals('https://example.com', $duplicate->location_address);
    }

    /**
     * Tests that pages listing or filtering events by location use the associated locations
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testPagesUseAssociatedLocations()
    {
        $this->get('/location/' . EventsFixture::MERGE_LOCATION_A_SLUG . '/past');
        $this->assertResponseOk();
        $this->assertEquals(EventsFixture::MERGE_LOCATION_A, $this->viewVariable('locationName'));
        $this->assertEquals(2, $this->viewVariable('count'));
        $this->assertResponseContains('100 Test Street');

        $this->get(['controller' => 'Events', 'action' => 'locationsPast']);
        $this->assertResponseOk();
        $this->assertContains(
            ['name' => EventsFixture::MERGE_LOCATION_B, 'slug' => EventsFixture::MERGE_LOCATION_B_SLUG],
            $this->viewVariable('locations')
        );

        $this->get(['controller' => 'Events', 'action' => 'view', EventsFixture::EVENT_AT_MERGE_LOCATION_A]);
        $this->assertResponseOk();
        $this->assertResponseContains(EventsFixture::MERGE_LOCATION_A);
        $this->assertResponseContains('100 Test Street');

        $this->get(['controller' => 'Events', 'action' => 'search', '?' => ['q' => 'test venue a', 'direction' => 'past']]);
        $this->assertResponseOk();
        $this->assertEquals(2, $this->viewVariable('counts')['past']);
    }

    /**
     * Tests the endpoint that the form uses to look up locations by name, which anonymous users can use
     *
     * @return void
     * @throws \PHPUnit\Exception
     */
    public function testLookup()
    {
        $secondId = $this->addSecondLocationWithSameName();
        $this->_session = [];
        $this->get('/locations/lookup?name=' . urlencode(EventsFixture::MERGE_LOCATION_A));
        $this->assertResponseOk();
        $locations = json_decode((string)$this->_response->getBody(), true)['locations'];
        $this->assertEquals(
            [LocationsFixture::LOCATION_WITH_NEIGHBORHOOD, $secondId],
            array_column($locations, 'id')
        );

        $this->get('/locations/lookup?name=Merge');
        $this->assertEquals('{"locations":[]}', (string)$this->_response->getBody());
    }

    /**
     * @param array $data Fields that differ from the defaults
     * @return array
     */
    private function getEventData(array $data): array
    {
        return $data + [
            'category_id' => CategoriesFixture::DEFAULT_CATEGORY_ID,
            'customTags' => '',
            'date' => date('Y-m-d', strtotime('tomorrow')),
            'description' => 'Description',
            'location_details' => '',
            'time_start' => '17:00',
            'title' => 'Form test event',
        ];
    }

    /**
     * @param array $data Fields that differ from the defaults
     * @return void
     * @throws \PHPUnit\Exception
     */
    private function addEvent(array $data): void
    {
        $this->post(['controller' => 'Events', 'action' => 'add'], $this->getEventData($data));
    }

    /**
     * @param array $data Fields that differ from the defaults
     * @return void
     * @throws \PHPUnit\Exception
     */
    private function editEvent(array $data): void
    {
        $this->post(
            ['controller' => 'Events', 'action' => 'edit', EventsFixture::EVENT_AT_MERGE_LOCATION_A],
            $this->getEventData($data)
        );
    }

    /**
     * Gives the name of an existing location to another location
     *
     * @return int ID of the renamed location
     */
    private function addSecondLocationWithSameName(): int
    {
        $locationsTable = TableRegistry::getTableLocator()->get('Locations');
        $location = $locationsTable->get(LocationsFixture::LOCATION_WITHOUT_AUTOSUGGEST);
        $location->name = EventsFixture::MERGE_LOCATION_A;
        $location->address = '999 Other Street';
        $locationsTable->saveOrFail($location);
        $locationsTable->saveOrFail($locationsTable->newEntity(['autosuggest' => false, 'name' => 'Hidden Venue']));

        return $location->id;
    }

    private function countLocations(): int
    {
        return TableRegistry::getTableLocator()->get('Locations')->find()->count();
    }

    private function getNewestEvent(): Event
    {
        /** @var Event $event */
        $event = TableRegistry::getTableLocator()
            ->get('Events')
            ->find()
            ->contain(['AssociatedLocations'])
            ->orderByDesc('Events.id')
            ->firstOrFail();

        return $event;
    }

    private function getEditedEvent(): Event
    {
        /** @var Event $event */
        $event = TableRegistry::getTableLocator()
            ->get('Events')
            ->get(EventsFixture::EVENT_AT_MERGE_LOCATION_A, contain: ['AssociatedLocations']);

        return $event;
    }
}
