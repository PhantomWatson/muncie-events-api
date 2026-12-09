<?php

namespace App\Controller;

use App\Application;
use App\Model\Entity\Neighborhood;
use Cake\Http\Response;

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
        ]);
    }
}
