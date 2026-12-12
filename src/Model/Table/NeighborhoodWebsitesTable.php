<?php
namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * NeighborhoodWebsites Model
 *
 * @property \App\Model\Table\NeighborhoodsTable&\Cake\ORM\Association\BelongsTo $Neighborhoods
 */
class NeighborhoodWebsitesTable extends Table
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

        $this->setTable('neighborhood_websites');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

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
            ->maxLength('name', 255, 'Website names cannot be longer than 255 characters.')
            ->allowEmptyString('name');

        $validator
            ->scalar('url')
            ->maxLength('url', 255, 'Website URLs cannot be longer than 255 characters.')
            ->url('url', 'Website URLs must be valid URLs.')
            ->requirePresence('url', 'create')
            ->notEmptyString('url', 'Website URL cannot be blank.');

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

        return $rules;
    }
}
