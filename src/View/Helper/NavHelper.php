<?php
namespace App\View\Helper;

use App\Model\Entity\Event;
use App\Model\Entity\Neighborhood;
use App\Model\Entity\Tag;
use App\Model\Table\EventsTable;
use Cake\Core\Configure;
use Cake\ORM\ResultSet;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\View\Helper;

/**
 * Class NavHelper
 *
 * Used to help with displaying and passing variables to elements in the header and sidebar
 *
 * @package App\View\Helper
 */
class NavHelper extends Helper
{
    /**
     * Takes a controller and action name and returns either 'active' or null if they correspond to the current request
     *
     * @param string $controller Name of a controller to compare to the current request
     * @param string $action Name of an action to compare to the current request
     * @param string|array $pass Passed parameter, optionally as a key-value pair
     * @return string|null
     */
    public function getActiveLink($controller, $action, $pass = null)
    {
        if ($this->_View->getRequest()->getParam('controller') != $controller) {
            return null;
        }
        if ($this->_View->getRequest()->getParam('action') != $action) {
            return null;
        }
        if ($pass) {
            if ($this->_View->getRequest()->getParam('pass')[0] != $pass) {
                return null;
            }
        }

        return 'active';
    }

    /**
     * Returns a formatted array of all populated dates
     *
     * @return array
     */
    public function getPopulatedDates()
    {
        /** @var EventsTable $eventsTable */
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $results = $eventsTable->getPopulatedDates();
        $populated = [];
        foreach ($results as $result) {
            [$year, $month, $day] = explode('-', $result);
            $populated["$month-$year"][] = $day;
        }

        return $populated;
    }

    /**
     * Returns a maximum of seven URLs for the soonest dates with upcoming events
     *
     * @return array
     */
    public function getDayLinks()
    {
        /** @var EventsTable $eventsTable */
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $populatedDates = $eventsTable->getPopulatedDates();
        $dayLinks = [];
        $timezone = Configure::read('localTimezone');
        $today = (new \Cake\I18n\DateTime('now', $timezone))->format('Y-m-d');
        $tomorrow = (new \Cake\I18n\DateTime('tomorrow', $timezone))->format('Y-m-d');
        $limit = 7;
        foreach ($populatedDates as $date) {
            if ($date < $today) {
                continue;
            }

            if ($date == $today) {
                $dayLinks[] = [
                    'label' => 'Today',
                    'url' => Router::url([
                        'plugin' => false,
                        'prefix' => false,
                        'controller' => 'Events',
                        'action' => 'today',
                    ]),
                ];
                continue;
            }

            if ($date == $tomorrow) {
                $dayLinks[] = [
                    'label' => 'Tomorrow',
                    'url' => Router::url([
                        'plugin' => false,
                        'prefix' => false,
                        'controller' => 'Events',
                        'action' => 'tomorrow',
                    ]),
                ];
                continue;
            }

            [$year, $month, $day] = explode('-', $date);
            $dayLinks[] = [
                'label' => date('D, M j', strtotime($date)),
                'url' => Router::url([
                    'plugin' => false,
                    'prefix' => false,
                    'controller' => 'Events',
                    'action' => 'day',
                    $month,
                    $day,
                    $year,
                ]),
            ];

            if (count($dayLinks) == $limit) {
                break;
            }
        }

        return $dayLinks;
    }

    /**
     * Returns an array of locations with upcoming events and the URLs to view them
     *
     * @return list<array{location: string, location_slug: string, url: string}>
     */
    public function getLocationsWithUpcomingEvents(): array
    {
        $eventsTable = TableRegistry::getTableLocator()->get('Events');

        $locations = $eventsTable
            ->find('published')
            ->find('upcoming')
            ->select(['location', 'location_slug'])
            ->distinct(['location', 'location_slug'])
            ->enableHydration(false)
            ->toArray();

        // Sort locations alphabetically, ignoring "The" at the beginning of names
        usort($locations, function ($a, $b) {
            return strcasecmp(
                preg_replace('/^the /i', '', $a['location']),
                preg_replace('/^the /i', '', $b['location']),
            );
        });

        foreach ($locations as &$location) {
            $location['url'] = $location['location'] == Event::VIRTUAL_LOCATION
                ? Router::url([
                    'plugin' => false,
                    'prefix' => false,
                    'controller' => 'Events',
                    'action' => 'location',
                    'location' => Event::VIRTUAL_LOCATION_SLUG,
                ])
                : Router::url([
                    'plugin' => false,
                    'prefix' => false,
                    'controller' => 'Events',
                    'action' => 'location',
                    $location['location_slug'],
                ]);
        }

        return $locations;
    }

    /**
     * Returns an array of neighborhoods with upcoming events and the URLs to view them
     *
     * @return list<array{neighborhood: string, url: string}>
     */
    public function getNeighborhoodsWithUpcomingEvents(): array
    {
        $neighborhoodsTable = TableRegistry::getTableLocator()->get('Neighborhoods');
        /** @var ResultSet<Neighborhood> $results */
        $results = $neighborhoodsTable
            ->find('withUpcomingEvents')
            ->select(['Neighborhoods.name', 'Neighborhoods.slug'])
            ->orderByAsc('Neighborhoods.name')
            ->distinct(['Neighborhoods.name', 'Neighborhoods.slug'])
            ->all();
        $neighborhoods = [];
        /** @var Tag $result */
        foreach ($results as $result) {
            $neighborhoods[] = [
                'neighborhood' => $result->name,
                'url' => Router::url([
                    'plugin' => false,
                    'prefix' => false,
                    'controller' => 'Neighborhoods',
                    'action' => 'view',
                    $result->slug
                ]),
            ];
        }

        return $neighborhoods;
    }

    /**
     * Returns an array of tags associated with upcoming events with the 'count' property set
     *
     * @return Tag[]
     */
    public function getUpcomingTags()
    {
        /** @var EventsTable $eventsTable */
        $eventsTable = TableRegistry::getTableLocator()->get('Events');

        return $eventsTable->getEventTags();
    }

    /**
     * Returns an array of categories and extra information used to display them in the sidebar
     *
     * @return array
     */
    public function getCategories()
    {
        $categoriesTable = TableRegistry::getTableLocator()->get('Categories');
        $categories = $categoriesTable
            ->find()
            ->orderByAsc('weight')
            ->toArray();

        /** @var EventsTable $eventsTable */
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $counts = [];
        foreach ($categories as $category) {
            $counts[$category->id] = $eventsTable->getCategoryUpcomingEventCount($category->id);
        }

        foreach ($categories as $category) {
            $category->count = $counts[$category->id];

            $category->upcomingEventsTitle = sprintf(
                '%s upcoming %s',
                $category->count,
                __n('event', 'events', $category->count),
            );
        }

        return $categories;
    }
}
