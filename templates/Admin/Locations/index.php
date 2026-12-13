<?php
/**
 * @var \App\View\AppView $this
 * @var string[] $duplicatedLocationNames
 * @var string $filter
 * @var \Cake\Datasource\Paging\PaginatedInterface<\App\Model\Entity\Location> $locations
 * @var array<int, string> $neighborhoods
 * @var string $pageTitle
 */
$columns = [
    'Locations.name' => 'Location',
    'Neighborhoods.name' => 'Neighborhood',
    'Locations.is_mappable' => 'Google Maps',
    'Locations.autosuggest' => 'Suggest',
    'latest_event_date' => 'Latest event',
    'event_count' => 'Events',
];
$sortedColumn = $this->Paginator->param('sort');
$sortDirection = $this->Paginator->param('direction') === 'desc' ? 'descending' : 'ascending';

// Keep the filter applied when sorting and changing pages
if ($filter !== '') {
    $this->Paginator->options(['url' => ['?' => ['filter' => $filter]]]);
}
?>

<?= $this->element('page_title') ?>

<?= $this->Form->create(null, [
    'class' => 'form-inline mb-3',
    'role' => 'search',
    'type' => 'get',
    'url' => ['action' => 'index'],
]) ?>
    <label class="mr-2" for="location-filter">
        Name or address
    </label>
    <input class="form-control mr-2" id="location-filter" name="filter" type="search" value="<?= h($filter) ?>">
    <?php // Preserve the sort order, but return to the first page ?>
    <?php foreach (['direction', 'sort'] as $param) : ?>
        <?php if (is_string($this->request->getQuery($param))) : ?>
            <input name="<?= $param ?>" type="hidden" value="<?= h($this->request->getQuery($param)) ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <button class="btn btn-primary mr-2" type="submit">
        Filter
    </button>
    <?php if ($filter !== '') : ?>
        <?= $this->Html->link('Clear filter', ['action' => 'index']) ?>
    <?php endif; ?>
<?= $this->Form->end() ?>

<?php if ($duplicatedLocationNames) : ?>
    <?php // Choosing a name submits this form, which is a link to the filtered list. Without JS, the button is shown. ?>
    <form action="<?= $this->Url->build(['action' => 'index']) ?>" class="form-inline mb-3" id="duplicate-names-form" method="get">
        <label class="mr-2" for="duplicate-names">
            Candidates for merging:
        </label>
        <select class="form-control mr-2" id="duplicate-names" name="filter">
            <option value="">(Select a name)</option>
            <?php foreach ($duplicatedLocationNames as $name) : ?>
                <option value="<?= h($name) ?>"<?= $name === $filter ? ' selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
        </select>
        <small class="text-muted">
            Only merge locations that are at the same address
        </small>
        <noscript>
            <button class="btn btn-primary" type="submit">
                Filter
            </button>
        </noscript>
    </form>
<?php endif; ?>

<?php if ($filter !== '' && !count($locations)) : ?>
    <p role="status">
        No locations match that filter.
    </p>
<?php endif; ?>

<?php // The checkboxes and button are in the table, and join this form via their "form" attributes ?>
<?= $this->Form->create(null, [
    'id' => 'merge-form',
    'url' => ['action' => 'mergeSelected', '?' => $this->request->getQueryParams()],
]) ?>
    <input name="retain_id" type="hidden">
<?= $this->Form->end() ?>

