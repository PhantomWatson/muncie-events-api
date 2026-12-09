<?php
namespace App\Controller\Api\V1;

use App\Alert\NewEventAlert;
use App\Controller\ApiController;
use App\Form\EventForm;
use App\Model\Entity\Event;
use App\Model\Entity\Location;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InternalErrorException;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Exception;

/**
 * Class EventsController
 * @package App\Controller\V1
 * @property \App\Model\Table\EventsTable $Events
 */
class EventsController extends ApiController
{
    public array $paginate = [
        'limit' => 50,
        'order' => [
            'Events.date' => 'asc',
            'Events.time_start' => 'asc',
        ],
    ];

    /**
     * Initialization hook method
     *
     * @return void
     * @throws Exception
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->allowUnauthenticated([
            'category',
            'upcoming',
            'index',
            'search',
            'view',
        ]);
    }

    /**
     * /events endpoint
     *
     * @return void
     * @throws BadRequestException
     * @throws Exception
     */
    public function index()
    {
        $this->request->allowMethod('get');

        $this->loadComponent('ApiPagination');
        $start = $this->request->getQuery('start');
        $end = $this->request->getQuery('end');
        $tags = $this->request->getQuery('withTags');
        if (!$start) {
            throw new BadRequestException('The parameter "start" is required');
        }

        $query = $this->Events
            ->find('forApi', $this->getFinderOptions())
            ->find('startingOn', date: $start)
            ->find('endingOn', date: $end)
            ->find('tagged', tags: $tags);

        $this->set([
            'events' => $this->paginate($query),
        ]);
        $this->viewBuilder()->setOption('serialize', ['events']);
    }

    /**
     * /events/upcoming endpoint
     *
     * @return void
     * @throws Exception
     */
    public function upcoming()
    {
        $this->request->allowMethod('get');

        $this->loadComponent('ApiPagination');
        $tags = $this->request->getQuery('withTags');
        $query = $this->Events
            ->find('forApi', $this->getFinderOptions())
            ->find('upcoming')
            ->find('tagged', tags: $tags);

        $this->set([
            'events' => $this->paginate($query),
        ]);
        $this->viewBuilder()->setOption('serialize', ['events', 'pagination']);
    }

    /**
     * /events/search endpoint
     *
     * @param string|null $direction Either null or "past"
     * @return void
     * @throws BadRequestException
     * @throws Exception
     */
    public function search($direction = null)
    {
        $this->request->allowMethod('get');

        if (!in_array($direction, [null, 'past'])) {
            throw new BadRequestException(
                "Unrecognized direction: \"$direction\". This must either be \"past\" or left blank."
            );
        }

        $this->loadComponent('ApiPagination');
        $search = (string)$this->request->getQuery('q');
        $search = trim($search);
        if (!$search) {
            throw new BadRequestException('The parameter "q" is required');
        }

        $categoryId = $this->request->getQuery('category');
        if ($categoryId) {
            $categoryExists = TableRegistry::getTableLocator()
                ->get('Categories')
                ->exists(['id' => $categoryId]);
            if (!$categoryExists) {
                throw new BadRequestException("Category with ID $categoryId not found");
            }
        }

        // Matching IDs are collected with a UNION of ID-only queries, since the associations contained by the 'forApi'
        // finder add columns that cause a column-count mismatch when the full queries are unioned
        $baseQuery = $this->Events
            ->find('published')
            ->find($direction ?? 'upcoming')
            ->select(['Events.id']);
        if ($categoryId) {
            $baseQuery->where(['Events.category_id' => $categoryId]);
        }
        $matchesEventDetails = (clone $baseQuery)
            ->find('search', search: $this->request->getQueryParams());
        $matchesTag = (clone $baseQuery)
            ->find('tagged', tags: [$search]);
        $finalQuery = $this->Events
            ->find('forApi', $this->getFinderOptions())
            ->where(['Events.id IN' => $matchesEventDetails->union($matchesTag)]);

        $this->set([
            'events' => $this->paginate($finalQuery),
        ]);
        $this->viewBuilder()->setOption('serialize', ['events', 'pagination']);
    }

