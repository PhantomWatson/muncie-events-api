<?php

namespace App\Controller;

use App\Model\Entity\MailingList;
use App\Model\Table\CategoriesTable;
use App\Model\Table\NeighborhoodsTable;
use App\Model\Table\UsersTable;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Exception;

/**
 * MailingLists Controller
 *
 * @property \App\Model\Table\MailingListTable $MailingList
 */
class MailingListController extends AppController
{
    private UsersTable $Users;
    private CategoriesTable $Categories;
    private NeighborhoodsTable $Neighborhoods;

    /**
     * Initialization hook method.
     *
     * @return void
     * @throws Exception
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->Categories = $this->fetchTable('Categories');
        $this->Neighborhoods = $this->fetchTable('Neighborhoods');
        $this->Users = $this->fetchTable('Users');

        $this->Authentication->allowUnauthenticated([
            'index',
            'unsubscribe',
        ]);
    }

    /**
     * Page for subscribing to the mailing list or updating an existing subscription
     *
     * @param int|null $subscriberId ID of record in mailing_list table
     * @param string|null $hash Hash for verifying that the user making this request is the subscriber
     * @return Response|null
     */
    public function index(?int $subscriberId = null, ?string $hash = null): ?Response
    {
        // Redirect if hash is invalid
        if ($subscriberId) {
            $redirect = $this->validateIdAndHash($subscriberId, $hash);
            if ($redirect) {
                return $redirect;
            }
        }

        // Get subscription entity, first by checking for a passed subscriber ID
        if ($subscriberId) {
            $subscription = $this->MailingList->get($subscriberId, contain: ['Categories', 'Neighborhoods']);
        } else {
            // Then by checking the currently logged-in user, if any,
            // Then by checking for a match for the submitted email address,
            // and falling back to a new entity
            $subscription = $this->getCurrentUserSubscription()
                ?: $this->getSubscriptionForSubmittedEmail()
                ?? $this->MailingList->newEntityWithDefaults();
        }

        // Update with post data
        if ($this->request->is(['post', 'put'])) {
            if (!$subscription) {
                $subscription = $this->MailingList->newEmptyEntity();
            }
            $subscription = $this->updateSubscriptionFromRequest($subscription);

            // Avoid saving category associations for all_categories subscriptions
            if ($subscription->all_categories) {
                $stashedCategorySelections = $subscription->categories;
                $subscription->categories = [];
            } else {
                $stashedCategorySelections = [];
            }

            // Neighborhood filtering is only applied when a custom selection was made
            if ($this->request->getData('event_neighborhoods') == 'custom') {
                $stashedNeighborhoodSelections = [];
            } else {
                $stashedNeighborhoodSelections = $subscription->neighborhoods;
                $subscription->neighborhoods = [];
            }

            $isNew = $subscription->isNew();

            // Automatically re-enable any disabled subscriptions upon a user-initiated update
            $subscription->enabled = true;

            if ($this->MailingList->save($subscription)) {
                if ($isNew) {
                    // If the user ain't logged in, fall back to the user who matches this email address
                    /** @var \App\Model\Entity\User $user */
                    $user = $this->getAuthUser() ?? $this->Users
                        ->find()
                        ->where(['email' => $subscription->email])
                        ->first();
                    if ($user) {
                        $user->mailing_list_id = $subscription->id;
                        $this->Users->save($user);
                    }
                    $this->Flash->success('Thanks for joining the Muncie Events mailing list!');

                    return $this->redirect('/');
                }

                $this->Flash->success('Subscription updated');

                return $this->redirect([
                    'controller' => 'Users',
                    'action' => 'account',
                ]);
            }

            // Recall previous category selections if bouncing back from error
            if ($subscription->all_categories) {
                $subscription->categories = $stashedCategorySelections;
            }

            if ($this->request->getData('event_neighborhoods') != 'custom') {
                $subscription->neighborhoods = $stashedNeighborhoodSelections;
            }

            $this->Flash->error(
                'There was an error ' .
                ($subscriberId ? 'updating your subscription' : 'subscribing you to the mailing list') .
                '. Please try again, or contact an administrator for assistance.'
            );
        }

        $this->set([
            'categories' => $this->Categories->find()->all(),
            'days' => $this->MailingList->getDays(),
            'neighborhoods' => $this->Neighborhoods->find()->orderBy(['name' => 'ASC'])->all(),
            'pageTitle' => $subscription->isNew() ? 'Join Muncie Events Mailing List' : 'Update Subscription',
            'subscription' => $subscription,
        ]);

        return null;
    }

