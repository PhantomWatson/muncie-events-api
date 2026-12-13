<?php
namespace App\Model\Table;

use App\Model\Entity\Event;
use App\Model\Entity\Location;
use App\Util\GoogleMaps;
use ArrayObject;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use Cake\Validation\Validator;
use Exception;

/**
 * Locations Model
 *
 * @property \App\Model\Table\NeighborhoodsTable&\Cake\ORM\Association\BelongsTo $Neighborhoods
 */
class LocationsTable extends Table
{
    /**
     * The location_id submitted by the event form to create a new location with the submitted name and address
     */
    public const NEW_ADDRESS = 'new';

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('locations');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Neighborhoods', [
            'foreignKey' => 'neighborhood_id',
        ]);
        $this->hasMany('Events', [
            'foreignKey' => 'location_id',
        ]);
    }

    /**
     * Default validation rules
     *
     * @param \Cake\Validation\Validator $validator Validator instance
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('name')
            ->maxLength('name', 100, 'Location names cannot be longer than 100 characters.')
            ->requirePresence('name', 'create')
            ->notEmptyString('name', 'Location name cannot be blank.');

        $validator
            ->scalar('address', 'Addresses must be text.')
            ->maxLength('address', 100, 'Addresses cannot be longer than 100 characters.')
            ->allowEmptyString('address');

        $validator
            ->boolean('autosuggest', 'Autosuggest must be either yes or no.');

        $validator
            ->integer('neighborhood_id', 'Invalid neighborhood.')
            ->allowEmptyString('neighborhood_id');

        $validator
            ->scalar('slug')
            ->maxLength('slug', 255, 'Location slugs cannot be longer than 255 characters.');

        return $validator;
    }

    /**
     * Application integrity rules
     *
     * @param \Cake\ORM\RulesChecker $rules Rules checker
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['name', 'address']), [
            'errorField' => 'name',
            'message' => 'There is already another location with that name and address.',
        ]);

        $rules->add($rules->existsIn(['neighborhood_id'], 'Neighborhoods'), [
            'errorField' => 'neighborhood_id',
            'message' => 'That neighborhood does not exist.',
        ]);

        return $rules;
    }

    /**
     * Rechecks whether Google Maps recognizes a location's address after the location is created or its address changes
     *
     * @param \Cake\Event\EventInterface $event Event
     * @param \Cake\Datasource\EntityInterface|Location $entity Saved location
     * @param \ArrayObject $options Save options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $addressChanged = $entity->isNew()
            || ($entity->isDirty('address') && $entity->getOriginal('address') !== $entity->address);
        if ($addressChanged) {
            $this->updateIsMappable($entity);
        }
    }

    /**
     * Sets and saves whether Google Maps recognizes a location's address
     *
     * The value is left as NULL if the location has no address, if no API key is configured, or if the check fails.
     * A failed check never saves FALSE, and never blocks the location from being saved.
     *
     * @param \App\Model\Entity\Location $location Location that was just saved
     * @return void
     */
    private function updateIsMappable(Location $location): void
    {
        $isMappable = null;
        $address = trim((string)$location->address);
        if ($address !== '' && !$location->isVirtual() && Configure::read('googleMapsApiKey')) {
            try {
                $isMappable = GoogleMaps::isAddressMappable($address);
            } catch (Exception $e) {
                Log::warning("Could not check whether Google Maps recognizes location $location->id's address. "
                    . $e->getMessage());
            }
        }

        // Bypasses save() so that this doesn't change the location's "modified" date or trigger another check
        $this->updateAll(['is_mappable' => $isMappable], ['id' => $location->id]);
        $location->set('is_mappable', $isMappable);
        $location->setDirty('is_mappable', false);
    }

    /**
     * Moves the events of other locations to the retained location, then deletes those other locations
     *
     * @param \App\Model\Entity\Location $retained Location to keep
     * @param \App\Model\Entity\Location[] $merged Locations to delete, not including the retained location
     * @return int Number of events moved
     * @throws \Exception
     */
    public function mergeInto(Location $retained, array $merged): int
    {
        // A single query, since the events table uses MyISAM and can't be rolled back by a transaction
        $count = $this->Events->getTarget()->updateAll(
            [
                'location_id' => $retained->id,
                'modified' => DateTime::now(),
            ],
            ['location_id IN' => array_column($merged, 'id')]
        );
        $this->deleteManyOrFail($merged);

        return $count;
    }

    /**
     * Returns the distinct names and slugs of locations with published events, ignoring "The" when sorting by name
     *
     * @param string $direction Either 'upcoming' or 'past'
     * @return list<array{name: string, slug: string}>
     */
    public function getNamesAndSlugsWithEvents(string $direction): array
    {
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $locationIds = $eventsTable
            ->find('published')
            ->find($direction)
            ->select(['Events.location_id']);
        $locations = $this
            ->find()
            ->select(['Locations.name', 'Locations.slug'])
            ->distinct(['Locations.name', 'Locations.slug'])
            ->where(['Locations.id IN' => $locationIds])
            ->enableHydration(false)
            ->toArray();

        usort($locations, function ($a, $b) {
            return strcasecmp(
                preg_replace('/^the /i', '', $a['name']),
                preg_replace('/^the /i', '', $b['name'])
            );
        });

        return $locations;
    }

    /**
     * Returns every location with exactly the provided name (ignoring case)
     *
     * @param string $name Location name
     * @return \App\Model\Entity\Location[]
     */
    public function findAllByName(string $name): array
    {
        /** @var \App\Model\Entity\Location[] $locations */
        $locations = $this
            ->find()
            ->where(['Locations.name' => $name])
            ->orderBy(['Locations.address' => 'ASC', 'Locations.id' => 'ASC'])
            ->all()
            ->toList();

        return $locations;
    }

    /**
     * Returns the location that a submitted event form refers to, creating it if its name is new
     *
     * All virtual events share the "Virtual Event" location that has no address, since each event stores its own URL
     *
     * If the only location with the submitted name is missing a neighborhood, the submitted one is set on the returned
     * entity, but not saved. The caller should save it after saving the event.
     *
     * @param array $data Event form data
     * @return array{0: \App\Model\Entity\Location, 1: bool}|null The location and whether it was just created, or null
     *     if no location name was provided
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function resolveForEventForm(array $data): ?array
    {
        $isNewAddress = ($data['location_id'] ?? null) === self::NEW_ADDRESS;
        $getString = fn (string $key): string => is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        $name = $getString('location');
        $address = $getString('address');
        if ($name === '') {
            return null;
        }

        $isVirtual = strcasecmp($name, Event::VIRTUAL_LOCATION) === 0;
        if (!$isVirtual) {
            $matches = $this->findAllByName($name);
            if ($matches && $isNewAddress) {
                $this->assertAddressIsUnique($matches, $address);
            } elseif ($matches) {
                $match = $this->chooseMatch($matches, (int)$getString('location_id'), $address);
                if (count($matches) === 1) {
                    $this->fillBlankNeighborhood($match, $getString('neighborhood_id'));
                }

                return [$match, false];
            }
        }

        if ($isVirtual) {
            /** @var \App\Model\Entity\Location|null $shared */
            $shared = $this
                ->find()
                ->where([
                    'name' => Event::VIRTUAL_LOCATION,
                    'OR' => [['address IS' => null], ['address' => '']],
                ])
                ->orderByAsc('id')
                ->first();
            if ($shared) {
                return [$shared, false];
            }
        }

        $location = $this->newEntity([
            'address' => $isVirtual || $address === '' ? null : $address,
            'autosuggest' => true,
            'name' => $isVirtual ? Event::VIRTUAL_LOCATION : $name,
            'neighborhood_id' => $isVirtual || $getString('neighborhood_id') === ''
                ? null
                : $getString('neighborhood_id'),
        ]);
        if (!$this->save($location)) {
            throw new BadRequestException(
                'The new location could not be created. ' . implode(' ', Hash::flatten($location->getErrors()))
            );
        }

        return [$location, true];
    }

    /**
     * Throws an exception if an address (even a blank one) is already used by one of the provided locations
     *
     * @param \App\Model\Entity\Location[] $matches Locations with the submitted name
     * @param string $address Submitted address
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function assertAddressIsUnique(array $matches, string $address): void
    {
        foreach ($matches as $match) {
            if (mb_strtolower(trim((string)$match->address)) === mb_strtolower($address)) {
                throw new BadRequestException(sprintf(
                    'There is already a location named "%s" with %s. Please select it from the address menu.',
                    $match->name,
                    $address === '' ? 'no address' : "the address \"$address\""
                ));
            }
        }
    }

    /**
     * Picks which of several same-named locations an event form submission refers to
     *
     * @param \App\Model\Entity\Location[] $matches Locations with the submitted name
     * @param int $locationId Selected location ID, or zero if none was submitted
     * @param string $address Submitted address
     * @return \App\Model\Entity\Location
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function chooseMatch(array $matches, int $locationId, string $address): Location
    {
        foreach ($matches as $match) {
            if ($match->id === $locationId) {
                return $match;
            }
        }
        if (count($matches) === 1) {
            return $matches[0];
        }
        foreach ($matches as $match) {
            if (mb_strtolower((string)$match->address) === mb_strtolower($address)) {
                return $match;
            }
        }

        throw new BadRequestException(sprintf(
            'There\'s more than one location named "%s". Please select which address you mean.',
            $matches[0]->name
        ));
    }

    /**
     * Sets a location's neighborhood, but only if it doesn't already have one
     *
     * A location's address is never changed here, since a blank address is a valid address. Entering an address creates
     * a new location instead.
     *
     * @param \App\Model\Entity\Location $location Existing location
     * @param string $neighborhoodId Submitted neighborhood ID
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function fillBlankNeighborhood(Location $location, string $neighborhoodId): void
    {
        $changes = [];
        if (!$location->neighborhood_id && $neighborhoodId !== '') {
            $changes['neighborhood_id'] = $neighborhoodId;
        }
        if (!$changes) {
            return;
        }

        // Check now so that the event isn't saved if the location can't be updated
        $this->patchEntity($location, $changes);
        if ($location->getErrors() || !$this->checkRules($location, RulesChecker::UPDATE)) {
            throw new BadRequestException(
                'The location could not be updated. ' . implode(' ', Hash::flatten($location->getErrors()))
            );
        }
    }

    /**
     * Deletes a location that was created for an event that then failed to save
     *
     * @param \App\Model\Entity\Location $location Newly created location
     * @return void
     */
    public function deleteIfUnused(Location $location): void
    {
        if (!$this->Events->getTarget()->exists(['location_id' => $location->id])) {
            $this->delete($location);
        }
    }

    public function findWithUpcomingEvents(SelectQuery $query): SelectQuery
    {
        return $query
            ->matching('Events', function (SelectQuery $q) {
                return $q->find('upcoming');
            });
    }

    public function findWithNoUpcomingEvents(SelectQuery $query): SelectQuery
    {
        return $query
            ->notMatching('Events', function (SelectQuery $q) {
                return $q->find('upcoming');
            });
    }

    public function findAutosuggestions(SelectQuery $query): SelectQuery
    {
        return $query
            ->find('notVirtual')
            ->select(['Locations.name'])
            ->distinct(['Locations.name'])
            ->where(['Locations.autosuggest' => true])
            ->orderByAsc('Locations.name');
    }

    public function findNotVirtual(SelectQuery $query): SelectQuery
    {
        return $query->where(['Locations.name !=' => Event::VIRTUAL_LOCATION]);
    }

    /**
     * Returns all non-virtual location names that appear multiple times in the database
     *
     * @return list<string>
     */
    public function getDuplicatedLocationNames(): array
    {
        return $this
            ->find('notVirtual')
            ->select(['Locations.name'])
            ->groupBy(['Locations.name'])
            ->having(['COUNT(*) >' => 1])
            ->orderByAsc('Locations.name')
            ->all()
            ->extract('name')
            ->toList();
    }
}