    /**
     * /events/category endpoint
     *
     * @param int|null $categoryId Category ID
     * @return void
     * @throws BadRequestException
     * @throws Exception
     */
    public function category($categoryId = null)
    {
        $this->request->allowMethod('get');

        $this->loadComponent('ApiPagination');
        if (!$categoryId) {
            throw new BadRequestException('Category ID is required');
        }

        $categoryExists = TableRegistry::getTableLocator()
            ->get('Categories')
            ->exists(['id' => $categoryId]);
        if (!$categoryExists) {
            throw new BadRequestException("Category with ID $categoryId not found");
        }

        $tags = $this->request->getQuery('withTags');
        $query = $this->Events
            ->find('forApi', $this->getFinderOptions())
            ->find('upcoming')
            ->find('inCategory', categoryId: $categoryId)
            ->find('tagged', tags: $tags);

        $this->set([
            'events' => $this->paginate($query),
        ]);
        $this->viewBuilder()->setOption('serialize', ['events', 'pagination']);
    }

    /**
     * GET /event/{eventID} endpoint
     *
     * @param int|null $eventId Event ID
     * @return void
     */
    public function view($eventId = null)
    {
        $this->request->allowMethod('get');

        if (!$eventId) {
            throw new BadRequestException('Event ID is required');
        }

        $eventExists = $this->Events->exists(['id' => $eventId]);
        if (!$eventExists) {
            throw new BadRequestException("Event with ID $eventId not found");
        }

        $event = $this->Events
            ->find('forApi', $this->getFinderOptions())
            ->where(['Events.id' => $eventId])
            ->first();

        $this->set([
            'event' => $event,
        ]);
        $this->viewBuilder()->setOption('serialize', ['event']);
    }

    /**
     * Returns an array of options for the main 'forApi' finder, based on request data
     *
     * @return array
     */
    private function getFinderOptions()
    {
        return [];
    }

    /**
     * POST /event endpoint
     *
     * @return void
     * @throws BadRequestException
     */
    public function add()
    {
        $this->request->allowMethod('post');

        $data = $this->request->getData();
        $data['user_id'] = $this->tokenUser ? $this->tokenUser->id : null;
        $data['published'] = false;
        $data['approved_by'] = null;

        // Add blank values for missing keys
        $optionalFields = [
            'location_details' => '',
            'address' => '',
            'cost' => '',
            'age_restriction' => '',
            'source' => '',
            'tag_ids' => [],
            'tag_names' => [],
            'images' => [],
        ];
        foreach ($optionalFields as $optionalField => $blankValue) {
            if (!isset($data[$optionalField])) {
                $data[$optionalField] = $blankValue;
            }
        }

        // Normalize 'date' string/array to an array
        $dates = $this->request->getData('date');
        if (!$dates) {
            throw new BadRequestException('No date specified');
        }
        if (!is_array($dates)) {
            $dates = [$dates];
        }

        // Fetch or create location
        /** @var \App\Model\Table\LocationsTable $locationsTable */
        $locationsTable = $this->fetchTable('Locations');
        [$location, $isNewLocation] = $locationsTable->resolveForEventForm($data) ?? [null, false];

        // Add event(s)
        $addedEvents = [];
        sort($dates);
        $eventForm = new EventForm();
        try {
            foreach ($dates as $date) {
                $addedEvents[] = $eventForm->addSingleEvent($data, $date, $this->tokenUser, $location);
            }
        } catch (Exception $e) {
            // On error, avoid creating an orphaned location
            if ($isNewLocation) {
                $locationsTable->deleteIfUnused($location);
            }

            throw $e;
        }
        $this->saveLocationChanges($location);

        // Associate events with a series, if applicable
        if (count($dates) > 1) {
            $seriesTitle = $data['title'];
            $addedEvents = $eventForm->addEventSeries($addedEvents, $seriesTitle, $this->tokenUser);
        }

        // Send Slack notification
        if (!defined('PHPUNIT_RUNNING') || !PHPUNIT_RUNNING) {
            NewEventAlert::send($addedEvents[0]->title);
        }

        $this->set([
            'event' => $addedEvents[0],
        ]);
        $this->viewBuilder()->setOption('serialize', ['event']);
    }

