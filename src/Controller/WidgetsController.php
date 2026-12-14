<?php
namespace App\Controller;

use App\View\Helper\CalendarHelper;
use App\Widget\Widget;
use Cake\Core\Configure;
use Cake\I18n\FrozenTime;
use Cake\Routing\Router;
use Cake\Utility\Hash;

/**
 * Widgets Controller
 *
 * @property \App\Widget\Widget $Widget
 * @property \App\Model\Table\EventsTable $Events
 */
class WidgetsController extends AppController
{
    private Widget $Widget;

    /**
     * Initialization hook method
     *
     * @return void
     * @throws \Exception
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->Authentication->allowUnauthenticated([
            'customize',
            'customizeFeed',
            'customizeMonth',
            'demoFeed',
            'demoMonth',
            'event',
            'feed',
            'index',
            'month',
        ]);
        $this->Widget = new Widget();
    }

    /**
     * Index method
     *
     * @return void
     */
    public function index()
    {
        $this->set([
            'pageTitle' => 'Muncie Events Calendar Widgets',
            'hideSidebar' => true,
        ]);
    }

    /**
     * Produces a view that lists seven event-populated days, starting with $startDate
     *
     * @param string|null $startDate 'yyyy-mm-dd', today by default
     * @return void
     */
    public function feed($startDate = null)
    {
        $this->setDemoData('feed');
        $options = $this->request->getQueryParams();
        $filters = $this->Widget->getEventFilters($options);
        $filters = $this->Widget->processTagFilters($filters);
        $this->Widget->processCustomStyles($options);
        $events = $this->Events
            ->find('forFeedWidget', compact('startDate', 'filters'))
            ->all();

        $this->set([
            'pageTitle' => 'Upcoming Events',
            'events' => $events,
            'eventIds' => Hash::extract($events->toArray(), '{n}.id'),
            'isAjax' => $this->request->is('ajax'),
            'customStyles' => $this->Widget->getStyles(),
            'filters' => $filters,
            'categories' => $this->Events->Categories->find()->all(),
            'allEventsUrl' => $this->getAllEventsUrl(),
        ]);
        $this->viewbuilder()->setLayout($this->request->is('ajax') ? 'ajax' : 'Widgets' . DS . 'feed');
    }

    /**
     * Sends data to the view for the demonstration widget
     *
     * @param string $widgetType Either 'feed' or 'month'
     * @return void
     */
    private function setDemoData($widgetType)
    {
        $this->Widget->setType($widgetType);
        $queryParameters = $this->request->getQueryParams();
        $iframeQueryParams = $this->Widget->getIframeQueryParams($queryParameters);
        $options = $this->getOptions();
        $iframeStyles = $this->Widget->getIframeStyles($options);
        $this->set([
            'defaults' => $this->Widget->getDefaults(),
            'iframeStyles' => $iframeStyles,
            'iframeUrl' => Router::url([
                'controller' => 'Widgets',
                'action' => $widgetType,
                '?' => $iframeQueryParams,
            ], true),
            'codeUrl' => Router::url([
                'controller' => 'Widgets',
                'action' => $widgetType,
                '?' => $iframeQueryParams,
            ], true),
            'categories' => $this->Events->Categories
                ->find()
                ->orderByAsc('id')
                ->all(),
            'neighborhoods' => $this->fetchTable('Neighborhoods')
                ->find()
                ->select(['id', 'name'])
                ->orderByAsc('name')
                ->all(),
        ]);
    }

    /**
     * Returns an array of the valid and non-default widget options found in the query string
     *
     * @return array
     */
    private function getOptions()
    {
        $queryParams = $this->request->getQueryParams();
        if (!$queryParams) {
            return [];
        }

        $options = [];
        foreach ($queryParams as $key => $val) {
            // Skip non-string values (e.g. arrays), clean up option, and skip blanks
            if (!is_string($val)) {
                continue;
            }
            $val = trim($val);
            if ($val == '') {
                continue;
            }
            $key = str_replace('amp;', '', $key);

            // Retain only valid options that differ from their default values
            if ($this->Widget->isValidNondefaultOption($key, $val)) {
                $options[$key] = $val;
            }
        }

        return $options;
    }

    /**
     * Returns the URL to view this calendar with no event filters (but custom styles retained)
     *
     * @return string
     */
    private function getAllEventsUrl()
    {
        $queryStringParams = $this->request->getQueryParams();
        $filteredParams = [];
        if ($queryStringParams) {
            $defaults = $this->Widget->getDefaults();
            foreach ($queryStringParams as $var => $val) {
                // Skip if this parameter is a type of event filter
                if (isset($defaults['event_options'][$var])) {
                    continue;
                }

                $filteredParams[$var] = $val;
            }
        }

        return Router::url([
            'controller' => 'Widgets',
            'action' => $this->request->getParam('action'),
            '?' => $filteredParams,
        ]);
    }

