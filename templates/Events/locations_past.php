<?php
/**
 * @var list<array{name: string, slug: string}> $locations
 * @var int $count
 * @var string $pageTitle
 * @var \App\View\AppView $this
 */
?>

<?= $this->element('page_title', ['pageTitle' => sprintf(
    '%s %s of Past Events',
    $count,
    __n('Location', 'Locations', $count)
)]) ?>

<?php if (empty($locations)): ?>
    <p class="alert alert-info">
        No locations found for past events.
    </p>
<?php else: ?>
    <ul>
        <?php foreach ($locations as $location): ?>
            <li>
                <?php echo $this->Html->link($location['name'], [
                    'controller' => 'Events',
                    'action' => 'location',
                    'location' => $location['slug'],
                    'direction' => 'past',
                ]); ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
