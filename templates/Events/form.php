<?php
/**
 * @var \App\Model\Entity\Event $event
 * @var \App\Model\Table\EventsTable $eventsTable
 * @var \App\View\AppView $this
 * @var array $authUser
 * @var array $categories
 * @var array<int, string> $neighborhoods
 * @var \App\Model\Entity\Location[] $locationMatches
 * @var int|null $selectedLocationId
 * @var string $locationName
 * @var string[] $locationNames
 * @var string|null $selectedNeighborhoodId
 * @var bool $autoPublish
 * @var bool $firstEvent
 * @var bool $hasAddress
 * @var bool $hasAges
 * @var bool $hasCost
 * @var bool $hasEndTime
 * @var bool $hasSource
 * @var bool $multipleDatesAllowed
 * @var bool $renderSeriesNameRow
 * @var bool $showSeriesNameRow
 * @var string $action
 * @var string $defaultDate
 * @var string $filesizeLimit
 * @var string $pageTitle
 */

$dateValue = $action == 'add'
    ? $this->request->getData('date')
    : ($event->date ? $event->date->format('Y-m-d') : '');
$timeStartValue = $event->time_start
    ? (is_string($event->time_start) ? $event->time_start : $event->time_start->format('H:i'))
    : '';
$timeEndValue = $event->time_end
    ? (is_string($event->time_end) ? $event->time_end : $event->time_end->format('H:i'))
    : '';

$this->Form->setTemplates(['inputContainer' => '{{content}}']);

// JS & CSS
$this->Html->script('tag_manager.js', ['block' => true]);
$this->Tag->setup('#available_tags', $event);
$this->Html->script('event_form.js', ['block' => true]);
$this->Html->script('event_location.js', ['block' => true]);
if ($multipleDatesAllowed) {
    $this->Html->script('jquery-ui.multidatespicker.js', ['block' => true]);
}
$this->Html->script('/flatpickr/flatpickr.min.js', ['block' => true]);
$this->Html->css('/flatpickr/flatpickr.min.css', ['block' => true]);

$jsonFlags = JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG;
$locationFieldOptions = [
    'lookupUrl' => $this->Url->build(['controller' => 'Locations', 'action' => 'lookup', 'prefix' => false]),
    'matches' => array_map(
        fn ($location) => $location->extract(['address', 'id', 'name', 'neighborhood_id']),
        $locationMatches
    ),
    // Whether the form is being shown again after a submission, in which case its values should be kept
    'isResubmission' => !$this->request->is('get'),
    'names' => $locationNames,
    'selectedId' => $selectedLocationId,
];

$col1Class = 'col-lg-3';
$col2Class = 'col-lg-9';
?>

<?php $this->append('header_scripts'); ?>
    <script src="https://cdn.ckeditor.com/ckeditor5/22.0.0/classic/ckeditor.js"></script>
<?php $this->end(); ?>

<?php $this->Html->scriptStart(['block' => true]); ?>
    // Disable page for Internet Explorer, which doesn't support the tag autocomplete's async function
    let userAgent = window.navigator.userAgent;
    setupEventForm();
    new EventLocationFields(<?= json_encode($locationFieldOptions, $jsonFlags) ?>);
    TagManager.setupAutosuggest('custom-tag-input');
    new EventForm({
        mode: <?= json_encode($action) ?>,
    });
<?php $this->Html->scriptEnd(); ?>

<?= $this->element('page_title') ?>

<p id="event-form-header">
    <button data-target="#posting_rules" id="posting_rules_toggler" data-toggle="collapse" class="btn btn-sm btn-secondary">
        Rules for posting events
    </button>
    <button data-target="#duplicate-event-guidance" id="duplicate-event-guidance-toggler" data-toggle="collapse" class="btn btn-sm btn-secondary">
        Duplicate an event
    </button>
</p>

