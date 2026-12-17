<?php
namespace App\Controller\Admin;

use App\Model\Entity\Location;
use App\Model\Entity\Neighborhood;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\Utility\Hash;

/**
 * Neighborhoods Controller
 *
 * Manages neighborhoods and the locations in them
 */
class NeighborhoodsController extends AdminController
{
    /**
     * "Neighborhoods" page
     *
     * @return void
     */
    public function index(): void
    {
        $query = $this
            ->fetchTable('Neighborhoods')
            ->find();
        $neighborhoods = $query
            ->select([
                'Neighborhoods.id',
                'Neighborhoods.name',
                'events_count' => $this
                    ->fetchTable('Events')
                    ->find()
                    ->select(['total' => $query->func()->count('*')])
                    ->where([
                        'Events.location_id IN' => $this
                            ->fetchTable('Locations')
                            ->find()
                            ->select(['Locations.id'])
                            ->where(['Locations.neighborhood_id' => $query->identifier('Neighborhoods.id')]),
                    ]),
                'locations_count' => $this
                    ->fetchTable('Locations')
                    ->find()
                    ->select(['total' => $query->func()->count('*')])
                    ->where(['Locations.neighborhood_id' => $query->identifier('Neighborhoods.id')]),
                'websites_count' => $this
                    ->fetchTable('NeighborhoodWebsites')
                    ->find()
                    ->select(['total' => $query->func()->count('*')])
                    ->where(['NeighborhoodWebsites.neighborhood_id' => $query->identifier('Neighborhoods.id')])
            ])
            ->contain(['NeighborhoodAliases'])
            ->orderByAsc('Neighborhoods.name')
            ->all()
            ->toList();

        $this->set([
            'neighborhoods' => $neighborhoods,
            'pageTitle' => 'Neighborhoods',
        ]);
    }

    public function view(int $neighborhoodId): void
    {
        $query = $this
            ->fetchTable('Neighborhoods')
            ->find();

        /** @var Neighborhood $neighborhood */
        $neighborhood = $query
            ->where(['Neighborhoods.id' => $neighborhoodId])
            ->contain([
                'Locations' => ['sort' => ['Locations.name' => 'ASC']],
                'NeighborhoodAliases' => ['sort' => ['NeighborhoodAliases.name' => 'ASC']],
                'NeighborhoodWebsites' => ['sort' => ['NeighborhoodWebsites.id' => 'ASC']],
            ])
            ->firstOrFail();

        $this->set([
            'neighborhood' => $neighborhood,
            'pageTitle' => $neighborhood->name . ' Neighborhood',
        ]);
    }

    /**
     * Creates a neighborhood
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $this->request->allowMethod('post');

        $neighborhoodsTable = $this->fetchTable('Neighborhoods');
        $neighborhood = $neighborhoodsTable->newEntity([
            'name' => trim((string)$this->request->getData('name')),
        ]);
        if ($neighborhoodsTable->save($neighborhood)) {
            $this->Flash->success("Neighborhood \"$neighborhood->name\" created.");
        } else {
            $this->flashSaveErrors('The neighborhood could not be created.', $neighborhood);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Deletes a neighborhood alias
     *
     * @param string $neighborhoodId Neighborhood ID
     * @param string $aliasId Neighborhood alias ID
     * @return \Cake\Http\Response|null
     */
    public function deleteAlias(string $neighborhoodId, string $aliasId): ?Response
    {
        $this->request->allowMethod(['delete', 'post']);

        $aliasesTable = $this->fetchTable('NeighborhoodAliases');
        $alias = $aliasesTable
            ->find()
            ->where(['id' => $aliasId, 'neighborhood_id' => $neighborhoodId])
            ->firstOrFail();
        $aliasesTable->deleteOrFail($alias);
        $this->Flash->success("Alias \"$alias->name\" deleted.");

        return $this->redirect($this->referer(['action' => 'index']));
    }

