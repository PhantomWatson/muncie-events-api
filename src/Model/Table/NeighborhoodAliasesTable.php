<?php
namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * NeighborhoodAliases Model
 *
 * @property \App\Model\Table\NeighborhoodsTable&\Cake\ORM\Association\BelongsTo $Neighborhoods
 */
class NeighborhoodAliasesTable extends Table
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

        $this->setTable('neighborhood_aliases');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->belongsTo('Neighborhoods', [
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
            ->maxLength('name', 255, 'Neighborhood alias names cannot be longer than 255 characters.')
            ->requirePresence('name', 'create')
            ->notEmptyString('name', 'Neighborhood alias name cannot be blank.');

        $validator
            ->integer('neighborhood_id')
            ->requirePresence('neighborhood_id', 'create')
            ->notEmptyString('neighborhood_id');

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
        $rules->add($rules->existsIn(['neighborhood_id'], 'Neighborhoods'));

        // An alias has to point to exactly one neighborhood
        $rules->add($rules->isUnique(['search_name']), [
            'errorField' => 'name',
            'message' => 'There is already another neighborhood alias with that name.',
        ]);

        // A neighborhood's own name always wins over an alias, so an alias that matches one could never be used
        $rules->add(
            function ($alias): bool {
                return !$this->Neighborhoods->exists(['search_name' => $alias->search_name]);
            },
            'isNotNeighborhoodName',
            [
                'errorField' => 'name',
                'message' => 'There is already a neighborhood with that name.',
            ]
        );

        return $rules;
    }
}
