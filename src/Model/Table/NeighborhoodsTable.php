<?php
namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Neighborhoods Model
 *
 * @property \App\Model\Table\LocationsTable&\Cake\ORM\Association\HasMany $Locations
 */
class NeighborhoodsTable extends Table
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

        $this->setTable('neighborhoods');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->hasMany('Locations', [
            'cascadeCallbacks' => true,
            'dependent' => true,
            'foreignKey' => 'neighborhood_id',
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
            ->maxLength('name', 255, 'Neighborhood names cannot be longer than 255 characters.')
            ->requirePresence('name', 'create')
            ->notEmptyString('name', 'Neighborhood name cannot be blank.');

        $validator
            ->scalar('url')
            ->maxLength('url', 255, 'Neighborhood URLs cannot be longer than 255 characters.')
            ->url('url', 'Neighborhood URLs must be valid URLs.')
            ->allowEmptyString('url');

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
        $rules->add($rules->isUnique(['name']), [
            'errorField' => 'name',
            'message' => 'There is already another neighborhood with that name.',
        ]);

        return $rules;
    }

    public function findWithUpcomingEvents(SelectQuery $query): SelectQuery
    {
        return $query
            ->matching('Locations.Events', function ($q) {
                return $q->find('upcoming');
            });
    }
}