<div id="duplicate-event-guidance" class="alert alert-info collapse">
    To create a new event based on another that you've already posted,
    <?php if (!$authUser): ?>
        <?= $this->Html->link(
            'log in',
            [
                'controller' => 'Users',
                'action' => 'login',
            ]
        ) ?>, then
    <?php endif; ?>
    visit
    <?= $this->Html->link(
        'My Events',
        [
            'controller' => 'Events',
            'action' => 'mine',
        ]
    ) ?>
    and click <strong>Duplicate</strong> for the event that you want to copy.
</div>

<div id="posting_rules" class="alert alert-info collapse">
    <?= $this->element('Events/rules') ?>
</div>

<?php if (!$authUser) : ?>
    <div class="alert alert-info">
        <p>
            <strong>You're not currently logged in</strong>. You can still submit this event, but...
        </p>
        <ul>
            <li>you will not be able to edit it,</li>
            <li>you will not be able to add custom tags,</li>
            <li>you will not be able to include images,</li>
            <li>you'll have to fill out one of those annoying CAPTCHA challenges, and</li>
            <li>it won't be published until an administrator reviews it.</li>
        </ul>
        <p>
            You can
            <strong>
                <?= $this->Html->link(
                    'register an account',
                    [
                        'controller' => 'Users',
                        'action' => 'register',
                    ]
                ) ?>
            </strong>
            and
            <strong>
                <?= $this->Html->link(
                    'log in',
                    [
                        'controller' => 'Users',
                        'action' => 'login',
                    ]
                ) ?>
            </strong>
            to skip the hassle.
        </p>
    </div>
<?php elseif ($firstEvent) : ?>
    <div class="alert alert-info">
        <p>
            <strong>Thanks for registering an account!</strong> Unfortunately, to combat spam, your first event will
            need to be approved by an administrator before it gets published. This typically happens in less than 24
            hours. But after that, all of your events will go directly to the calendar network.
        </p>
    </div>
<?php endif; ?>

