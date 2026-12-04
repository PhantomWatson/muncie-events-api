<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Tag[] $regions
 * @var string[] $locationNames
 * @var string $pageTitle
 */
?>

<?= $this->element('page_title') ?>

<h2>Add a region</h2>
<?= $this->Form->create(null, ['url' => ['action' => 'add']]) ?>
<?= $this->Form->control('tag_name', [
    'autocomplete' => 'off',
    'data-autocomplete' => 'tag',
    'label' => 'Name of an existing tag',
    'required' => true,
    'type' => 'text',
]) ?>
<?= $this->Form->submit('Create region', ['class' => 'btn btn-primary']) ?>
<?= $this->Form->end() ?>

<?php if (!$regions) : ?>
    <p>No regions have been created yet.</p>
<?php endif; ?>

<?php foreach ($regions as $region) : ?>
    <section aria-labelledby="region-<?= $region->id ?>">
        <h2 id="region-<?= $region->id ?>">
            <?= h($region->name) ?>
        </h2>
        <?php if ($region->locations) : ?>
            <ul class="list-unstyled">
                <?php foreach ($region->locations as $location) : ?>
                    <li class="d-flex flex-wrap align-items-start mb-2">
                        <?= $this->Form->create(null, [
                            'class' => 'form-inline align-items-start mr-2',
                            'url' => ['action' => 'editLocation', $location->id],
                        ]) ?>
                        <div class="mr-2">
                            <?= $this->Form->text('name', [
                                'aria-label' => "Name of location $location->name",
                                'autocomplete' => 'off',
                                'data-autocomplete' => 'location',
                                'id' => "location-name-$region->id-$location->id",
                                'maxlength' => 255,
                                'required' => true,
                                'value' => $location->name,
                            ]) ?>
                        </div>
                        <?= $this->Form->button('Save', [
                            'aria-label' => "Save location $location->name",
                            'class' => 'btn btn-secondary',
                        ]) ?>
                        <?= $this->Form->end() ?>
                        <?= $this->Form->postLink(
                            'Delete',
                            ['action' => 'deleteLocation', $region->id, $location->id],
                            [
                                'aria-label' => "Delete location $location->name",
                                'class' => 'btn btn-outline-danger',
                                'confirm' => "Delete the location \"$location->name\" from $region->name?",
                            ]
                        ) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else : ?>
            <p>No locations in this region yet.</p>
        <?php endif; ?>

        <?= $this->Form->create(null, [
            'class' => 'form-inline align-items-start mb-2',
            'url' => ['action' => 'addLocation', $region->id],
        ]) ?>
        <div class="mr-2">
            <?= $this->Form->text('name', [
                'aria-label' => "New location in $region->name",
                'autocomplete' => 'off',
                'data-autocomplete' => 'location',
                'id' => "new-location-$region->id",
                'maxlength' => 255,
                'placeholder' => 'New location name',
                'required' => true,
            ]) ?>
        </div>
        <?= $this->Form->button('Add location', ['class' => 'btn btn-primary']) ?>
        <?= $this->Form->end() ?>

        <p>
            <?= $this->Form->postLink(
                'Delete region',
                ['action' => 'delete', $region->id],
                [
                    'aria-label' => "Delete region $region->name",
                    'class' => 'btn btn-danger btn-sm',
                    'confirm' => "Delete the region \"$region->name\" and remove its locations? Locations shared with other regions will be kept.",
                ]
            ) ?>
        </p>
    </section>
<?php endforeach; ?>

<?php $this->Html->script('admin_regions.js', ['block' => true]); ?>

<?php $this->Html->scriptBlock(
    'new AdminRegions(' . json_encode($locationNames, JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) . ');',
    ['block' => true]
); ?>
