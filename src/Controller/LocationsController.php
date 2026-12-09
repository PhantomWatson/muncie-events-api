<?php
namespace App\Controller;

use App\Model\Entity\Event;
use App\Util\GoogleMaps;
use Cake\Http\Response;
use Cake\Log\Log;
use Exception;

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

        // Anonymous users can submit events, so they need to be able to look up locations and neighborhoods
        $this->Authentication->allowUnauthenticated(['lookup', 'neighborhood']);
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

    /**
     * Returns the name of the neighborhood that the address in the query string is in, for use by the event form
     *
     * The name is that of a neighborhood in the database, which might differ from the name that Google Maps uses for
     * it if that name is one of the neighborhood's aliases. The name is NULL if the neighborhood can't be determined
     * or isn't a known neighborhood.
     *
     * @return \Cake\Http\Response
     */
    public function neighborhood(): Response
    {
        $this->request->allowMethod('get');

        $address = $this->request->getQuery('address');
        $address = is_string($address) ? trim($address) : '';

        $neighborhoodName = null;
        if ($address !== '') {
            try {
                $googleName = GoogleMaps::getNeighborhoodFromAddress($address);
                if ($googleName) {
                    $neighborhoodName = $this->fetchTable('Neighborhoods')
                        ->find('byNameOrAlias', name: $googleName)
                        ->first()
                        ?->name;
                }
            } catch (Exception $e) {
                Log::error('Error determining the neighborhood of an address', ['message' => $e->getMessage()]);
            }
        }

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode(['neighborhood' => $neighborhoodName]));
    }
}
