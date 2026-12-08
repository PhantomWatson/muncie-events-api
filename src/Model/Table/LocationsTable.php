<?php
namespace App\Model\Table;

use App\Model\Entity\Event;
use App\Model\Entity\Location;
use Cake\I18n\DateTime;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Locations Model
 *
 * @property \App\Model\Table\NeighborhoodsTable&\Cake\ORM\Association\BelongsTo $Neighborhoods
 */
class LocationsTable extends Table
{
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
}
