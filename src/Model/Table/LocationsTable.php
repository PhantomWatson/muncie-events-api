<?php
namespace App\Model\Table;

use App\Model\Entity\Event;
use App\Model\Entity\Location;
use Cake\Http\Exception\BadRequestException;
use Cake\I18n\DateTime;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use Cake\Validation\Validator;

/**
 * Locations Model
 *
 * @property \App\Model\Table\NeighborhoodsTable&\Cake\ORM\Association\BelongsTo $Neighborhoods
 */
class LocationsTable extends Table
{
    /**
     * The longest name or address that an event can store a copy of
     */
    public const MAX_EVENT_COPY_LENGTH = 100;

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
            ->maxLength('name', 255, 'Location names cannot be longer than 255 characters.')
            ->requirePresence('name', 'create')
            ->notEmptyString('name', 'Location name cannot be blank.');

        $validator
            ->scalar('address', 'Addresses must be text.')
            ->maxLength('address', 255, 'Addresses cannot be longer than 255 characters.')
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
                'location' => $retained->name,
                'location_id' => $retained->id,
                'location_slug' => Event::getLocationSlug($retained->name),
                'modified' => DateTime::now(),
            ],
            ['location_id IN' => array_column($merged, 'id')]
        );
        $this->deleteManyOrFail($merged);

        return $count;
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
     * If the only location with the submitted name is missing an address or neighborhood, the submitted values are set
     * on the returned entity, but not saved. The caller should save it after saving the event.
     *
     * @param array $data Event form data
     * @return array{0: \App\Model\Entity\Location, 1: bool}|null The location and whether it was just created, or null
     *     if no location name was provided
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function resolveForEventForm(array $data): ?array
    {
        $getString = fn (string $key): string => is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        $name = $getString('location');
        $address = $getString('address');
        if ($name === '') {
            return null;
        }

        $isVirtual = strcasecmp($name, Event::VIRTUAL_LOCATION) === 0;
        if (!$isVirtual) {
            $matches = $this->findAllByName($name);
            if ($matches) {
                $match = $this->chooseMatch($matches, (int)$getString('location_id'), $address);
                if (count($matches) === 1) {
                    $this->fillBlankFields($match, $address, $getString('neighborhood_id'));
                }

                return [$match, false];
            }
        }

        // For virtual events, the address is the URL, which is only stored with the event
        $this->checkEventCopyLength($name, $address);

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
     * Sets a location's address and neighborhood, but only where it doesn't already have them
     *
     * @param \App\Model\Entity\Location $location Existing location
     * @param string $address Submitted address
     * @param string $neighborhoodId Submitted neighborhood ID
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function fillBlankFields(Location $location, string $address, string $neighborhoodId): void
    {
        $changes = [];
        if (trim((string)$location->address) === '' && $address !== '') {
            $this->checkEventCopyLength($address);
            $changes['address'] = $address;
        }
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
     * @param string ...$values Location names and/or addresses that will be copied into an event
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    private function checkEventCopyLength(string ...$values): void
    {
        foreach ($values as $value) {
            if (mb_strlen($value) > self::MAX_EVENT_COPY_LENGTH) {
                throw new BadRequestException(sprintf(
                    'Location names and addresses cannot be longer than %d characters.',
                    self::MAX_EVENT_COPY_LENGTH
                ));
            }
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
}