    /**
     * Adds a website to a neighborhood
     *
     * @param string $neighborhoodId Neighborhood ID
     * @return \Cake\Http\Response|null
     */
    public function addWebsite(string $neighborhoodId): ?Response
    {
        $this->request->allowMethod('post');

        $neighborhood = $this->fetchTable('Neighborhoods')->get($neighborhoodId);
        $websitesTable = $this->fetchTable('NeighborhoodWebsites');
        $website = $websitesTable->newEntity([
            'name' => $this->request->getData('name'),
            'neighborhood_id' => $neighborhood->id,
            'url' => $this->request->getData('url'),
        ]);
        if ($websitesTable->save($website)) {
            $this->Flash->success("Website added to \"$neighborhood->name\".");
        } else {
            $this->flashSaveErrors('The website could not be added.', $website);
        }

        return $this->redirect($this->referer(['action' => 'index']));
    }

    /**
     * Deletes a neighborhood website
     *
     * @param string $neighborhoodId Neighborhood ID
     * @param string $websiteId Neighborhood website ID
     * @return \Cake\Http\Response|null
     */
    public function deleteWebsite(string $neighborhoodId, string $websiteId): ?Response
    {
        $this->request->allowMethod(['delete', 'post']);

        $websitesTable = $this->fetchTable('NeighborhoodWebsites');
        $website = $websitesTable
            ->find()
            ->where(['id' => $websiteId, 'neighborhood_id' => $neighborhoodId])
            ->firstOrFail();
        $websitesTable->deleteOrFail($website);
        $this->Flash->success('Website deleted.');

        return $this->redirect($this->referer(['action' => 'index']));
    }

    /**
     * Deletes a neighborhood and its locations
     *
     * @param string $neighborhoodId Neighborhood ID
     * @return \Cake\Http\Response|null
     */
    public function delete(string $neighborhoodId): ?Response
    {
        $this->request->allowMethod(['delete', 'post']);

        $neighborhoodsTable = $this->fetchTable('Neighborhoods');
        if ($neighborhoodsTable->delete($neighborhoodsTable->get($neighborhoodId))) {
            $this->Flash->success('Neighborhood deleted.');
        } else {
            $this->Flash->error('The neighborhood could not be deleted.');
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Adds a location to a neighborhood, creating the location if no location has that name yet
     *
     * @param string $neighborhoodId Neighborhood ID
     * @return \Cake\Http\Response|null
     */
    public function addLocation(string $neighborhoodId): ?Response
    {
        $this->request->allowMethod('post');

        $neighborhood = $this->fetchTable('Neighborhoods')->get($neighborhoodId);
        $name = trim((string)$this->request->getData('name'));
        $locationsTable = $this->fetchTable('Locations');

        /** @var Location|null $location */
        $location = $locationsTable->find()->where(['name' => $name])->first();

        if (!$location) {
            $this->Flash->error('Location not found');
            return $this->redirect(['action' => 'index']);
        }

        // A location can only be in one neighborhood, so don't silently move it
        if ($location->neighborhood_id !== null) {
            $this->Flash->error(
                $location->neighborhood_id === $neighborhood->id
                    ? 'That neighborhood already has that location'
                    : 'That location is already in another neighborhood',
            );

            return $this->redirect(['action' => 'index']);
        }

        $location->neighborhood_id = $neighborhood->id;
        if ($locationsTable->save($location)) {
            $this->Flash->success("Location \"$location->name\" added");
        } else {
            $this->flashSaveErrors('The location could not be added', $location);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Deletes a location from a neighborhood
     *
     * @param string $neighborhoodId Neighborhood ID
     * @param string $locationId Location ID
     * @return \Cake\Http\Response|null
     */
    public function deleteLocation(string $neighborhoodId, string $locationId): ?Response
    {
        $this->request->allowMethod(['delete', 'post']);

        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable
            ->find()
            ->where(['id' => $locationId, 'neighborhood_id' => $neighborhoodId])
            ->firstOrFail();
        $locationsTable->deleteOrFail($location);
        $this->Flash->success('Location deleted.');

        return $this->redirect($this->referer(['action' => 'index']));
    }

    /**
     * Displays an error message that includes the entity's validation and rule errors
     *
     * @param string $message General error message
     * @param \Cake\Datasource\EntityInterface $entity Entity that failed to save
     * @return void
     */
    private function flashSaveErrors(string $message, EntityInterface $entity): void
    {
        $errors = Hash::flatten($entity->getErrors());
        $this->Flash->error(trim($message . ' ' . implode(' ', $errors)));
    }
}
