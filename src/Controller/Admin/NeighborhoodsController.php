<?php
namespace App\Controller\Admin;

use App\Model\Entity\Location;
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
        $neighborhoods = $this->fetchTable('Neighborhoods')
            ->find()
            ->contain([
                'Locations' => ['sort' => ['Locations.name' => 'ASC']],
                'NeighborhoodAliases' => ['sort' => ['NeighborhoodAliases.name' => 'ASC']],
            ])
            ->orderBy(['Neighborhoods.name' => 'ASC'])
            ->all()
            ->toList();

        $this->set([
            'neighborhoods' => $neighborhoods,
            'pageTitle' => 'Neighborhoods',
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

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Updates a neighborhood's URL
     *
     * @param string $neighborhoodId Neighborhood ID
     * @return \Cake\Http\Response|null
     */
    public function edit(string $neighborhoodId): ?Response
    {
        $this->request->allowMethod(['patch', 'post', 'put']);

        $neighborhoodsTable = $this->fetchTable('Neighborhoods');
        $neighborhood = $neighborhoodsTable->get($neighborhoodId);
        $neighborhoodsTable->patchEntity($neighborhood, ['url' => trim((string)$this->request->getData('url'))]);
        if ($neighborhoodsTable->save($neighborhood)) {
            $this->Flash->success("Neighborhood \"$neighborhood->name\" updated.");
        } else {
            $this->flashSaveErrors('The neighborhood could not be updated.', $neighborhood);
        }

        return $this->redirect(['action' => 'index']);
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

        return $this->redirect(['action' => 'index']);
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