    /**
     * Uses form data to update a MailingList entity, but does not update the database
     *
     * @param MailingList $subscription MailingList entity
     * @return MailingList
     */
    private function updateSubscriptionFromRequest($subscription)
    {
        $data = [
            'email' => $this->request->getData('email'),
            'new_subscriber' => $subscription->isNew(),
        ];
        $selectedCategories = $this->request->getData('selected_categories');

        // User is joining with default settings
        if ($this->request->getData('settings') == 'default') {
            $data['weekly'] = 1;
            $data['all_categories'] = 1;
        } else {
            $allCategoriesSelected = $this->request->getData('event_categories') == 'all';
            $selectedCategoryCount = $selectedCategories ? count($selectedCategories) : 0;
            $totalCategoryCount = $this->Categories->find()->count();
            $data['all_categories'] = $allCategoriesSelected || $selectedCategoryCount == $totalCategoryCount;

            $frequency = $this->request->getData('frequency');
            $data['weekly'] = $frequency == 'weekly';

            $days = $this->MailingList->getDays();
            if ($frequency == 'daily') {
                foreach ($days as $abbreviation => $day) {
                    $data["daily_$abbreviation"] = 1;
                }
            }

            if ($frequency == 'custom') {
                foreach ($days as $abbreviation => $day) {
                    $data["daily_$abbreviation"] = $this->request->getData("daily_$abbreviation");
                }

                $data['weekly'] = $this->request->getData('weekly');
            }
        }

        $this->MailingList->patchEntity($subscription, $data);

        /* Associated categories are always set to the $subscription->categories field so that the corresponding form
         * checkboxes can be generated as either checked or unchecked, but if all_categories is TRUE, we won't actually
         * save any of those category associations. */
        $selectedCategoryIds = $selectedCategories ? array_keys($selectedCategories) : [];
        if ($selectedCategoryIds) {
            $subscription->categories = $this->Categories
                ->find()
                ->where(function (QueryExpression $exp) use ($selectedCategoryIds) {
                    return $exp->in('id', $selectedCategoryIds);
                })
                ->toArray();
        } else {
            $subscription->categories = [];
        }

        $selectedNeighborhoods = $this->request->getData('selected_neighborhoods');
        $selectedNeighborhoodIds = $selectedNeighborhoods ? array_keys($selectedNeighborhoods) : [];
        if ($selectedNeighborhoodIds) {
            $subscription->neighborhoods = $this->Neighborhoods
                ->find()
                ->where(function (QueryExpression $exp) use ($selectedNeighborhoodIds) {
                    return $exp->in('id', $selectedNeighborhoodIds);
                })
                ->toArray();
        } else {
            $subscription->neighborhoods = [];
        }
        $subscription->setDirty('neighborhoods', true);

        return $subscription;
    }

    /**
     * Returns the mailing list record associated with the currently logged-in user, or null if no such record is found
     *
     * @return MailingList|EntityInterface|null
     */
    private function getCurrentUserSubscription()
    {
        $userId = $this->getAuthUser()?->id;
        if (!$userId) {
            return null;
        }

        // Fetch mailing_list_id from the database because it wouldn't be in the session if the user just subscribed
        /** @var \App\Model\Entity\User $user */
        $user = $this->Users->find()
            ->select(['mailing_list_id'])
            ->where(['id' => $userId])
            ->first();
        $subscriberId = $user ? $user->mailing_list_id : null;

        if (!$subscriberId) {
            return null;
        }

        return $this->MailingList
            ->find()
            ->where(['id' => $subscriberId])
            ->contain(['Categories', 'Neighborhoods'])
            ->first();
    }

    /**
     * Returns the mailing list record associated with the email address submitted in the request,
     * or null if no such record is found
     *
     * @return MailingList|null
     */
    private function getSubscriptionForSubmittedEmail(): ?MailingList
    {
        $requestData = (array)$this->request->getParsedBody();
        $email = $requestData['email'] ?? null;

        if (!$email) {
            return null;
        }

        return $this->MailingList
            ->find()
            ->where([
                'email' => strtolower(trim($email))
            ])
            ->contain(['Categories', 'Neighborhoods'])
            ->first();
    }

    /**
     * Page for unsubscribing from the mailing list
     *
     * @param int|null $subscriberId ID of record in mailing_list table
     * @param string|null $hash Hash for verifying that the user making this request is the subscriber
     * @return Response|null
     */
    public function unsubscribe($subscriberId = null, $hash = null)
    {
        $redirect = $this->validateIdAndHash($subscriberId, $hash);
        if ($redirect) {
            return $redirect;
        }

        if ($this->request->getQuery('confirm')) {
            $subscription = $this->MailingList->get($subscriberId);

            if ($this->MailingList->delete($subscription)) {
                /** @var \App\Model\Entity\User $user */
                $user = $this->Users
                    ->find()
                    ->where(['mailing_list_id' => $subscriberId])
                    ->first();
                if ($user) {
                    $user->mailing_list_id = null;
                    $this->Users->save($user);
                }
                $this->Flash->success('You have been removed from the mailing list');

                return $this->redirect('/');
            } else {
                $this->Flash->error(
                    'Sorry, but there was an error trying to remove you from the mailing list. ' .
                    'Please try again, or contact an administrator for assistance.'
                );
            }
        }

        $this->set([
            'hash' => $hash,
            'pageTitle' => 'Unsubscribe',
            'subscriberId' => $subscriberId,
        ]);

        return null;
    }

    /**
     * Generates a flash message and returns a redirect response if the subscriber ID and/or hash are invalid
     *
     * @param int|null $subscriberId ID of record in the mailing list table
     * @param string|null $hash Security hash for this subscriber
     * @return bool|Response|null
     */
    private function validateIdAndHash(?int $subscriberId, ?string $hash)
    {
        $subscriberIsValid = $this->MailingList->exists(['id' => $subscriberId]);
        if (!$subscriberIsValid) {
            $this->Flash->error(
                'It looks like you\'re trying to change settings for a user who is no longer subscribed. ' .
                'Please contact an administrator if you need assistance. '
            );

            return $this->redirect('/');
        }
        $subscription = $this->MailingList->get($subscriberId);
        if (!$hash == $subscription->hash) {
            $this->Flash->error(
                'It appears that you clicked on a broken link. If you copied and pasted a URL to get ' .
                'here, you may not have copied the whole address. Please contact an administrator if you need ' .
                'assistance.'
            );

            return $this->redirect('/');
        }

        return false;
    }
}
