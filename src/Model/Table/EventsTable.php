<?php
namespace App\Model\Table;

use App\Model\Entity\Event;
use App\Model\Entity\Tag;
use ArrayObject;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Cake\I18n\DateTime;
use Cake\ORM\Behavior\TimestampBehavior;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use Cake\Validation\Validator;

/**
 * Events Model
 *
 * @property \App\Model\Table\LocationsTable&\Cake\ORM\Association\BelongsTo $AssociatedLocations
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\CategoriesTable&\Cake\ORM\Association\BelongsTo $Categories
 * @property \App\Model\Table\EventSeriesTable&\Cake\ORM\Association\BelongsTo $EventSeries
 * @property \App\Model\Table\ImagesTable&\Cake\ORM\Association\BelongsToMany $Images
 * @property \App\Model\Table\TagsTable&\Cake\ORM\Association\BelongsToMany $Tags
 *
 * @method \App\Model\Entity\Event get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Event newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\Event[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Event|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Event patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\Event[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Event findOrCreate(SelectQuery|callable|array $search, ?callable $callback = null, array $options = [])
 *
 * @mixin TimestampBehavior
 * @mixin \Search\Model\Behavior\SearchBehavior
 * @method \App\Model\Entity\Event newEmptyEntity()
 * @method \App\Model\Entity\Event saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Event[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Event>|false saveMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Event[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Event> saveManyOrFail(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Event[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Event>|false deleteMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Event[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Event> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}>
 */
