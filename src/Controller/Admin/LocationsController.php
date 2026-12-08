<?php
namespace App\Controller\Admin;

use App\Model\Entity\Event;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Response;
use Cake\Utility\Hash;

/**
 * Locations Controller
 *
 * @property \App\Model\Table\EventsTable $Events
 */
class LocationsController extends AdminController
{
    /**
     * Deletes a location and all of its events in response to an AJAX request
     *
     * This is done here instead of with a dependent association so that deleting a neighborhood (which deletes its
     * locations) can't also delete events
     *
     * @param string $locationId Location ID
     * @return \Cake\Http\Response
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function delete(string $locationId): Response
    {
        $this->request->allowMethod('delete');
        $this->requireAjax();

        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable->get($locationId);

        // Events go first so that if anything fails, the location remains and deletion can be retried
        $events = $this->Events
            ->find()
            ->where(['Events.location_id' => $location->id])
            ->all();
        foreach ($events as $event) {
            if (!$this->Events->delete($event)) {
                return $this->jsonResponse(
                    ['error' => 'Not all of this location\'s events could be deleted, so the location was kept.'],
                    500
                );
            }
        }
        if (!$locationsTable->delete($location)) {
            return $this->jsonResponse(['error' => 'The location could not be deleted.'], 500);
        }

        return $this->jsonResponse(['success' => true]);
    }

    /**
     * Updates a location's address, autosuggest value, name, and/or neighborhood in response to an AJAX request
     *
     * @param string $locationId Location ID
     * @return \Cake\Http\Response
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function edit(string $locationId): Response
    {
        $this->request->allowMethod('patch');

        $this->requireAjax();

        $data = array_map(
            fn ($value) => is_string($value) ? trim($value) : $value,
            (array)$this->request->getData()
        );
        foreach (['address', 'neighborhood_id'] as $nullableField) {
            if (($data[$nullableField] ?? null) === '') {
                $data[$nullableField] = null;
            }
        }

        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable->get($locationId);
        $locationsTable->patchEntity($location, $data, ['fields' => ['address', 'autosuggest', 'name', 'neighborhood_id']]);

        if (!$locationsTable->save($location)) {
            return $this->jsonResponse(['error' => implode(' ', Hash::flatten($location->getErrors()))], 422);
        }

        return $this->jsonResponse([
            'location' => $location->extract(['address', 'autosuggest', 'name', 'neighborhood_id']),
        ]);
    }

    /**
     * "Manage locations" page
     *
     * @return void
     */
    public function index(): void
    {
        $locationsTable = $this->fetchTable('Locations');
        $query = $locationsTable->find();
        $latestEventDate = $this->Events
            ->find()
            ->select(['latest' => $query->func()->max('Events.date')])
            ->where(['Events.location_id' => $query->identifier('Locations.id')]);
        $eventCount = $this->Events
            ->find()
            ->select(['total' => $query->func()->count('*')])
            ->where(['Events.location_id' => $query->identifier('Locations.id')]);
        $query
            ->select([
                'event_count' => $eventCount,
                'latest_event_date' => $latestEventDate,
            ])
            ->enableAutoFields()
            ->contain(['Neighborhoods']);
        $query->getSelectTypeMap()->addDefaults(['event_count' => 'integer', 'latest_event_date' => 'date']);

        $filter = $this->request->getQuery('filter');
        $filter = is_string($filter) ? trim($filter) : '';
        if ($filter !== '') {
            // Escape LIKE wildcards so that "%" and "_" are searched for literally
            $pattern = '%' . addcslashes($filter, '%_\\') . '%';
            $query->where([
                'OR' => [
                    'Locations.address LIKE' => $pattern,
                    'Locations.name LIKE' => $pattern,
                ],
            ]);
        }

        $this->set([
            'filter' => $filter,
            'locations' => $this->paginate($query, [
                'order' => ['Locations.name' => 'asc'],
                'sortableFields' => [
                    'Locations.address',
                    'Locations.autosuggest',
                    'Locations.name',
                    'Neighborhoods.name',
                    'latest_event_date',
                ],
            ]),
            'neighborhoods' => $locationsTable->Neighborhoods
                ->find('list')
                ->orderBy(['Neighborhoods.name' => 'ASC'])
                ->toArray(),
            'pageTitle' => 'Manage Locations',
        ]);
    }

    /**
     * Renames every event at the target location to the destination location
     *
     * @return void
     */
    public function merge(): void
    {
        // Set before validating, since failed validation returns early and still renders the form
        $locationNames = $this->Events->getUniqueLocationNames();
        $this->set([
            'locationNames' => $locationNames,
            'pageTitle' => 'Merge Locations',
        ]);

        if ($this->request->is('post')) {
            $targetLocation = trim((string)$this->request->getData('target_location'));
            $destinationLocation = trim((string)$this->request->getData('destination_location'));

            if ($targetLocation === '') {
                $this->Flash->error('No target location was selected.');
                return;
            }
            if ($destinationLocation === '') {
                $this->Flash->error('No destination location was selected.');
                return;
            }
            if ($targetLocation === $destinationLocation) {
                $this->Flash->error("Cannot merge \"$targetLocation\" into itself.");
                return;
            }
            if (in_array(Event::VIRTUAL_LOCATION, [$targetLocation, $destinationLocation], true)) {
                $this->Flash->error('"' . Event::VIRTUAL_LOCATION . '" cannot be part of a location merge.');
                return;
            }
            if (!in_array($targetLocation, $locationNames, true)) {
                $this->Flash->error("The location \"$targetLocation\" could not be found.");
                return;
            }
            if (!in_array($destinationLocation, $locationNames, true)) {
                $this->Flash->error("The location \"$destinationLocation\" could not be found.");
                return;
            }

            $count = $this->Events->mergeLocations($targetLocation, $destinationLocation);
            $this->Flash->success(sprintf(
                'Updated %d event%s from "%s" to "%s".',
                $count,
                $count == 1 ? '' : 's',
                $targetLocation,
                $destinationLocation
            ));

            // The merge removed a name from the list
            $this->set('locationNames', $this->Events->getUniqueLocationNames());
        }
    }

    /**
     * Returns a JSON response
     *
     * @param array $body Data to encode
     * @param int $status HTTP status code
     * @return \Cake\Http\Response
     */
    private function jsonResponse(array $body, int $status = 200): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode($body));
    }

    /**
     * Protects against CSRF: other sites can't send the AJAX header without a CORS preflight, which these URLs
     * don't allow
     *
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function requireAjax(): void
    {
        if (!$this->request->is('ajax')) {
            throw new BadRequestException('Locations can only be changed via AJAX');
        }
    }
}
