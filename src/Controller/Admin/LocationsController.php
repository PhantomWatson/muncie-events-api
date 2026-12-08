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
     * Updates a location's address, autosuggest value, name, and/or neighborhood in response to an AJAX request
     *
     * @param string $locationId Location ID
     * @return \Cake\Http\Response
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function edit(string $locationId): Response
    {
        $this->request->allowMethod('patch');

        // CSRF protection: other sites can't send this header without a CORS preflight, which this URL doesn't allow
        if (!$this->request->is('ajax')) {
            throw new BadRequestException('Locations can only be edited via AJAX');
        }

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

        if ($locationsTable->save($location)) {
            $body = ['location' => $location->extract(['address', 'autosuggest', 'name', 'neighborhood_id'])];
            $status = 200;
        } else {
            $body = ['error' => implode(' ', Hash::flatten($location->getErrors()))];
            $status = 422;
        }

        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode($body));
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
        $query
            ->select(['latest_event_date' => $latestEventDate])
            ->enableAutoFields()
            ->contain(['Neighborhoods']);
        $query->getSelectTypeMap()->addDefaults(['latest_event_date' => 'date']);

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
}
