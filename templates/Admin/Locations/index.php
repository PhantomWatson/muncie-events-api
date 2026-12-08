<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\Paging\PaginatedInterface<\App\Model\Entity\Location> $locations
 * @var array<int, string> $neighborhoods
 * @var string $pageTitle
 */
$columns = [
    'Locations.name' => 'Name',
    'Locations.address' => 'Address',
    'Neighborhoods.name' => 'Neighborhood',
    'Locations.autosuggest' => 'Autosuggest',
    'latest_event_date' => 'Latest event',
];
$sortedColumn = $this->Paginator->param('sort');
$sortDirection = $this->Paginator->param('direction') === 'desc' ? 'descending' : 'ascending';
?>

<?= $this->element('page_title') ?>

<p>
    <?= $this->Html->link('Merge locations', ['action' => 'merge']) ?>
</p>

<div class="table-responsive">
    <table class="table">
        <thead>
            <tr>
                <?php foreach ($columns as $field => $label) : ?>
                    <th <?= $sortedColumn === $field ? "aria-sort=\"$sortDirection\"" : '' ?> scope="col"  style="white-space: nowrap;">
                        <?= $this->Paginator->sort($field, $label) ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($locations as $location) : ?>
                <tr data-url="<?= $this->Url->build(['action' => 'edit', $location->id]) ?>">
                    <?php foreach (['name' => 'Name', 'address' => 'Address'] as $field => $label) : ?>
                        <td data-field="<?= $field ?>" data-label="<?= $label ?>">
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
                        </td>
                    <?php endforeach; ?>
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
