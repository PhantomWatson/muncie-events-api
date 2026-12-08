<?php
namespace App\Controller\Admin;

use App\Model\Entity\Event;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Utility\Hash;
use Exception;

/**
 * Locations Controller
 *
 * @property \App\Model\Table\EventsTable $Events
 */
class LocationsController extends AdminController
{
    /**
     * Deletes a location and all of its events in response to an AJAX request
     *
     * This is done here instead of with a dependent association so that deleting a neighborhood (which deletes its
     * locations) can't also delete events
     *
     * @param string $locationId Location ID
     * @return \Cake\Http\Response
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function delete(string $locationId): Response
    {
        $this->request->allowMethod('delete');
        $this->requireAjax();

        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable->get($locationId);

        // Events go first so that if anything fails, the location remains and deletion can be retried
        $events = $this->Events
            ->find()
            ->where(['Events.location_id' => $location->id])
            ->all();
        foreach ($events as $event) {
            if (!$this->Events->delete($event)) {
                return $this->jsonResponse(
                    ['error' => 'Not all of this location\'s events could be deleted, so the location was kept.'],
                    500
                );
            }
        }
        if (!$locationsTable->delete($location)) {
            return $this->jsonResponse(['error' => 'The location could not be deleted.'], 500);
        }

        return $this->jsonResponse(['success' => true]);
    }

    /**
     * Updates a location's address, autosuggest value, name, and/or neighborhood in response to an AJAX request
     *
     * @param string $locationId Location ID
     * @return \Cake\Http\Response
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function edit(string $locationId): Response
    {
        $this->request->allowMethod('patch');

        $this->requireAjax();

        $data = array_map(
            fn ($value) => is_string($value) ? trim($value) : $value,
            (array)$this->request->getData()
        );
        foreach (['address', 'neighborhood_id'] as $nullableField) {
            if (($data[$nullableField] ?? null) === '') {
                $data[$nullableField] = null;
            }
        }

        $locationsTable = $this->fetchTable('Locations');
        $location = $locationsTable->get($locationId);
        $locationsTable->patchEntity($location, $data, ['fields' => ['address', 'autosuggest', 'name', 'neighborhood_id']]);

        if (!$locationsTable->save($location)) {
            return $this->jsonResponse(['error' => implode(' ', Hash::flatten($location->getErrors()))], 422);
        }

        return $this->jsonResponse([
            'location' => $location->extract(['address', 'autosuggest', 'name', 'neighborhood_id']),
        ]);
    }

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
        $eventCount = $this->Events
            ->find()
            ->select(['total' => $query->func()->count('*')])
            ->where(['Events.location_id' => $query->identifier('Locations.id')]);
        $query
            ->select([
                'event_count' => $eventCount,
                'latest_event_date' => $latestEventDate,
            ])
            ->enableAutoFields()
            ->contain(['Neighborhoods']);
        $query->getSelectTypeMap()->addDefaults(['event_count' => 'integer', 'latest_event_date' => 'date']);

        $filter = $this->request->getQuery('filter');
        $filter = is_string($filter) ? trim($filter) : '';
        if ($filter !== '') {
            // Escape LIKE wildcards so that "%" and "_" are searched for literally
            $pattern = '%' . addcslashes($filter, '%_\\') . '%';
            $query->where([
                'OR' => [
                    'Locations.address LIKE' => $pattern,
                    'Locations.name LIKE' => $pattern,
                ],
            ]);
        }

        $this->set([
            'filter' => $filter,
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
            'neighborhoods' => $locationsTable->Neighborhoods
                ->find('list')
                ->orderBy(['Neighborhoods.name' => 'ASC'])
                ->toArray(),
            'pageTitle' => 'Manage Locations',
        ]);
    }

    /**
     * Merges the locations selected on the index page into one of them, then redirects back to that page
     *
     * @return \Cake\Http\Response|null
     */
    public function mergeSelected(): ?Response
    {
        $this->request->allowMethod('post');

        // Return to the same filter and sort order, but the first page, since this page might no longer exist
        $query = $this->request->getQueryParams();
        unset($query['page']);
        $redirectTo = ['action' => 'index', '?' => $query];

        $retainedId = (int)$this->request->getData('retain_id');
        $selectedIds = array_unique(array_map('intval', (array)$this->request->getData('location_ids')));
        $mergedIds = array_values(array_diff($selectedIds, [$retainedId]));
        if (!in_array($retainedId, $selectedIds, true) || !$mergedIds) {
            $this->Flash->error('Select at least two locations to merge.');

            return $this->redirect($redirectTo);
        }

        $locationsTable = $this->fetchTable('Locations');
        /** @var \App\Model\Entity\Location|null $retained */
        $retained = $locationsTable->find()->where(['id' => $retainedId])->first();
        $merged = $locationsTable->find()->where(['id IN' => $mergedIds])->all()->toList();
        if (!$retained || count($merged) !== count($mergedIds)) {
            $this->Flash->error('Nothing was merged, because a selected location no longer exists.');

            return $this->redirect($redirectTo);
        }

        $isVirtual = $retained->name === Event::VIRTUAL_LOCATION;
        foreach ($merged as $location) {
            if (($location->name === Event::VIRTUAL_LOCATION) !== $isVirtual) {
                $this->Flash->error('"' . Event::VIRTUAL_LOCATION . '" locations can only be merged with each other.');

                return $this->redirect($redirectTo);
            }
        }

        // Events store a copy of the location name and slug in narrower columns than the locations table's
        $maxLength = $this->Events->getSchema()->getColumn('location')['length'];
        $longest = max(mb_strlen($retained->name), mb_strlen(Event::getLocationSlug($retained->name)));
        if ($longest > $maxLength) {
            $this->Flash->error(
                "Nothing was merged. Shorten the retained location's name to $maxLength characters or fewer."
            );

            return $this->redirect($redirectTo);
        }

        try {
            $count = $locationsTable->mergeInto($retained, $merged);
        } catch (Exception $e) {
            Log::error('Location merge failed. ' . $e->getMessage());
            $this->Flash->error(
                'The merge could not be completed. Some events may have already been moved. Please try again.'
            );

            return $this->redirect($redirectTo);
        }

        $this->Flash->success(sprintf(
            'Merged %d location%s into "%s" and moved %d event%s.',
            count($merged),
            count($merged) === 1 ? '' : 's',
            $retained->name,
            $count,
            $count === 1 ? '' : 's'
        ));

        return $this->redirect($redirectTo);
    }

    /**
     * Returns a JSON response
     *
     * @param array $body Data to encode
     * @param int $status HTTP status code
     * @return \Cake\Http\Response
     */
    private function jsonResponse(array $body, int $status = 200): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode($body));
    }

    /**
     * Protects against CSRF: other sites can't send the AJAX header without a CORS preflight, which these URLs
     * don't allow
     *
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function requireAjax(): void
    {
        if (!$this->request->is('ajax')) {
            throw new BadRequestException('Locations can only be changed via AJAX');
        }
    }
}