<div class="event_form">
    <?= $this->Form->create(
        $event,
        [
            'id' => 'EventForm',
            'type' => 'file',
        ]
    ) ?>

    <fieldset>
        <legend>What</legend>
        <div class="row form-group">
            <label class="<?= $col1Class ?>" for="event-medium">
                Type
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('location_medium', [
                    'label' => false,
                    'id' => 'event-medium',
                    'div' => ['class' => 'col-lg-12'],
                    'legend' => false,
                    'options' => [
                        'physical' => 'Regular event',
                        'virtual' => 'Virtual event',
                    ],
                    'type' => 'radio',
                    'separator' => '<br />',
                ]) ?>
            </div>
        </div>

        <div class="row form-group">
            <label class="<?= $col1Class ?>" for="EventTitle">
                Title
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('title', [
                    'class' => 'form-control',
                    'id' => 'EventTitle',
                    'label' => false,
                ]) ?>
            </div>
        </div>

        <div class="row form-group">
            <label class="<?= $col1Class ?>" for="category-id">
                Category
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('category_id', [
                    'class' => 'form-control',
                    'id' => 'category-id',
                    'label' => false,
                    'options' => $categories,
                ]) ?>
            </div>
        </div>

        <?php if ($renderSeriesNameRow) : ?>
            <div class="row form-group" id="series_row" <?php if (!$showSeriesNameRow) :
            ?>style="display: none;"<?php
            endif; ?>>
                <label class="<?= $col1Class ?>" for="EventSeriesTitle">
                    Series Name
                </label>
                <div class="<?= $col2Class ?>">
                    <?= $this->Form->control('event_series.title', [
                        'label' => false,
                        'class' => 'form-control',
                        'id' => 'EventSeriesTitle',
                        'value' => $this->request->getData('event_series.title')
                            ?? ($event->event_series ? $event->event_series->title : null),
                    ]) ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row form-group">
            <label class="<?= $col1Class ?>" for="EventDescription">
                Description
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('description', [
                    'id' => 'EventDescription',
                    'label' => false,
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend>When</legend>
        <div class="row form-group">
            <label for="flatpickr-date" class="<?= $col1Class ?>">
                <?= $action == 'add' ? 'Date(s)' : 'Date' ?>
            </label>
            <div class="<?= $col2Class ?>">
                <div id="datepicker" class="<?= $multipleDatesAllowed ? 'multi' : 'single' ?>"></div>
                <?= $this->Form->control(
                    'date',
                    [
                        'id' => 'flatpickr-date',
                        'type' => 'text',
                        'readonly' => true,
                        'label' => false,
                        'value' => $dateValue,
                    ]
                ) ?>
                <?php if ($multipleDatesAllowed) : ?>
                    <div class="text-muted" id="datepicker_text">
                        Select more than one date to create multiple events connected by a series.
                    </div>
                    <?= $this->Form->control('series_id', ['type' => 'hidden']) ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="row form-group">
        <span class="pseudo-label <?= $col1Class ?>">
            Time
        </span>
            <div class="<?= $col2Class ?>">
                <div id="eventform_timestart_div" class="form-group form-inline">
                    <label for="flatpickr-time-start" class="sr-only">
                        Start time
                    </label>
                    <?= $this->Form->control(
                        'time_start',
                        [
                            'label' => false,
                            'type' => 'text',
                            'id' => 'flatpickr-time-start',
                            'value' => $timeStartValue,
                        ]
                    ) ?>
                    <span id="eventform_noendtime" <?php if ($hasEndTime) :
                    ?>style="display: none;"<?php
                    endif; ?>>
                    <button id="add_end_time" class="btn btn-sm btn-secondary">
                        Add end time
                    </button>
                </span>
                </div>
                <div id="eventform_hasendtime" <?php if (!$hasEndTime) :
                ?>style="display: none;"<?php
                endif; ?>>
                    to
                    <div class="form-group form-inline">
                        <label for="flatpickr-time-end" class="sr-only">
                            End time
                        </label>
                        <?= $this->Form->control(
                            'time_end',
                            [
                                'label' => false,
                                'type' => 'text',
                                'id' => 'flatpickr-time-end',
                                'value' => $timeEndValue,
                            ]
                        ) ?>
                        <button id="remove_end_time" class="btn btn-sm btn-secondary">
                            Remove end time
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend>Where</legend>
        <div class="row form-group" id="location-row">
            <div class="<?= $col1Class ?>">
                <label for="location">
                    Location
                </label>
                <button class="btn btn-sm btn-outline-info float-right float-md-none" id="location_tips" type="button">
                    <i class="fas fa-info-circle"></i> Ball State location?
                </button>
                <div id="location-tips-content">
                    <p>
                        For Ball State locations, enter the location name as "(building name), Ball State
                        University" and put the room number or other details in the 'location details' field.
                        This helps avoid accumulating a large number of names in our database that all refer
                        to the same location and helps people find your event more easily.
                    </p>
                    <p>
                        Not sure what a Ball State building is officially called? Check out this
                        <a href="https://cms.bsu.edu/map/building-list" target="_blank">list of all Ball State
                            buildings</a>.
                    </p>
                </div>
            </div>
            <div class="<?= $col2Class ?>">
                <div class="position-relative">
                    <?= $this->Form->control('location', [
                        'autocomplete' => 'off',
                        'class' => 'form-control',
                        'label' => false,
                        'maxlength' => 100,
                        'placeholder' => 'Location name',
                        'value' => $locationName,
                    ]) ?>
                    <span hidden id="location-loading" style="position: absolute; right: .5rem; top: .4rem;">
                    <img alt="Looking up location" src="/img/loading_small.gif" title="Looking up location" />
                </span>
                </div>
                <div aria-live="polite" class="text-muted" id="location-status"></div>
                <label class="sr-only" for="location-details">
                    Location details
                </label>
                <?= $this->Form->control('location_details', [
                    'class' => 'form-control',
                    'label' => false,
                    'placeholder' => 'Location details (e.g. upstairs, room 149, etc.)',
                ]) ?>
            </div>
        </div>

        <div class="row form-group" id="eventform_address">
            <label class="<?= $col1Class ?>" for="EventAddress">
                Address
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('address', [
                        'class' => 'form-control',
                        'label' => false,
                        'id' => 'EventAddress',
                        'maxlength' => 100,
                        'value' => $this->request->is('get')
                            ? $event->location_address
                            : (string)$this->request->getData('address'),
                    ]) ?>
                <?php // Shown in place of the address field when the location name matches existing locations ?>
                <select class="form-control" disabled hidden id="event-location-id" name="location_id"></select>
            </div>
        </div>

        <div class="row form-group" id="eventform_neighborhood">
            <label class="<?= $col1Class ?>" for="event-neighborhood">
                Neighborhood
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->select('neighborhood_id', $neighborhoods, [
                    'class' => 'form-control',
                    'empty' => '(None)',
                    'id' => 'event-neighborhood',
                    'value' => $selectedNeighborhoodId,
                ]) ?>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend>Details</legend>

        <div class="row form-group">
        <span class="pseudo-label <?= $col1Class ?>">
            Select tags
        </span>
            <div class="<?= $col2Class ?>" id="eventform_tags">
                <div class="input" id="tag_editing">
                    <div id="available_tags_container">
                        <div id="available_tags"></div>
                    </div>
                    <div class="text-muted">
                        Click <img src="/img/icons/menu-collapsed.png" alt="the collapse button"/> to expand groups.
                        Click
                        <a href="#" title="Selectable tags will appear in blue" id="example_selectable_tag">selectable
                            tags</a>
                        to select them.
                    </div>

                    <div id="selected_tags_container" style="display: none;">
                    <span class="label">
                        Selected tags:
                    </span>
                        <span id="selected_tags"></span>
                        <div class="text-muted">
                            Click on a tag to unselect it.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($authUser) : ?>
            <div class="row form-group" id="custom-tag-input-wrapper">
                <div class="<?= $col1Class ?>">
                    <label for="custom-tag-input">
                        Add tags
                        <span id="tag_autosuggest_loading" style="display: none;">
                        <img src="/img/loading_small.gif" alt="Working..." title="Working..."
                             style="vertical-align:top;"/>
                    </span>
                    </label>
                    <button type="button" class="btn btn-sm btn-outline-info float-right float-md-none"
                            id="tag-rules-button">
                        <i class="fas fa-info-circle"></i> Rules for new tags
                    </button>
                    <div id="tag-rules-content" class="alert alert-info collapse">
                        <p>
                            Before entering new tags, please search for existing tags that describe your event. Once you
                            start
                            typing, please select any appropriate suggestions that appear below the input field. Doing this
                            will
                            make it more likely that your event will be linked to popular tags that are viewed by more
                            visitors.
                        </p>

                        <p>
                            New tags must:
                        </p>
                        <ul>
                            <li>
                                be short, general descriptions that people might search for, describing what will take place
                                at
                                the
                                event
                            </li>
                            <li>
                                be general enough to also apply to different events
                            </li>
                        </ul>

                        <p>
                            Must not:
                        </p>
                        <ul>
                            <li>
                                include punctuation, such as dashes, commas, slashes, periods, etc.
                            </li>
                            <li>
                                include profanity, email addresses, or website addresses
                            </li>
                            <li>
                                be the name of the location (having this as a tag would be redundant, since people can
                                already
                                view
                                events by location)
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="<?= $col2Class ?>">
                    <?= $this->Form->control('customTags', [
                        'class' => 'form-control',
                        'id' => 'custom-tag-input',
                        'label' => false,
                    ]) ?>
                    <div class="text-muted">
                        Write out tags, separated by commas.
                    </div>
                </div>
            </div>
        <?php endif ?>

        <?php if ($authUser) : ?>
            <div class="row form-group">
                <div class="<?= $col1Class ?>">
                <span class="pseudo-label">
                    Images
                </span>
                    <button id="image-help-button" class="btn btn-sm btn-outline-info float-right float-md-none"
                            type="button">
                        <i class="fas fa-info-circle"></i> Help & rules
                    </button>
                    <div id="image-help-content">
                        <strong>Uploading</strong>
                        <ul>
                            <li>Images must be .jpg, .jpeg, .gif, or .png.</li>
                            <li>Each file cannot exceed <?= $filesizeLimit ?>B</li>
                            <li>You can upload an image once and re-use it in multiple events.</li>
                            <li>By uploading an image, you affirm that you are not violating any copyrights.</li>
                            <li>Images must not include offensive language, nudity, or graphic violence</li>
                        </ul>

                        <strong>After selecting images</strong>
                        <ul>
                            <li>
                                The first image will be displayed as the event's main image.
                            </li>
                            <li>
                                Drag images up or down to change their order.
                            </li>
                            <li>
                                Click on the <i class="fas fa-times"></i> <span class="sr-only">"Remove"</span>
                                icon to unselect an image.
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="<?= $col2Class ?>">
                    <?= $this->element('Images/form') ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row form-group">
            <label class="<?= $col1Class ?>" for="EventCost">
                Cost
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('cost', [
                    'class' => 'form-control',
                    'id' => 'EventCost',
                    'label' => false,
                    'maxLength' => 200,
                    'placeholder' => '$5 presale, $10 at the door',
                ]) ?>
                <div class="text-muted">
                    Just leave this blank if the event is free.
                </div>
            </div>
        </div>

        <div class="row form-group">
            <label class="<?= $col1Class ?>" for="EventAgeRestriction">
                Age restriction
            </label>
            <div class="<?= $col2Class ?>">
                <?= $this->Form->control('age_restriction', [
                    'class' => 'form-control',
                    'id' => 'EventAgeRestriction',
                    'label' => false,
                    'maxLength' => 30,
                    'placeholder' => 'e.g. 18+, 21+, etc.',
                ]) ?>
                <div class="text-muted">
                    Leave this blank if this event has no age restrictions.
                </div>
            </div>
        </div>

        <div class="row form-group">
            <label class="col-lg-3" for="EventSource">
                Source
            </label>
            <div class="col-lg-9">
                <?= $this->Form->control('source', [
                    'class' => 'form-control',
                    'id' => 'EventSource',
                    'label' => false,
                    'placeholder' => 'e.g. https://www.facebook.com/events/1234567890',
                ]) ?>
                <div class="text-muted">
                    Did you get this information from a website, newspaper, flyer, etc?
                </div>
            </div>
        </div>
    </fieldset>

    <?php if ($action == 'add' && !$authUser) : ?>
        <div class="row form-group">
            <span class="pseudo-label <?= $col1Class ?>">
                Spam Protection
            </span>
            <div class="<?= $col2Class ?>">
                <?= $this->Recaptcha->display() ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="row form-group">
        <div class="<?= $col1Class ?>"></div>
        <div class="<?= $col2Class ?>">
            <label class="sr-only" for="event-form-submit">
                Ready to Submit?
            </label>
            <?= $this->Form->submit('Submit', [
                'class' => 'btn btn-primary',
                'id' => 'event-form-submit',
                'div' => ['class' => 'float-left'],
            ]) ?>
        </div>
    </div>
    <?= $this->Form->end() ?>

    <?php if ($action == 'edit') : ?>
        <div class="row form-group" id="delete-btn-row">
            <div class="<?= $col1Class ?>"></div>
            <div class="<?= $col2Class ?>">
                <label class="sr-only" for="event-form-delete">
                    Delete
                </label>
                <?= $this->Form->postButton(
                    'Delete',
                    [
                        'controller' => 'Events',
                        'action' => 'delete',
                        'id' => $event->id,
                    ],
                    [
                        'class' => 'btn btn-secondary',
                        'id' => 'event-form-delete',
                        'block' => true,
                        'confirm' => 'Are you sure you want to delete this event?',
                    ]
                ) ?>
            </div>
        </div>
    <?php endif; ?>
</div>
