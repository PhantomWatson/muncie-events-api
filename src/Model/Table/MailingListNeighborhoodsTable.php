<?php
namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MailingListNeighborhoods Model
 *
 * @property \App\Model\Table\MailingListTable&\Cake\ORM\Association\BelongsTo $MailingList
 * @property \App\Model\Table\NeighborhoodsTable&\Cake\ORM\Association\BelongsTo $Neighborhoods
 */
class MailingListNeighborhoodsTable extends Table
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

        $this->setTable('mailing_list_neighborhoods');
        $this->setPrimaryKey('id');

        $this->belongsTo('MailingList', [
            'foreignKey' => 'mailing_list_id',
        ]);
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
            ->integer('mailing_list_id')
            ->requirePresence('mailing_list_id', 'create')
            ->notEmptyString('mailing_list_id');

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
        $rules->add($rules->existsIn(['mailing_list_id'], 'MailingList'), ['errorField' => 'mailing_list_id']);
        $rules->add($rules->existsIn(['neighborhood_id'], 'Neighborhoods'), ['errorField' => 'neighborhood_id']);

        return $rules;
    }
}
