<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\Paging\PaginatedInterface<\App\Model\Entity\Location> $locations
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
                    <th <?= $sortedColumn === $field ? "aria-sort=\"$sortDirection\"" : '' ?> scope="col">
                        <?= $this->Paginator->sort($field, $label) ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($locations as $location) : ?>
                <tr>
                    <td>
                        <?= h($location->name) ?>
                    </td>
                    <td>
                        <?= h($location->address) ?>
                    </td>
                    <td>
                        <?= h($location->neighborhood?->name) ?>
                    </td>
                    <td>
                        <span aria-hidden="true">
                            <?= $location->autosuggest ? '&#10003;' : '&#10007;' ?>
                        </span>
                        <span class="sr-only">
                            <?= $location->autosuggest ? 'Yes' : 'No' ?>
                        </span>
                    </td>
                    <td>
                        <?= h($location->latest_event_date?->format('M j, Y')) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?= $this->element('pagination') ?>
