<?php
namespace App\Controller\Admin;

use App\Model\Entity\Event;

/**
 * Locations Controller
 *
 * @property \App\Model\Table\EventsTable $Events
 */
class LocationsController extends AdminController
{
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

        $this->set([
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
