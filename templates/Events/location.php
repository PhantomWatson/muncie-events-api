<?php
/**
 * @var \Cake\Datasource\Paging\PaginatedResultSet<int, Event> $events
 * @var int $count
 * @var int $countOtherDirection
 * @var string $direction
 * @var string $headerText
 * @var string $locationName
 * @var string $locationSlug
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet<int, \App\Model\Entity\Neighborhood> $neighborhoods
 */

use App\Application;
use App\Model\Entity\Event;
use Cake\Utility\Text;

$isVirtual = ($locationName == Event::VIRTUAL_LOCATION);
$eventNoun = __n('Event', 'Events', $count);
$headerText = sprintf(
    '%s %s %s',
    $count,
    ucfirst($direction),
    $isVirtual ? "Virtual $eventNoun" : "$eventNoun at $locationName"
);

$eventNoun = __n(' event', ' events', $countOtherDirection);
$linkText = sprintf(
    '%s %s %s',
    $countOtherDirection,
    Application::oppositeDirection($direction),
    $isVirtual ? "virtual $eventNoun" : "$eventNoun at $locationName"
);
?>

<?= $this->element('Header/event_header') ?>

<?= $this->element(
    'page_title',
    ['pageTitle' => $isVirtual ? "Virtual Events" : $locationName]
) ?>

<div class="card location-details-card">
    <div class="card-body">
        <strong>
            <?php if ($isVirtual) : ?>
                About virtual events
            <?php else : ?>
                About this location
            <?php endif; ?>
        </strong>
        <ul>
            <li>
                <?= sprintf(
                    '%s %s %s',
                    $count,
                    $direction,
                    __n(' event', ' events', $count)
                ) ?>
                /
                <?= $this->Html->link(
                    sprintf(
                        '%s %s %s',
                        $countOtherDirection,
                        Application::oppositeDirection($direction),
                        __n(' event', ' events', $countOtherDirection)
                    ),
                    [
                        'controller' => 'Events',
                        'action' => 'location',
                        'location' => $locationSlug,
                        'direction' => Application::oppositeDirection($direction),
                    ])
                ?>
            </li>
            <?php if ($neighborhoods->count() === 1) : ?>
                <li>
                    Neighborhood:
                    <?= $this->Html->link(
                        $neighborhoods->first()->name,
                        [
                            'controller' => 'Neighborhoods',
                            'action' => 'view',
                            $neighborhoods->first()->slug,
                        ]
                    ) ?>
                </li>
            <?php elseif ($neighborhoods->count() > 1) : ?>
                <li>
                    Neighborhoods:
                    <?= Text::toList(
                        array_map(
                            fn ($neighborhood) => $this->Html->link(
                                $neighborhood->name,
                                [
                                    'controller' => 'Neighborhoods',
                                    'action' => 'view',
                                    $neighborhood->slug,
                                ]
                            ),
                            $neighborhoods->toArray()
                        ),
                        and: 'and',
                    ) ?>
                </li>
            <?php endif; ?>
        </ul>
    </div>
</div>

<?php if ($events->count() > 0) : ?>
    <?= $this->element('pagination', ['passQueryParams' => true]) ?>
    <?= $this->element('Events/accordion/wrapper') ?>
    <?= $this->element('pagination', ['passQueryParams' => true]) ?>
    <?php $this->Html->scriptBlock('setupEventAccordion();', ['block' => true]); ?>
<?php else : ?>
    <p class="alert alert-info">
        No events found.
    </p>
<?php endif; ?>
