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
            ->contain([
                'NeighborhoodAliases',
                'NeighborhoodWebsites' => ['sort' => ['NeighborhoodWebsites.id' => 'ASC']],
            ])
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
            'locations' => $this->getNeighborhoodLocationOptions($neighborhood->id),
        ]);
    }

    /**
     * @param int $neighborhoodId
     * @return array{name: string, path: string}[]
     */
    private function getNeighborhoodLocationOptions(int $neighborhoodId): array
    {
        $locationsWithUpcoming = $this->fetchTable('Locations')
            ->find('withUpcomingEvents')
            ->select(['name', 'slug'])
            ->where(['neighborhood_id' => $neighborhoodId])
            ->distinct(['name', 'slug'])
            ->orderByAsc('name')
            ->toArray();
        usort($locationsWithUpcoming, function (Location $a, Location $b) {
            return strcasecmp(
                preg_replace('/^the /i', '', $a->name),
                preg_replace('/^the /i', '', $b->name)
            );
        });

        // Use the list of location with upcoming events as a filter to get just the remaining locations
        $conditions = ['neighborhood_id' => $neighborhoodId];
        if ($locationsWithUpcoming) {
            $conditions['slug NOT IN'] = array_map(fn (Location $location) => $location->slug, $locationsWithUpcoming);
        }
        $locationsWithNoUpcoming = $this->fetchTable('Locations')
            ->find()
            ->select(['name', 'slug'])
            ->where($conditions)
            ->distinct(['name', 'slug'])
            ->orderByAsc('name')
            ->toArray();
        usort($locationsWithNoUpcoming, function (Location $a, Location $b) {
            return strcasecmp(
                preg_replace('/^the /i', '', $a->name),
                preg_replace('/^the /i', '', $b->name)
            );
        });

        return [
            'withUpcoming' => $this->prepLocationOptions($locationsWithUpcoming),
            'withNoUpcoming' => $this->prepLocationOptions($locationsWithNoUpcoming),
        ];
    }

    /**
     * @param array<Location> $locations
     * @return list<array{name: string, path: string}>
     */
    private function prepLocationOptions(array $locations): array
    {
        return array_map(fn (Location $location) => [
            'name' => $location->name,
            'path' => Router::url([
                'prefix' => false,
                'controller' => 'Events',
                'action' => 'location',
                $location->slug,
            ]),
        ], $locations);
    }
}