<div class="table-responsive admin-locations">
    <table class="table">
        <thead>
            <tr>
                <th scope="col">
                    <span id="merge-heading">Merge</span>
                    <button class="btn btn-primary btn-sm" form="merge-form" hidden id="merge-button" type="submit">
                        Merge
                    </button>
                </th>
                <?php foreach ($columns as $field => $label) : ?>
                    <th <?= $sortedColumn === $field ? "aria-sort=\"$sortDirection\"" : '' ?> scope="col"  style="white-space: nowrap;">
                        <?= $this->Paginator->sort($field, $label) ?>
                    </th>
                <?php endforeach; ?>
                <th scope="col">
                    <span class="sr-only">Delete</span>
                </th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($locations as $location) : ?>
                <tr data-url="<?= $this->Url->build(['action' => 'edit', $location->id]) ?>">
                    <td>
                        <input
                            aria-label="Merge <?= h($location->name) ?>"
                            autocomplete="off"
                            class="js-merge"
                            data-address="<?= h($location->address) ?>"
                            data-name="<?= h($location->name) ?>"
                            form="merge-form"
                            name="location_ids[]"
                            type="checkbox"
                            value="<?= $location->id ?>"
                        >
                    </td>
                    <td>
                        <?php foreach (['name' => 'Name', 'address' => 'Address'] as $field => $label) : ?>
                            <div data-field="<?= $field ?>" data-label="<?= $label ?>" class="name-or-address">
                                <button
                                    aria-label="Edit <?= strtolower($label) ?>: <?= h($location->$field ?? 'none') ?>"
                                    class="btn btn-link p-0 text-left"
                                    data-value="<?= h($location->$field) ?>"
                                    type="button"
                                >
                                    <?= $location->$field === null || $location->$field === ''
                                        ? '<em>Add ' . strtolower($label) . '</em>'
                                        : h($location->$field) ?>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </td>
                    <td data-field="neighborhood_id" data-label="Neighborhood">
                        <button
                            aria-label="Edit neighborhood: <?= h($location->neighborhood?->name ?? 'none') ?>"
                            class="btn btn-link p-0 text-left"
                            data-value="<?= h($location->neighborhood_id) ?>"
                            type="button"
                        >
                            <?= $location->neighborhood
                                ? h($location->neighborhood->name)
                                : '<em>Add neighborhood</em>' ?>
                        </button>
                    </td>
                    <td class="js-mappable">
                        <?php if ($location->is_mappable == null) : ?>
                            <span title="Unknown if this address is mappable">
                                ❔
                            </span>
                        <?php else : ?>
                            <span title="<?= $location->is_mappable ? 'Is mappable' : 'Is not mappable' ?>">
                                <?= $location->is_mappable ? '✅' : '❌' ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td data-field="autosuggest">
                        <button
                            aria-label="Autosuggest <?= h($location->name) ?>"
                            aria-pressed="<?= $location->autosuggest ? 'true' : 'false' ?>"
                            class="btn btn-link p-0"
                            type="button"
                        >
                            <?= $location->autosuggest ? '✅' : '❌' ?>
                        </button>
                    </td>
                    <td style="white-space: nowrap;">
                        <?= h($location->latest_event_date?->format('M j, Y')) ?>
                    </td>
                    <td>
                        <?= $this->Html->link(
                            number_format($location->event_count),
                            [
                                'prefix' => false,
                                'controller' => 'Events',
                                'action' => 'location',
                                $location->slug,
                            ],
                            ['title' => 'View events at this location']
                        ) ?>
                    </td>
                    <td>
                        <button
                            aria-label="Delete location <?= h($location->name) ?>"
                            class="btn btn-outline-danger btn-sm js-delete"
                            data-event-count="<?= (int)$location->event_count ?>"
                            data-url="<?= $this->Url->build(['action' => 'delete', $location->id]) ?>"
                            type="button"
                        >
                            Delete
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?= $this->element('pagination') ?>

<?php // Rendered once and copied into whichever row is being edited ?>
<template id="neighborhood-select">
    <select class="form-control">
        <option value="">(None)</option>
        <?php foreach ($neighborhoods as $neighborhoodId => $neighborhoodName) : ?>
            <option value="<?= $neighborhoodId ?>"><?= h($neighborhoodName) ?></option>
        <?php endforeach; ?>
    </select>
</template>

<?php $this->Html->script('admin_locations.js', ['block' => true]); ?>
<?php $this->Html->scriptBlock('new AdminLocations();', ['block' => true]); ?>
