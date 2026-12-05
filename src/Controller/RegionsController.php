<?php

namespace App\Controller;

use App\Application;
use App\Model\Entity\Tag;

class RegionsController extends AppController
{
    public function view($idAndSlug = '', $direction = null): void
    {
        $regionId = explode('-', $idAndSlug)[0];

        /** @var Tag $region */
        $region = $this->fetchTable('Tags')
            ->find('region', regionId: $regionId)
            ->firstOrFail();

        $direction = $direction ?? 'upcoming';
        if (!in_array($direction, ['upcoming', 'past'])) {
            $direction = 'upcoming';
        }

        $baseQuery = $this->Events
            ->find('published')
            ->find('withAllAssociated')
            ->find('withTagId', tagId: $region->id);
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
            'pageTitle' => ucwords($region->name),
            'region' => $region,
        ]);
    }
}
