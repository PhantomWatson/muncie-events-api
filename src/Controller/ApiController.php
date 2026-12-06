<?php
namespace App\Controller;

use App\Event\ApiCallsListener;
use App\Model\Entity\User;
use App\Model\Table\UsersTable;
use Authentication\Controller\Component\AuthenticationComponent;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\NotAcceptableException;
use Cake\Http\Response;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\View\JsonView;

/**
 * @property AuthenticationComponent $Authentication
 */
class ApiController extends Controller
{
    /**
     * Date after which the legacy `/v1/...` API URLs may stop working, sent to clients that
     * still use those URLs via the RFC 8594 Sunset response header.
     */
    public const LEGACY_API_URL_SUNSET_DATE = '2027-01-01';

    /**
     * An array of user information for the user identified by the user token provided in request data
     * (distinct from the user identified by the API key)
     *
     * @var User|null
     */
    protected $tokenUser;

    public function viewClasses(): array
    {
        return [JsonView::class];
    }

    /**
     * Initialization hook method
     *
     * @return void
     * @throws BadRequestException
     * @throws NotAcceptableException
     */
    public function initialize(): void
    {
        parent::initialize();

        if (getEnvironment() == 'production') {
            if (!$this->request->is('https')) {
                throw new NotAcceptableException('API calls must be made with HTTPS protocol');
            }
        }

        $this->loadComponent('Authentication.Authentication');

        $apiCallsListener = new ApiCallsListener();
        EventManager::instance()->on($apiCallsListener);

        $this->viewBuilder()->setClassName('JsonApi.JsonApi');
        $this->set('_url', Router::url('/api/v1', true));
        $this->set('_entities', [
            'Category',
            'Event',
            'EventSeries',
            'Image',
            'Location',
            'MailingList',
            'Page',
            'Tag',
            'User',
        ]);
    }

    /**
     * beforeFilter method
     *
     * @param Event $event CakePHP event object
     * @return Response|null
     */
    public function beforeFilter(\Cake\Event\EventInterface $event)
    {
        parent::beforeFilter($event);

        // Maintenance mode - API endpoints that only need an empty 503 response
        if ($this->shouldReturnMaintenanceModeStatus()) {
            return $this->getResponse()->withStatus(503);
        }

        if ($this->request->getQuery('userToken')) {
            $this->tokenUser = $this->getTokenUser();
        }

        $response = $this->response->withHeader('Access-Control-Allow-Origin', '*');

        // Flag requests using the deprecated `/v1/...` prefix
        $matchedRoute = (string)$this->request->getParam('_matchedRoute');
        if ($matchedRoute === '/v1' || str_starts_with($matchedRoute, '/v1/')) {
            $response = $response
                ->withHeader('Deprecation', '@1787990425') // Deprecated as of August 29, 2026
                ->withHeader(
                    'Sunset',
                    gmdate('D, d M Y H:i:s \G\M\T', (int)strtotime(self::LEGACY_API_URL_SUNSET_DATE))
                )
                ->withHeader('Link', '<' . Router::url('/api/v1', true) . '>; rel="successor-version"');
        }

        $this->setResponse($response);

        return null;
    }

    /**
     * Before render callback.
     *
     * @param Event $event The beforeRender event.
     * @return void
     */
    public function beforeRender(\Cake\Event\EventInterface $event): void
    {
        parent::beforeRender($event);
    }

    /**
     * After filter callback
     *
     * @param Event $event The afterFilter event
     * @return void
     */
    public function afterFilter(\Cake\Event\EventInterface $event)
    {
        parent::afterFilter($event);

        $event = new Event('apiCall', $this, ['meta' => [
            'url' => $this->request->getRequestTarget(),
            'userId' => $this->Authentication->getIdentity()?->getIdentifier(),
        ]]);
        $this->getEventManager()->dispatch($event);
    }

    /**
     * Returns the user identified by the token provided in the query string
     *
     * @return User
     * @throws BadRequestException
     */
    private function getTokenUser()
    {
        $token = $this->request->getQuery('userToken');
        /** @var UsersTable $usersTable */
        $usersTable = TableRegistry::getTableLocator()->get('Users');
        $user = $usersTable->getByToken($token);

        if (!$user) {
            throw new BadRequestException('User token invalid');
        }

        return $user;
    }

    /**
     * Returns a 204 "No Content" response
     *
     * @return void
     */
    protected function set204Response()
    {
        $this->setResponse(
            $this->response
                ->withStatus(204, 'No Content')
                ->withStringBody('')
        );
    }

    /**
     * Returns TRUE if the site is in maintenance mode and the current request would update the database
     *
     * @return bool
     */
    private function shouldReturnMaintenanceModeStatus(): bool
    {
        if (!Configure::read('maintenanceMode')) {
            return false;
        }
        $method = strtolower($this->getRequest()->getMethod());
        switch ($method) {
            case 'post':
            case 'put':
            case 'patch':
            case 'delete':
                return true;
            default:
                return false;
        }
    }
}
