<?php
namespace App\Controller;

use App\Model\Entity\Event;
use Cake\Http\Response;

/**
 * Locations Controller
 */
class LocationsController extends AppController
{
    /**
     * Initialization hook method
     *
     * @return void
     * @throws \Exception
     */
    public function initialize(): void
    {
        parent::initialize();

        // Anonymous users can submit events, so they need to be able to look up locations
        $this->Authentication->allowUnauthenticated(['lookup']);
    }

    /**
     * Returns the locations with the name provided in the query string, for use by the event form
     *
     * @return \Cake\Http\Response
     */
    public function lookup(): Response
    {
        $this->request->allowMethod('get');

        $name = $this->request->getQuery('name');
        $name = is_string($name) ? trim($name) : '';

        // Virtual event URLs aren't offered as choices, since some belong to unpublished events
        $isSearchable = $name !== '' && strcasecmp($name, Event::VIRTUAL_LOCATION) !== 0;
        /** @var \App\Model\Table\LocationsTable $locationsTable */
        $locationsTable = $this->fetchTable('Locations');
        $locations = array_map(
            fn ($location) => $location->extract(['address', 'id', 'name', 'neighborhood_id']),
            $isSearchable ? $locationsTable->findAllByName($name) : []
        );

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode(['locations' => $locations]));
    }
}