    /**
     * PATCH /event/{eventId} endpoint
     *
     * @param int|null $eventId Event ID
     * @return void
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    public function edit($eventId = null)
    {
        $this->request->allowMethod('patch');

        // Get event
        $eventExists = $this->Events->exists(['id' => $eventId]);
        if (!$eventExists) {
            throw new BadRequestException("Event with ID $eventId not found");
        }
        $event = $this->Events->get($eventId, contain: [
            'AssociatedLocations',
            'Categories',
            'EventSeries',
            'Images',
            'Tags',
            'Users',
        ]);

        // Check user permission
        if (!$this->tokenUser || $event->user_id != $this->tokenUser->id) {
            throw new ForbiddenException('You don\'t have permission to edit that event');
        }

        // Throw exception if any protected fields are in request data
        $data = $this->request->getData();
        foreach ($event->updateProtectedFields as $protectedField) {
            if (isset($data[$protectedField])) {
                throw new BadRequestException("The $protectedField field is not allowed");
            }
        }

        // Update event
        $eventForm = new EventForm();
        if (isset($data['date'])) {
            if (!is_string($data['date'])) {
                throw new BadRequestException(sprintf(
                    "Error: Date must be passed as a string when editing an event (%s provided)",
                    gettype($data['date'])
                ));
            }
            $data['date'] = $eventForm->parseDate($data['date']);
        }
        foreach (['time_start', 'time_end'] as $timeField) {
            if (!isset($data[$timeField])) {
                continue;
            }
            $data[$timeField] = $eventForm->parseTime($data[$timeField]);
        }
        $this->Events->patchEntity($event, $data, [
            'fields' => [
                'title',
                'description',
                'location_details',
                'category_id',
                'date',
                'time_start',
                'time_end',
                'age_restriction',
                'cost',
                'source',
            ],
        ]);
        $event->processTags($data['tag_ids'] ?? [], $data['tag_names'] ?? []);
        $event->setImageJoinData($data['images'] ?? []);
        $event->category = $this->Events->Categories->get($event->category_id);
        [$location, $isNewLocation] = $this->resolveEditedLocation($event, $data);
        if ($location) {
            $url = $data['address'] ?? $event->virtual_url;
            $event->setAssociatedLocation($location, is_string($url) ? $url : '');
        }
        $saved = $this->Events->save($event, [
            'associated' => ['Images', 'Tags'],
        ]);
        if (!$saved) {
            // On error, avoid creating an orphaned location
            if ($isNewLocation) {
                $this->fetchTable('Locations')->deleteIfUnused($location);
            }
            $msg = $eventForm->getEventErrorMessage($event);
            throw new BadRequestException($msg);
        }
        $this->saveLocationChanges($location);

        $this->set([
            'event' => $event,
        ]);
        $this->viewBuilder()->setOption('serialize', ['event']);
    }

    /**
     * Determines the location that an event is being moved to or kept at by an edit request
     *
     * @param \App\Model\Entity\Event $event Event being edited, with AssociatedLocations contained
     * @param array $data Request data
     * @return array{0: \App\Model\Entity\Location|null, 1: bool} The location (null if the request doesn't affect it)
     *                                                            and whether it was just created
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function resolveEditedLocation(Event $event, array $data): array
    {
        $hasAddress = isset($data['address']);
        if (!isset($data['location']) && !$hasAddress && !isset($data['location_id'])) {
            return [null, false];
        }

        $current = $event->associated_location;
        $name = $data['location'] ?? $current?->name;
        $locationNameIsUnchanged = is_string($name) && $current && strcasecmp(trim($name), $current->name) === 0;

        // Keep the current location unless the request distinguishes a different one
        $locationIsUnchanged = $locationNameIsUnchanged && !$hasAddress;

        /** @var \App\Model\Table\LocationsTable $locationsTable */
        $locationsTable = $this->fetchTable('Locations');

        return $locationsTable->resolveForEventForm([
            'address' => $data['address'] ?? null,
            'location' => $name,
            'location_id' => $data['location_id'] ?? ($locationIsUnchanged ? (string)$current->id : null),
        ]) ?? [null, false];
    }

    /**
     * Saves any address that the request added to an existing location
     *
     * @param \App\Model\Entity\Location|null $location Location of the saved event
     * @return void
     */
    private function saveLocationChanges(?Location $location): void
    {
        if ($location?->isDirty() && !$this->fetchTable('Locations')->save($location)) {
            Log::error('Error updating location #' . $location->id . ' from the API');
        }
    }

    /**
     * DELETE /event/{eventId} endpoint
     *
     * @param int $eventId Event ID
     * @return void
     * @throws InternalErrorException
     * @throws ForbiddenException
     * @throws BadRequestException
     */
    public function delete($eventId = null)
    {
        $this->request->allowMethod('delete');

        $exists = $this->Events->exists(['id' => $eventId]);
        if (!$exists) {
            throw new BadRequestException(
                'The selected event could not be found, possibly because it has already been deleted.'
            );
        }

        $event = $this->Events->get($eventId);

        // Check user permission
        if (!$this->tokenUser || $event->user_id != $this->tokenUser->id) {
            throw new ForbiddenException('You don\'t have permission to delete that event');
        }

        if (!$this->Events->delete($event)) {
            throw new InternalErrorException(
                'The event could not be deleted. Please try again. Or contact an administrator for assistance.'
            );
        }

        $this->set204Response();
    }
}