class EventsTable extends Table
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

        $this->setTable('events');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->addBehavior('Search.Search');
        $this->getBehavior('Search')->searchManager()
            ->add('q', 'Search.Callback', [
                'callback' => function (SelectQuery $query, array $args): bool {
                    return $this->filterBySearchTerm($query, $args['q']);
                },
            ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
        ]);
        $this->belongsTo('Categories', [
            'foreignKey' => 'category_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('EventSeries', [
            'foreignKey' => 'series_id',
        ]);
        $this->belongsToMany('Images', [
            'foreignKey' => 'event_id',
            'targetForeignKey' => 'image_id',
            'joinTable' => 'events_images',
            'saveStrategy' => 'replace',
        ]);
        $this->belongsToMany('Tags', [
            'foreignKey' => 'event_id',
            'targetForeignKey' => 'tag_id',
            'joinTable' => 'events_tags',
        ]);
        $this->belongsTo('AssociatedLocations', [
            'className' => 'Locations',
            'foreignKey' => 'location_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param Validator $validator Validator instance.
     * @return Validator
     */
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->integer('id');

        $validator
            ->integer('category_id')
            ->requirePresence('category_id', 'create', 'Event category must be selected');

        $validator
            ->scalar('title')
            ->requirePresence('title', 'create')
            ->allowEmptyString('title', 'Event title cannot be empty', false);

        $validator
            ->scalar('description')
            ->requirePresence('description', 'create')
            ->allowEmptyString('description', 'Event description cannot be empty', false);

        // 'location' and 'address' are submitted values that are used to determine the event's associated location
        $validator
            ->scalar('location')
            ->maxLength('location', 100, 'Location names cannot be longer than 100 characters.')
            ->requirePresence('location', 'create')
            ->allowEmptyString('location', 'Event location cannot be empty', false)
            ->notBlank('location', 'Event location cannot be empty');

        $validator
            ->scalar('location_details')
            ->allowEmptyString('location_details');

        // For virtual events, 'address' is a URL, which is saved to events.virtual_url and can be longer
        $validator
            ->scalar('address')
            ->maxLength('address', 255, 'URLs cannot be longer than 255 characters.')
            ->add('address', 'maxPhysicalAddressLength', [
                'message' => 'Addresses cannot be longer than 100 characters.',
                'rule' => function (mixed $value, array $context): bool {
                    // Edits that don't include a location name leave the event at its current location
                    $location = $context['data']['location'] ?? ($context['entity'] ?? null)?->location_name;
                    $isVirtual = is_string($location) && strcasecmp(trim($location), Event::VIRTUAL_LOCATION) === 0;

                    return $isVirtual || !is_string($value) || mb_strlen($value) <= 100;
                },
            ])
            ->allowEmptyString('address');

        $validator
            ->date('date')
            ->requirePresence('date', 'create')
            ->allowEmptyDate('date', 'Event date must be specified', false);

        $validator
            ->time('time_start')
            ->requirePresence('time_start', 'create')
            ->allowEmptyTime('time_start', 'Event start time must be specified', false);

        $validator
            ->time('time_end')
            ->allowEmptyTime('time_end');

        $validator
            ->scalar('age_restriction')
            ->allowEmptyString('age_restriction');

        $validator
            ->scalar('cost')
            ->allowEmptyString('cost');

        $validator
            ->scalar('source')
            ->allowEmptyString('source');

        $validator
            ->boolean('published')
            ->requirePresence('published', 'create', 'Event published/unpublished status missing');

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param RulesChecker $rules The rules object to be modified.
     * @return RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->existsIn(['user_id'], 'Users'));
        $rules->add($rules->existsIn(['approved_by'], 'Users'));
        $rules->add($rules->existsIn(['category_id'], 'Categories'));
        $rules->add($rules->existsIn(['series_id'], 'EventSeries'));
        $rules->add($rules->existsIn(['location_id'], 'AssociatedLocations'));

        return $rules;
    }

    /**
     * Turns on autosuggest for the saved event's location, if it has one
     *
     * @param \Cake\Event\EventInterface $cakeEvent CakePHP event
     * @param \App\Model\Entity\Event $event Saved event
     * @param \ArrayObject $options Save options
     * @return void
     */
    public function afterSave(EventInterface $cakeEvent, Event $event, ArrayObject $options): void
    {
        if (!$event->location_id) {
            return;
        }

        // Updated directly so that the location's other data can't cause this to fail validation
        $this->AssociatedLocations->getTarget()->updateAll(
            ['autosuggest' => true, 'modified' => DateTime::now()],
            ['autosuggest' => false, 'id' => $event->location_id]
        );
    }

    /**
     * Applies default parameters to the events query for an API call
     *
     * @param SelectQuery $query Query
     * @return SelectQuery
     */
    public function findForApi(SelectQuery $query)
    {
        $query
            ->find('published')
            ->find('withAllAssociated');

        return $query;
    }

    /**
     * Modifies a query to only return published events
     *
     * @param SelectQuery $query Query
     * @return SelectQuery
     */
    public function findPublished(SelectQuery $query)
    {
        $query->where(['Events.published' => true]);

        return $query;
    }

    /**
     * Limits the query to events on or after the specified date
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'date' expected
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findStartingOn(SelectQuery $query, array $options)
    {
        if (!array_key_exists('date', $options)) {
            throw new InternalErrorException("\$options['date'] unspecified");
        }

        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $options['date'])) {
            throw new BadRequestException('Dates must be in the format YYYY-MM-DD');
        }

        return $query
            ->where([
                function (QueryExpression $exp) use ($options) {
                    return $exp->gte('date', $options['date']);
                },
            ]);
    }

    /**
     * Limits the query to events before or on the specified date
     *
     * Allows 'date' to be null, which leaves the query unaffected
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'date' expected
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findEndingOn(SelectQuery $query, array $options)
    {
        if (!array_key_exists('date', $options)) {
            throw new InternalErrorException("\$options['date'] unspecified");
        }

        if (!$options['date']) {
            return $query;
        }

        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $options['date'])) {
            throw new BadRequestException('Dates must be in the format YYYY-MM-DD');
        }

        return $query
            ->where([
                function (QueryExpression $exp) use ($options) {
                    return $exp->lte('date', $options['date']);
                },
            ]);
    }

    /**
     * Limits the query to events with the supplied tags
     *
     * Allows 'tags' to be null, which leaves the query unaffected
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'tags' expected
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findTagged(SelectQuery $query, array $options)
    {
        if (!array_key_exists('tags', $options)) {
            throw new InternalErrorException("\$options['tags'] unspecified");
        }

        $tags = $options['tags'];
        if (empty($tags)) {
            return $query;
        }

        if (!is_array($tags)) {
            throw new BadRequestException('Tags must be provided as an array');
        }

        $tags = array_map('mb_strtolower', $tags);
        $conditions = [];
        foreach ($tags as $tag) {
            $conditions[] = ['Tags.name' => $tag];
        }

        return $query
            ->leftJoinWith('Tags')
            ->where(['OR' => $conditions]);
    }

    /**
     * Limits the query to events with the tags, specified by ID
     *
     * Allows 'tags' to be null, which leaves the query unaffected
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'tags' expected
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findWithTagId(SelectQuery $query, array $options)
    {
        if (!array_key_exists('tagId', $options)) {
            throw new InternalErrorException("\$options['tagId'] unspecified");
        }

        $tagId = (int)$options['tagId'];
        if (empty($tagId)) {
            return $query;
        }

        return $query
            ->leftJoinWith('Tags')
            ->where(['Tags.id' => $tagId]);
    }

    /**
     * Limits the query to events in the specified category
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'categoryId' expected
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findInCategory(SelectQuery $query, array $options)
    {
        if (!array_key_exists('categoryId', $options)) {
            throw new InternalErrorException("\$options['categoryId'] unspecified");
        }

        $categoryId = $options['categoryId'];
        if (empty($categoryId)) {
            return $query;
        }

        return $query->where(['category_id' => $categoryId]);
    }

    /**
     * Limits the query to events on or after today's date
     *
     * @param SelectQuery $query Query
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findUpcoming(SelectQuery $query)
    {
        return $query
            ->where([
                function (QueryExpression $exp) {
                    $timezone = Configure::read('localTimezone');

                    return $exp->gte('Events.date', new DateTime('now', $timezone)->format('Y-m-d'));
                },
            ]);
    }

    /**
     * Limits the query to events before today's date
     *
     * @param SelectQuery $query Query
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findPast(SelectQuery $query)
    {
        return $query
            ->where([
                function (QueryExpression $exp) {
                    $timezone = Configure::read('localTimezone');

                    return $exp->lt('date', (new DateTime('now', $timezone))->format('Y-m-d'));
                },
            ]);
    }

    /**
     * Orders the query by date and time
     *
     * Orders with increasing dates and times by default, but ['direction' => 'DESC'] will sort by decreasing dates and
     * increasing times (such as when viewing past events from the most recent to the most... uh... past. Most past.
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, notably 'direction'
     * @return SelectQuery
     */
    public function findOrdered(SelectQuery $query, array $options)
    {
        $direction = $options['direction'] ?? 'ASC';
        if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
            throw new InternalErrorException('Unrecognized ordering direction: ' . $direction);
        }

        return $query->orderBy([
            'date' => $direction,
            'time_start' => 'ASC',
        ]);
    }

    /**
     * Returns the count of upcoming events in the specified category
     *
     * @param int $categoryId Category ID
     * @return int
     */
    public function getCategoryUpcomingEventCount($categoryId)
    {
        return $this
            ->find('upcoming')
            ->find('published')
            ->find('inCategory', categoryId: $categoryId)
            ->count();
    }

    /**
     * Returns an alphabetized array of tags associated with upcoming published events,
     * plus the count of how many events each is associated with
     *
     * @param string $direction Direction to search, either 'upcoming' or 'past'
     * @param int|null $categoryId ID of a category record
     * @return Tag[]
     * @throws InternalErrorException
     */
    public function getEventTags(string $direction = 'upcoming', ?int $categoryId = null): array
    {
        if (!in_array($direction, ['upcoming', 'past'])) {
            throw new InternalErrorException('Invalid direction: ' . $direction);
        }

        $cacheKey = sprintf('event_tags_%s_%s', $direction, $categoryId ?? 'all');

        return Cache::remember($cacheKey, function () use ($direction, $categoryId) {
            return $this->Tags->getTarget()->find()
                ->select(['Tags.id', 'Tags.name', 'count' => 'COUNT(DISTINCT Events.id)'])
                ->innerJoinWith('Events', function (SelectQuery $q) use ($direction, $categoryId) {
                    $q->find($direction)->where(['Events.published' => true]);
                    if ($categoryId) {
                        $q->where(['Events.category_id' => $categoryId]);
                    }

                    return $q;
                })
                ->groupBy(['Tags.id', 'Tags.name'])
                ->orderBy(['Tags.name' => 'ASC'])
                ->all()
                ->indexBy('name')
                ->toArray();
        }, 'daily');
    }

    /**
     * Limits a query to events in a specified month
     *
     * @param SelectQuery $query Query object
     * @param array $options Options array
     * @return SelectQuery
     * @throws InternalErrorException
     */
    public function findInMonth(SelectQuery $query, $options)
    {
        if (!isset($options['month'])) {
            throw new InternalErrorException('Month parameter missing');
        }
        if (!isset($options['year'])) {
            throw new InternalErrorException('Year parameter missing');
        }
        $month = $options['month'];
        $year = $options['year'];

        $month = str_pad($month, 2, '0', STR_PAD_LEFT);
        $query
            ->where(function (QueryExpression $exp) use ($year, $month) {
                return $exp->like('date', "$year-$month-%");
            })
            ->limit(31);

        return $query;
    }

    /**
     * Returns a query modified to contain() all models that the Event model is associated with
     *
     * @param SelectQuery $query Query object
     * @return SelectQuery
     */
    public function findWithAllAssociated(SelectQuery $query)
    {
        return $query
            ->contain([
                'AssociatedLocations',
                'Users',
                'Categories',
                'EventSeries',
                'Images',
                'Tags',
            ]);
    }

    /**
     * Returns a query to collect the information needed for the event moderation page
     *
     * @param SelectQuery $query Query object
     * @return SelectQuery
     */
    public function findForModeration(SelectQuery $query)
    {
        return $query
            ->find('withAllAssociated')
            ->contain([
                'EventSeries' => function (SelectQuery $q) {
                    return $q
                        ->select(['id', 'title'])
                        ->contain([
                            'Events' => function (SelectQuery $q) {
                                return $q->select(['id', 'series_id']);
                            },
                        ]);
                },
            ])
            ->orderByAsc('Events.created')
            ->where([
                'OR' => [
                    function (QueryExpression $exp) {
                        return $exp->isNull('Events.approved_by');
                    },
                    ['Events.published' => '0'],
                ],
            ]);
    }

    /**
     * Returns an array of dates (YYYY-MM-DD) with published events, cached daily
     *
     * @param string|int|null $month Month (integer values from 1-12 or string values from '01' to '12')
     * @param int|null $year Four-digit year
     * @return array
     * @throws InternalErrorException
     */
    public function getPopulatedDates($month = null, $year = null)
    {
        if ($year xor $month) {
            throw new InternalErrorException('Both month and year need to be specified to find events in month');
        }
        if ($month) {
            $month = str_pad($month, 2, '0', STR_PAD_LEFT);
        }
        $cacheKey = sprintf(
            'populated-dates%s%s',
            $year ? "-$year" : '',
            $month ? "-$month" : ''
        );

        return Cache::remember($cacheKey, function () use ($month, $year) {
            $query = $this->find()
                ->select(['date'])
                ->distinct('date')
                ->where([
                    'Events.published' => true,
                    function (QueryExpression $exp) {
                        return $exp->isNotNull('date');
                    },
                ])
                ->orderByAsc('date')
                ->enableHydration(false);

            // Apply optional month/year limits
            if ($month && $year) {
                $query->find('inMonth', compact('month', 'year'));
            }

            $dates = [];
            foreach ($query->all() as $result) {
                /** @var \Cake\I18n\Date $date */
                $date = $result['date'];
                $dates[] = $date->format('Y-m-d');
            }

            return $dates;
        }, 'daily');
    }

    /**
     * Returns the number of currently unapproved events
     *
     * @return int
     */
    public function getUnapprovedCount()
    {
        return $this
            ->find()
            ->where(function (QueryExpression $exp) {
                return $exp->isNull('approved_by');
            })
            ->count();
    }

    /**
     * Finds events at a location, specified by name or slug
     *
     * If 'location_slug' is provided, note that this might capture events at locations with different names that share
     * that same slug, due to capitalization and punctuation variations and there being no mechanism for enforcing slug
     * uniqueness. For example, /locations/i-m-foo would look for events at locations called "I'm Foo", "I-M Foo",
     * and "i m foo".
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'location' expected
     * @return SelectQuery
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public function findAtLocation(SelectQuery $query, array $options)
    {
        if (!array_key_exists('location', $options) && !array_key_exists('location_slug', $options)) {
            throw new InternalErrorException('Either \'location\' or \'location_slug\' must be specified');
        }

        if (array_key_exists('location', $options)) {
            $query->where([
                'Events.location_id IN' => $this->getLocationIdsQuery(['name' => $options['location']]),
            ]);
        }
        if (array_key_exists('location_slug', $options)) {
            $query->where([
                'Events.location_id IN' => $this->getLocationIdsQuery(['slug' => $options['location_slug']]),
            ]);
        }

        return $query;
    }

    /**
     * Finds events at locations whose names contain the provided string
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'name' expected
     * @return SelectQuery
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public function findByLocationNameSearch(SelectQuery $query, array $options)
    {
        if (!array_key_exists('name', $options)) {
            throw new InternalErrorException('\'name\' must be specified');
        }

        return $query->where([
            'Events.location_id IN' => $this->getLocationIdsQuery(['name LIKE' => '%' . $options['name'] . '%']),
        ]);
    }

    /**
     * Finds events at locations in any of the provided neighborhoods
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'neighborhoodIds' (an array of neighborhood IDs) expected
     * @return SelectQuery
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public function findByNeighborhoodIds(SelectQuery $query, array $options)
    {
        if (!isset($options['neighborhoodIds']) || !is_array($options['neighborhoodIds'])) {
            throw new InternalErrorException('\'neighborhoodIds\' must be specified as an array');
        }

        return $query->where([
            'Events.location_id IN' => $this->getLocationIdsQuery([
                'AssociatedLocations.neighborhood_id IN' => $options['neighborhoodIds'],
            ]),
        ]);
    }

    /**
     * Returns a subquery for the IDs of the locations that meet the provided conditions
     *
     * @param array $conditions Conditions on the locations table
     * @return SelectQuery
     */
    private function getLocationIdsQuery(array $conditions): SelectQuery
    {
        return $this->AssociatedLocations
            ->find()
            ->select(['AssociatedLocations.id'])
            ->where($conditions);
    }

    /**
     * Takes a location name slug and returns the full name of a location
     *
     * Note that there may be different location names that share the same slug, due to variations in capitalization
     * and punctuation. This method will choose one arbitrarily to return.
     *
     * @param string $locationSlug Location name slug
     * @return string
     */
    public function getFullLocationName(string $locationSlug)
    {
        /** @var \App\Model\Entity\Location|null $location */
        $location = $this->AssociatedLocations
            ->find()
            ->select(['AssociatedLocations.name'])
            ->where(['AssociatedLocations.slug' => $locationSlug])
            ->first();

        return $location ? $location->name : '';
    }

    /**
     * Limits a query to events whose title, description, or location name contains the search term
     *
     * "*" and "?" can be used as wildcards
     *
     * @param SelectQuery $query Query
     * @param mixed $searchTerm Search term
     * @return bool Whether the query was modified
     */
    private function filterBySearchTerm(SelectQuery $query, mixed $searchTerm): bool
    {
        if (!is_string($searchTerm)) {
            return false;
        }

        $escaped = strtr($searchTerm, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_', '*' => '%', '?' => '_']);
        $pattern = "%$escaped%";
        $query->where([
            'OR' => [
                'Events.description LIKE' => $pattern,
                'Events.location_id IN' => $this->getLocationIdsQuery(['name LIKE' => $pattern]),
                'Events.title LIKE' => $pattern,
            ],
        ]);

        return true;
    }

    /**
     * Returns a Query for event search results, matching on events' own searchable fields
     *
     * Making this a custom finder resulted in "maximum function nesting level reached" errors, suggesting that finders
     * cannot be nested.
     *
     * @param string $searchTerm An arbitrary string to search for
     * @param string $direction Either 'upcoming', 'past', or 'all' (ignored) expected
     * @return SelectQuery
     */
    public function getSearchResultsQuery($searchTerm, $direction)
    {
        $query = $this
            ->find('published')
            ->find('withAllAssociated')
            ->find('search', search: ['q' => $searchTerm]);
        if (in_array($direction, ['upcoming', 'past'])) {
            $query->find($direction);
        }

        return $query;
    }

    /**
     * Returns tags whose names match the search term and that have associated published events
     *
     * @param string $searchTerm An arbitrary string to search for
     * @param string $direction Either 'upcoming', 'past', or 'all' (ignored) expected. If 'upcoming' or 'past', tags
     *      must have events in that direction.
     * @return \App\Model\Entity\Tag[]
     */
    public function getTagsMatchingSearch(string $searchTerm, string $direction): array
    {
        return $this->Tags->getTarget()->find()
            ->select(['Tags.id', 'Tags.name'])
            ->where(['Tags.name LIKE' => '%' . mb_strtolower($searchTerm) . '%'])
            ->innerJoinWith('Events', function (SelectQuery $q) use ($direction) {
                $q->find('published');
                if (in_array($direction, ['upcoming', 'past'])) {
                    $q->find($direction);
                }

                return $q;
            })
            ->distinct(['Tags.id'])
            ->orderBy(['Tags.name' => 'ASC'])
            ->all()
            ->toArray();
    }

    /**
     * forFeedWidget custom finder
     *
     * @param SelectQuery $query Query
     * @param array $options 'filters' required, 'startDate' optional, in YYYY-MM-DD format
     * @return SelectQuery
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public function findForFeedWidget(SelectQuery $query, $options)
    {
        if (!isset($options['filters'])) {
            throw new InternalErrorException('filters not passed to find(\'forFeedWidget\')');
        }

        $timezone = Configure::read('localTimezone');
        $defaultStartDate = (new DateTime('now', $timezone))->format('Y-m-d');
        $startDate = $options['startDate'] ?? $defaultStartDate;
        $filters = $options['filters'];
        $datesPerPage = 7;
        $dates = $this->getNextPopulatedDays($startDate, $datesPerPage, $filters);

        // There are no more populated dates, return a simple query that won't return any events
        if (!$dates) {
            return $query->where(['Events.id' => -1]);
        }

        $query
            ->find('published')
            ->find('ordered')
            ->find('filteredForWidget', filters: $filters)
            ->select([
                'id',
                'location_id',
                'title',
                'date',
                'time_start',
            ])
            ->where(function (QueryExpression $exp) use ($dates) {
                return $exp->in('date', $dates);
            })
            ->contain([
                'AssociatedLocations' => function (SelectQuery $q) {
                    return $q->select(['id', 'name']);
                },
                'Categories' => function (SelectQuery $q) {
                    return $q->select(['id', 'name', 'slug']);
                },
                'Images',
            ]);

        return $query;
    }

    /**
     * Returns the next $limit YYYY-MM-DD dates with events on and after $startDate, filtered by $filters
     *
     * @param string $startDate The earliest date that can be returned
     * @param int $limit Limit of dates to retrieve
     * @param array $filters Array of filters used by Widgets
     * @return string[]
     */
    private function getNextPopulatedDays($startDate, $limit, $filters = [])
    {
        $results = $this
            ->find('published')
            ->find('filteredForWidget', filters: $filters)
            ->select(['date'])
            ->distinct('date')
            ->where([
                function (QueryExpression $exp) use ($startDate) {
                    return $exp->gte('date', $startDate);
                },
            ])
            ->limit($limit)
            ->orderByAsc('date')
            ->toArray();

        return Hash::extract($results, '{n}.date');
    }

    /**
     * Modifies a query to apply $options['filters'] to it
     *
     * @param SelectQuery $query Query
     * @param array $options 'filters' required
     * @return SelectQuery
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public function findFilteredForWidget(SelectQuery $query, $options)
    {
        $filters = $options['filters'];
        $categoryFilter = $filters['category'] ?? null;
        if ($categoryFilter) {
            $query->where(function (QueryExpression $exp) use ($categoryFilter) {
                if (is_int($categoryFilter)) {
                    $categoryFilter = [$categoryFilter];
                }

                return $exp->in('category_id', $categoryFilter);
            });
        }

        $locationFilter = $filters['location'] ?? null;
        if ($locationFilter) {
            $query->find('byLocationNameSearch', name: $locationFilter);
        }

        $neighborhoodFilter = $filters['neighborhood'] ?? null;
        if ($neighborhoodFilter) {
            $query->find('byNeighborhoodIds', neighborhoodIds: $neighborhoodFilter);
        }

        /* If there are included/excluded tags,
         * retrieve all potentially applicable event IDs that must / must not be part of the final results */
        $eventIds = [];
        foreach (['included', 'excluded'] as $foocluded) {
            if (!isset($filters["tags_$foocluded"])) {
                continue;
            }
            $tagIds = $filters["tags_$foocluded"];
            $eventIds[$foocluded] = $this->Tags->getFilteredAssociatedEventIds(
                $tagIds,
                $categoryFilter,
                $locationFilter,
                $neighborhoodFilter
            );
        }
        if (isset($eventIds['included'])) {
            $query->where(function (QueryExpression $exp) use ($eventIds) {
                if ($eventIds['included']) {
                    return $exp->in('Events.id', $eventIds['included']);
                }

                /* If no event IDs are to be included, then add an impossible condition because
                 * "event ID in (empty set)" will generate an error */
                return $exp->lt('Events.id', 0);
            });
        }
        if (isset($eventIds['excluded']) && $eventIds['excluded']) {
            $query->where(function (QueryExpression $exp) use ($eventIds) {
                return $exp->notIn('Events.id', $eventIds['excluded']);
            });
        }

        return $query;
    }

    /**
     * forMonthWidget custom finder
     *
     * @param SelectQuery $query Query
     * @param array $options 'filters', 'year', and 'month required
     * @return SelectQuery
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public function findForMonthWidget(SelectQuery $query, $options)
    {
        foreach (['filters', 'year', 'month'] as $requiredParam) {
            if (!isset($options[$requiredParam])) {
                throw new InternalErrorException($requiredParam . ' not passed to find(\'forMonthWidget\')');
            }
        }

        $year = $options['year'];
        $month = $options['month'];

        $query
            ->find('inMonth', compact('year', 'month'))
            ->find('published')
            ->find('ordered')
            ->find('filteredForWidget', filters: $options['filters'])
            ->select([
                'id',
                'title',
                'date',
                'time_start',
            ])
            ->contain([
                'Categories' => function (SelectQuery $q) {
                    return $q->select(['id', 'name', 'slug']);
                },
            ]);

        return $query;
    }

    /**
     * Modifies a query to only return events taking place today and in the six days that follow
     *
     * @param SelectQuery $query Query
     * @return SelectQuery
     */
    public function findUpcomingWeek(SelectQuery $query)
    {
        $timezone = Configure::read('localTimezone');
        $startingDate = (new DateTime('now', $timezone))->format('Y-m-d');
        $endingDate = (new DateTime('now + 6 days', $timezone))->format('Y-m-d');

        $query
            ->find('startingOn', date: $startingDate)
            ->find('endingOn', date: $endingDate);

        return $query;
    }

    /**
     * Limits the query to events on the specified date
     *
     * @param SelectQuery $query Query
     * @param array $options Array of options, with 'date' expected
     * @return $this|SelectQuery
     * @throws InternalErrorException
     * @throws BadRequestException
     */
    public function findOn(SelectQuery $query, array $options)
    {
        return $query
            ->find('startingOn', date: $options['date'])
            ->find('endingOn', date: $options['date']);
    }

    /**
     * Returns the next (or most recent) published First Thursday event authored by allowed users
     *
     * Assumes that on any given date, there will only be one post by one of these authors with the "first thursday" tag
     * and assumes that the next event and the event with the latest date are synonymous (i.e. there's no event posted
     * for more than a month in the future)
     *
     * @return Event|null
     */
    public function getNextOrLastFirstThursday(): ?Event
    {
        // Email addresses are used instead of user IDs so this works in all environments
        $allowedAuthorEmails = Configure::read('firstThursday.allowedAuthorEmails') ?? [];
        $allowedAuthors = $this->Users
            ->find('list')
            ->where(['email IN' => $allowedAuthorEmails])
            ->toArray();

        /** @var Event $event */
        $event = $this
            ->find('published')
            ->find('tagged', tags: ['first thursday'])
            ->find('withAllAssociated')
            ->where(['Events.user_id IN' => array_keys($allowedAuthors)])
//            ->contain([
//                'Categories',
//                'EventSeries',
//                'Images',
//                'Tags',
//            ])
            ->orderByDesc('date')
            ->first();

        return $event;
    }
}