    /**
     * Displays an event's details
     *
     * @param int $eventId Event ID
     * @return void
     */
    public function event($eventId)
    {
        $event = $this->Events
            ->find('withAllAssociated')
            ->where(['Events.id' => $eventId])
            ->first();

        // Note: Both the 'feed' and 'month' widgets display their event details with the 'feed' layout
        $this->viewbuilder()->setLayout($this->request->is('ajax') ? 'ajax' : 'Widgets' . DS . 'feed');
        $this->set(compact('event'));
    }

    /**
     * Produces a grid-calendar view for the provided month
     *
     * @param string|null $yearMonth Year and month in YYYY-MM format, current month by default
     * @return void
     */
    public function month($yearMonth = null)
    {
        $this->setDemoData('month');

        // Process various date information
        $timezone = Configure::read('localTimezone');
        if (!$yearMonth) {
            $yearMonth = (new \Cake\I18n\DateTime('now', $timezone))->format('Y-m');
        }
        $split = explode('-', $yearMonth);
        $year = reset($split);
        $month = end($split);
        $timestamp = mktime(0, 0, 0, $month, 1, $year);
        $monthName = date('F', $timestamp);
        $preSpacer = date('w', $timestamp);
        $lastDay = date('t', $timestamp);
        $postSpacer = 6 - date('w', mktime(0, 0, 0, $month, $lastDay, $year));
        $prevYear = ($month == 1) ? $year - 1 : $year;
        $prevMonth = ($month == 1) ? 12 : $month - 1;
        $nextYear = ($month == 12) ? $year + 1 : $year;
        $nextMonth = ($month == 12) ? 1 : $month + 1;
        $today = (new \Cake\I18n\DateTime('now', $timezone))->format('Ymj');

        $options = $this->request->getQueryParams();
        $filters = $this->Widget->getEventFilters($options);
        $events = $this->Events
            ->find('forMonthWidget', compact('filters', 'year', 'month'))
            ->all();

        $eventsByDate = CalendarHelper::arrangeByDate($events->toArray());
        $eventsForJson = [];
        foreach ($eventsByDate as $date => &$daysEvents) {
            if (!isset($eventsForJson[$date])) {
                $eventsForJson[$date] = [
                    'heading' => 'Events on ' . date('F j, Y', strtotime($date)),
                    'events' => [],
                ];
            }
            foreach ($daysEvents as $event) {
                /** @var \App\Model\Entity\Event $event */
                $eventsForJson[$date]['events'][] = [
                    'id' => $event->id,
                    'title' => $event->title,
                    'category_name' => $event->category->name,
                    'category_icon_class' => 'icon-' . strtolower(str_replace(' ', '-', $event->category->name)),
                    'url' => Router::url(['controller' => 'Events', 'action' => 'view', 'id' => $event->id]),
                    'time' => $event->time_start->format('g:ia'),
                ];
            }
        }
        $this->viewbuilder()->setLayout($this->request->is('ajax') ? 'ajax' : 'Widgets' . DS . 'month');
        $this->Widget->processCustomStyles($options);

        // Events displayed per day, falling back to the default if missing or not a non-negative integer
        $eventsDisplayedPerDay = filter_var(
            $options['events_displayed_per_day'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );
        if ($eventsDisplayedPerDay === false) {
            $defaults = $this->Widget->getDefaults();
            $eventsDisplayedPerDay = $defaults['event_options']['events_displayed_per_day'];
        }

        $this->set([
            'allEventsUrl' => $this->getAllEventsUrl(),
            'categories' => $this->Events->Categories->find()->all(),
            'customStyles' => $this->Widget->getStyles(),
            'eventsDisplayedPerDay' => $eventsDisplayedPerDay,
            'pageTitle' => "$monthName $year",
        ]);
        $this->set(compact(
            'events',
            'eventsForJson',
            'filters',
            'lastDay',
            'month',
            'monthName',
            'nextMonth',
            'nextYear',
            'postSpacer',
            'preSpacer',
            'prevMonth',
            'prevYear',
            'timestamp',
            'today',
            'year'
        ));
    }

    /**
     * Page for customizing a feed widget
     *
     * @return void
     */
    public function customizeFeed()
    {
        $this->setDemoData('feed');
        $this->set([
            'pageTitle' => 'Customize Feed Widget',
            'hideSidebar' => true,
        ]);
    }

    /**
     * A page that renders an example of the feed widget
     *
     * @return \Cake\Http\Response
     */
    public function demoFeed()
    {
        $this->setDemoData('feed');
        $this->viewbuilder()->setLayout('ajax');

        return $this->render('customize_demo');
    }

    /**
     * Page for customizing a feed widget
     *
     * @return void
     */
    public function customizeMonth()
    {
        $this->setDemoData('month');
        $this->set([
            'pageTitle' => 'Customize Month Widget',
            'hideSidebar' => true,
        ]);
    }

    /**
     * A page that renders an example of the month widget
     *
     * @return \Cake\Http\Response
     */
    public function demoMonth()
    {
        $this->setDemoData('month');
        $this->viewbuilder()->setLayout('ajax');

        return $this->render('customize_demo');
    }
}
