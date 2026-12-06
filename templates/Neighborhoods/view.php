<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Neighborhood $neighborhood
 * @var int $count
 * @var int $countOppositeDirection
 * @var string $direction
 * @var string $oppositeDirection
 * @var \Cake\Datasource\Paging\PaginatedResultSet<int, \App\Model\Entity\Event> $events
 */

use Cake\Utility\Text;

?>

<?= $this->element('Header/event_header') ?>

<?= $this->element('page_title', ['pageTitle' => sprintf(
    '%s - %s %s %s',
    $neighborhood->name,
    number_format($count),
    $direction,
    __n('event', 'events', $count),
)]) ?>

<?php if ($neighborhood->neighborhood_aliases) : ?>
    <p>
        This neighborhood is also known as
        <?= Text::toList(
            array_map(fn ($alias) => $alias->name, $neighborhood->neighborhood_aliases)
        ) ?>.
    </p>
<?php endif; ?>

<?php if ($neighborhood->url) : ?>
    <p>
        For more information about <?= $neighborhood->name ?> Neighborhood, visit
        <a href="<?= $neighborhood->url ?>"><?= $neighborhood->url ?></a>.
    </p>
<?php endif; ?>

<p>
    <?= $this->Html->link(
        sprintf(
            '%s %s %s %s',
            number_format($countOppositeDirection),
            $oppositeDirection,
            $neighborhood->name,
            __n('event', 'events', $countOppositeDirection)
        ),
        [
            'controller' => 'Neighborhoods',
            'action' => 'view',
            $neighborhood->slug,
            $oppositeDirection,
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
