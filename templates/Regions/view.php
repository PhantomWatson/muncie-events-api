<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Tag $region
 * @var int $count
 * @var int $countOppositeDirection
 * @var string $direction
 * @var string $oppositeDirection
 * @var \Cake\Datasource\Paging\PaginatedResultSet<int, \App\Model\Entity\Event> $events
 */

$regionName = ucwords($region->name);
?>

<?= $this->element('Header/event_header') ?>

<?= $this->element('page_title', ['pageTitle' => sprintf(
    '%s - %s %s %s',
    $regionName,
    number_format($count),
    $direction,
    __n('event', 'events', $count),
)]) ?>

<p>
    <?= $this->Html->link(
        sprintf(
            '%s %s %s %s',
            number_format($countOppositeDirection),
            $oppositeDirection,
            $regionName,
            __n('event', 'events', $countOppositeDirection)
        ),
        [
            'controller' => 'Regions',
            'action' => 'view',
            'slug' => $region->slug,
            'direction' => $oppositeDirection,
        ]
    ) ?>
</p>

<?php if ($events->count() > 0) : ?>
    <?= $this->element('Events/accordion/wrapper', ['sortNewestFirst' => $direction == 'past']) ?>
    <?= $this->element('pagination', ['passQueryParams' => true]) ?>
<?php else : ?>
    <p class="alert alert-info">
        No events found.
    </p>
<?php endif; ?>
