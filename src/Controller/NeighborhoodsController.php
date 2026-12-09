<?php

namespace App\Controller;

use App\Application;
use App\Model\Entity\Location;
use App\Model\Entity\Neighborhood;
use Cake\Http\Response;
use Cake\Routing\Router;

class NeighborhoodsController extends AppController
{
    /**
     * Initialize method
     *
     * @return Response|null
     * @throws Exception
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->Authentication->allowUnauthenticated([
            'view',
        ]);
    }

    public function view($slug = '', $direction = null): void
    {
        /** @var Neighborhood $neighborhood */
        $neighborhood = $this->fetchTable('Neighborhoods')
            ->find()
            ->contain(['NeighborhoodAliases'])
            ->where(['slug' => $slug])
            ->firstOrFail();

        $direction = $direction ?? 'upcoming';
        if (!in_array($direction, ['upcoming', 'past'])) {
            $direction = 'upcoming';
        }

        // Get all events at locations at the specified neighborhood
        $baseQuery = $this->Events
            ->find('published')
            ->find('withAllAssociated')
            ->where([
                'Events.location_id IN' => $this->fetchTable('Locations')
                    ->find()
                    ->select(['Locations.id'])
                    ->where(['Locations.neighborhood_id' => $neighborhood->id]),
            ]);

        $mainQuery = (clone $baseQuery)->find($direction);
        $oppositeDirection = Application::oppositeDirection($direction);
        $oppositeDirectionQuery = (clone $baseQuery)->find($oppositeDirection);

        $locations = $this->fetchTable('Locations')
            ->find()
            ->select(['name', 'slug'])
            ->where(['neighborhood_id' => $neighborhood->id])
            ->distinct(['name', 'slug'])
            ->orderByAsc('name')
            ->toArray();
        usort($locations, function (Location $a, Location $b) {
            return strcasecmp(
                preg_replace('/^the /i', '', $a->name),
                preg_replace('/^the /i', '', $b->name)
            );
        });
        $locationOptions = array_map(fn (Location $location) => [
            'name' => $location->name,
            'path' => Router::url([
                'prefix' => false,
                'controller' => 'Events',
                'action' => 'location',
                $location->slug,
            ]),
        ], $locations);

        $this->set([
            'count' => $mainQuery->count(),
            'countOppositeDirection' => $oppositeDirectionQuery->count(),
            'direction' => $direction,
            'events' => $this->paginate($mainQuery, [
                'order' => [
                    'date' => $direction == 'past' ? 'DESC' : 'ASC',
                    'time_start' => 'ASC',
                ]
            ]),
            'oppositeDirection' => $oppositeDirection,
            'pageTitle' => $neighborhood->name,
            'neighborhood' => $neighborhood,
            'locations' => $locationOptions,
        ]);
    }
}
