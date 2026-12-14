<?php
namespace App\Model\Table;

use App\Model\Entity\Neighborhood;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Neighborhoods Model
 *
 * @property \App\Model\Table\LocationsTable&\Cake\ORM\Association\HasMany $Locations
 * @property \App\Model\Table\NeighborhoodAliasesTable&\Cake\ORM\Association\HasMany $NeighborhoodAliases
 * @property \App\Model\Table\NeighborhoodWebsitesTable&\Cake\ORM\Association\HasMany $NeighborhoodWebsites
 * @property \App\Model\Table\MailingListTable&\Cake\ORM\Association\BelongsToMany $MailingList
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
        $this->belongsToMany('MailingList', [
            'foreignKey' => 'neighborhood_id',
            'joinTable' => 'mailing_list_neighborhoods',
            'targetForeignKey' => 'mailing_list_id',
        ]);
        $this->hasMany('NeighborhoodAliases', [
            'cascadeCallbacks' => true,
            'dependent' => true,
            'foreignKey' => 'neighborhood_id',
        ]);
        $this->hasMany('NeighborhoodWebsites', [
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

    /**
     * Finds the neighborhood with the specified name, falling back to the neighborhood that has an alias with
     * that name if no neighborhood does
     *
     * The name is matched against neighborhoods' names and normalized search names (and, failing that,
     * those of their aliases), so differences in case, spacing, and punctuation are ignored.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @param string $name Neighborhood (or neighborhood alias) name
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findByNameOrAlias(SelectQuery $query, string $name): SelectQuery
    {
        $searchName = Neighborhood::getSearchName($name);

        $directMatch = ['Neighborhoods.search_name' => $searchName];
        if ((clone $query)->where($directMatch)->count() > 0) {
            return $query->where($directMatch);
        }

        $aliasNeighborhoodIds = $this->NeighborhoodAliases
            ->find()
            ->select(['NeighborhoodAliases.neighborhood_id'])
            ->where(['NeighborhoodAliases.search_name' => $searchName]);

        return $query->where(['Neighborhoods.id IN' => $aliasNeighborhoodIds]);
    }

    public function findWithUpcomingEvents(SelectQuery $query): SelectQuery
    {
        return $query
            ->matching('Locations.Events', function ($q) {
                return $q->find('upcoming');
            });
    }
}
