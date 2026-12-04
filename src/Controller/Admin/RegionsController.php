<?php
namespace App\Controller\Admin;

use App\Model\Entity\Event;
use App\Model\Entity\Tag;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\Utility\Hash;

/**
 * Regions Controller
 *
 * Manages regions (tags with is_region set) and the locations associated with them
 */
class RegionsController extends AdminController
{
    /**
     * "Regions" page
     *
     * @return void
     */
    public function index(): void
    {
        $regions = $this->fetchTable('Tags')
            ->find()
            ->where(['Tags.is_region' => true])
            ->contain(['Locations' => ['sort' => ['Locations.name' => 'ASC']]])
            ->orderBy(['Tags.name' => 'ASC'])
            ->all()
            ->toList();

        // Suggestions for location name fields
        $locationNames = array_values(array_diff($this->Events->getUniqueLocationNames(), [Event::VIRTUAL_LOCATION]));

        $this->set([
            'locationNames' => $locationNames,
            'pageTitle' => 'Regions',
            'regions' => $regions,
        ]);
    }

    /**
     * Turns the existing tag with the submitted name into a region
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $this->request->allowMethod('post');

        $tagName = trim((string)$this->request->getData('tag_name'));
        $tagsTable = $this->fetchTable('Tags');
        $tag = $tagName === ''
            ? null
            : $tagsTable->find()->where(['name' => $tagName])->first();
        if (!$tag) {
            $this->Flash->error(
                $tagName === ''
                    ? 'Please enter a tag name.'
                    : "No tag named \"$tagName\" was found."
            );
        } elseif ($tag->is_region) {
            $this->Flash->error("The tag \"$tag->name\" is already a region.");
        } else {
            $tag->is_region = true;
            if ($tagsTable->save($tag)) {
                $this->Flash->success("Region \"$tag->name\" created.");
            } else {
                $this->flashSaveErrors('The region could not be created.', $tag);
            }
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Stops treating a tag as a region and removes its locations, leaving the tag in place
     *
     * @param string $tagId Tag ID
     * @return \Cake\Http\Response|null
     */
    public function delete(string $tagId): ?Response
    {
        $this->request->allowMethod(['delete', 'post']);

        $region = $this->getRegion($tagId);
        $tagsTable = $this->fetchTable('Tags');
        $deleted = $tagsTable->getConnection()->transactional(function () use ($region, $tagsTable): bool {
            foreach ($region->locations as $location) {
                $this->removeFromRegion($location->id, $region->id);
            }
            $region->is_region = false;

            return (bool)$tagsTable->save($region);
        });
        if ($deleted) {
            $this->Flash->success('Region deleted.');
        } else {
            $this->Flash->error('The region could not be deleted.');
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Adds a location to a region, creating the location if no location has that name yet
     *
     * @param string $tagId Tag ID of the region
     * @return \Cake\Http\Response|null
     */
    public function addLocation(string $tagId): ?Response
    {
        $this->request->allowMethod('post');

        $region = $this->getRegion($tagId);
        $name = trim((string)$this->request->getData('name'));
        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable->find()->where(['name' => $name])->first()
            ?? $locationsTable->newEntity(['name' => $name]);

        $locationsTagsTable = $this->fetchTable('LocationsTags');
        $link = $locationsTagsTable->newEmptyEntity();
        $saved = $locationsTable->getConnection()->transactional(
            function () use ($link, $location, $locationsTable, $locationsTagsTable, $region): bool {
                if ($location->isNew() && !$locationsTable->save($location)) {
                    return false;
                }
                $locationsTagsTable->patchEntity($link, ['location_id' => $location->id, 'tag_id' => $region->id]);

                return (bool)$locationsTagsTable->save($link);
            },
        );
        if ($saved) {
            $this->Flash->success("Location \"$location->name\" added.");
        } else {
            $this->flashSaveErrors('The location could not be added.', $location->getErrors() ? $location : $link);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Renames a location in every region that includes it
     *
     * @param string $id Location ID
     * @return \Cake\Http\Response|null
     */
    public function editLocation(string $id): ?Response
    {
        $this->request->allowMethod(['patch', 'post', 'put']);

        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable->patchEntity(
            $locationsTable->get($id),
            ['name' => trim((string)$this->request->getData('name'))],
        );
        if ($locationsTable->save($location)) {
            $this->Flash->success("Location \"$location->name\" updated.");
        } else {
            $this->flashSaveErrors('The location could not be updated.', $location);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Removes a location from a region, deleting the location if no other region includes it
     *
     * @param string $tagId Tag ID of the region
     * @param string $locationId Location ID
     * @return \Cake\Http\Response|null
     */
    public function deleteLocation(string $tagId, string $locationId): ?Response
    {
        $this->request->allowMethod(['delete', 'post']);

        $this->removeFromRegion((int)$locationId, (int)$tagId);
        $this->Flash->success('Location deleted.');

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Returns the region tag with the given ID, along with its locations
     *
     * @param string $tagId Tag ID
     * @return \App\Model\Entity\Tag
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    private function getRegion(string $tagId): Tag
    {
        return $this->fetchTable('Tags')
            ->find()
            ->where(['Tags.id' => $tagId, 'Tags.is_region' => true])
            ->contain(['Locations'])
            ->firstOrFail();
    }

    /**
     * Unlinks a location from a region and deletes the location if that leaves it without any
     *
     * @param int $locationId Location ID
     * @param int $tagId Tag ID of the region
     * @return void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    private function removeFromRegion(int $locationId, int $tagId): void
    {
        $locationsTagsTable = $this->fetchTable('LocationsTags');
        $link = $locationsTagsTable
            ->find()
            ->where(['location_id' => $locationId, 'tag_id' => $tagId])
            ->firstOrFail();
        $locationsTagsTable->deleteOrFail($link);

        if (!$locationsTagsTable->exists(['location_id' => $locationId])) {
            $locationsTable = $this->fetchTable('Locations');
            $locationsTable->deleteOrFail($locationsTable->get($locationId));
        }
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
