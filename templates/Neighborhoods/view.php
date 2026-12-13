<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Neighborhood $neighborhood
 * @var int $count
 * @var int $countOppositeDirection
 * @var string $direction
 * @var string $oppositeDirection
 * @var \Cake\Datasource\Paging\PaginatedResultSet<int, \App\Model\Entity\Event> $events
 * @var array{
 *     withUpcoming: list<array{name: string, path: string}>,
 *     withNoUpcoming: list<array{name: string, path: string}>
 * } $locations
 */

use Cake\Utility\Text;

?>

<?= $this->element('Header/event_header') ?>

<?= $this->element('page_title', ['pageTitle' => $neighborhood->name]) ?>

<?php if ($neighborhood->neighborhood_aliases) : ?>
    <p class="text-muted neighborhood-aliases">
        a.k.a.
        <?= Text::toList(
            array_map(fn ($alias) => $alias->name, $neighborhood->neighborhood_aliases)
        ) ?>
    </p>
<?php endif; ?>

<div class="location-details-card">
    <div class="">
        <table class="table location-details-table">
            <thead>
                <tr>
                    <th>
                        Locations
                    </th>
                    <th>
                        Events
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <?php if ($locations['withUpcoming'] || $locations['withNoUpcoming']) : ?>
                            <select id="neighborhood-locations" aria-label="Locations in this neighborhood">
                                <option></option>
                                <?php if ($locations['withUpcoming']) : ?>
                                    <optgroup label="With upcoming events">
                                        <?php foreach ($locations['withUpcoming'] as $location) : ?>
                                            <option value="<?= $location['path'] ?>">
                                                <?= h($location['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if ($locations['withNoUpcoming']) : ?>
                                    <optgroup label="With no upcoming events">
                                        <?php foreach ($locations['withNoUpcoming'] as $location) : ?>
                                            <option value="<?= $location['path'] ?>">
                                                <?= h($location['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                            </select>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= sprintf(
                            '%s %s',
                            number_format($count),
                            $direction,
                        ) ?>
                        &nbsp; | &nbsp;
                        <?= $this->Html->link(
                            sprintf(
                                '%s %s',
                                number_format($countOppositeDirection),
                                $oppositeDirection,
                            ),
                            [
                                'controller' => 'Neighborhoods',
                                'action' => 'view',
                                $neighborhood->slug,
                                $oppositeDirection,
                            ]
                        ) ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php if ($neighborhood->neighborhood_websites) : ?>
            <p>
                For more information about this neighborhood, visit
                <?php if (count($neighborhood->neighborhood_websites) > 1) : ?>
                    these websites:
                    <ul>
                        <?php foreach ($neighborhood->neighborhood_websites as $website) : ?>
                            <li>
                                <a href="<?= h($website->url) ?>"><?= h($website->label) ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <a href="<?= $neighborhood->neighborhood_websites[0]->url ?>"><?= $neighborhood->neighborhood_websites[0]->label ?></a>.
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </div>
</div>

<hr />

<?php if ($events->count() > 0) : ?>
    <?= $this->element('Events/accordion/wrapper', ['sortNewestFirst' => $direction == 'past']) ?>
    <?= $this->element('pagination', ['passQueryParams' => true]) ?>
<?php else : ?>
    <p class="alert alert-info">
        No events found.
    </p>
<?php endif; ?>

<?php $this->Html->scriptBlock(
    "document.getElementById('neighborhood-locations').addEventListener('change', (event) => {
        if (event.target.value) {
            window.location.href = event.target.value;
        }
    });",
    ['block' => true]
); ?>
