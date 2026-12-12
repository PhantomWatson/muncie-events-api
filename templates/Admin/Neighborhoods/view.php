<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Neighborhood $neighborhood
 * @var string $pageTitle
 */
?>

<?= $this->element('page_title') ?>

<p>
    <?= $this->Html->link(
        '&larr; Neighborhoods',
        ['action' => 'index'],
        ['escape' => false]
    ) ?>
</p>

<div style="margin: 1em 0;">
    <a href="<?= $neighborhood->view_url ?>" class="btn btn-primary">
        View public page
    </a>

    <?= $this->Form->postLink(
        'Delete location',
        ['action' => 'delete', $neighborhood->id],
        [
            'aria-label' => "Delete neighborhood $neighborhood->name",
            'class' => 'btn btn-danger',
            'confirm' => "Delete the neighborhood \"$neighborhood->name\" and its locations?",
        ]
    ) ?>
</div>

<fieldset>
    <legend>
        Websites
    </legend>

    <?= $this->Form->create(null, [
        'class' => 'form-inline align-items-start mb-2',
        'url' => ['action' => 'addWebsite', $neighborhood->id],
    ]) ?>
    <div class="mr-2" style="padding: 0;">
        <?= $this->Form->text('name', [
            'aria-label' => "Name of new website of $neighborhood->name (optional)",
            'autocomplete' => 'off',
            'id' => "neighborhood-website-name-$neighborhood->id",
            'maxlength' => 255,
            'placeholder' => 'Website name (optional)',
        ]) ?>
        <?= $this->Form->url('url', [
            'aria-label' => "URL of new website of $neighborhood->name",
            'autocomplete' => 'off',
            'id' => "neighborhood-website-url-$neighborhood->id",
            'maxlength' => 255,
            'placeholder' => 'Website URL',
            'required' => true,
        ]) ?>
    </div>
    <?= $this->Form->button('Add', ['class' => 'btn btn-primary']) ?>
    <?= $this->Form->end() ?>

    <?php if ($neighborhood->neighborhood_websites) : ?>
        <table class="table">
            <?php foreach ($neighborhood->neighborhood_websites as $website) : ?>
                <tr>
                    <td>
                        <a href="<?= h($website->url) ?>"><?= h($website->label) ?></a>
                    </td>
                    <td>
                        <?= $this->Form->postLink(
                            'Delete',
                            ['action' => 'deleteWebsite', $neighborhood->id, $website->id],
                            [
                                'aria-label' => "Delete website $website->label",
                                'class' => 'btn btn-outline-danger',
                                'confirm' => sprintf(
                                    'Delete the website "%s" from %s?',
                                    $website->label,
                                    $neighborhood->name,
                                ),
                            ]
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</fieldset>

<fieldset>
    <legend>
        Aliases
    </legend>

    <?php if ($neighborhood->neighborhood_aliases) : ?>
        <table class="table">
            <?php foreach ($neighborhood->neighborhood_aliases as $alias) : ?>
                <tr>
                    <td>
                        <?= h($alias->name) ?>
                    </td>
                    <td>
                        <?= $this->Form->postLink(
                            'Delete',
                            ['action' => 'deleteAlias', $neighborhood->id, $alias->id],
                            [
                                'aria-label' => "Delete alias $alias->name",
                                'class' => 'btn btn-outline-danger',
                                'confirm' => sprintf(
                                    'Delete the alias "%s" from %s?',
                                    $alias->name,
                                    $neighborhood->name,
                                ),
                            ]
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php else : ?>
        <p>
            No aliases have been created yet.
        </p>
    <?php endif; ?>
</fieldset>

<fieldset>
    <legend>
        Locations
    </legend>

    <?= $this->Form->create(null, [
        'class' => 'form-inline align-items-start mb-2',
        'url' => ['action' => 'addLocation', $neighborhood->id],
    ]) ?>
    <div class="autosuggest-wrapper mr-2"  style="padding: 0;">
        <?= $this->Form->text('name', [
            'aria-label' => "New location in $neighborhood->name",
            'autocomplete' => 'off',
            'data-autocomplete' => 'location',
            'id' => "new-location-$neighborhood->id",
            'maxlength' => 255,
            'placeholder' => 'New location name',
            'required' => true,
        ]) ?>
    </div>
    <?= $this->Form->button('Add', ['class' => 'btn btn-primary']) ?>
    <?= $this->Form->end() ?>

    <?php if ($neighborhood->locations) : ?>
        <table class="table">
            <?php foreach ($neighborhood->locations as $location) : ?>
                <tr>
                    <td>
                        <?= h($location->name) ?>
                    </td>
                    <td>
                        <?= h($location->address) ?>
                    </td>
                    <td>
                        <?= $this->Form->postLink(
                            'Delete',
                            ['action' => 'deleteLocation', $neighborhood->id, $location->id],
                            [
                                'aria-label' => "Delete location $location->name",
                                'class' => 'btn btn-outline-danger',
                                'confirm' => sprintf(
                                    'Delete the location "%s" from %s?',
                                    $location->name,
                                    $neighborhood->name,
                                ),
                            ]
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</fieldset>

<?php $this->Html->script('admin_neighborhoods.js', ['block' => true]); ?>

<?php $this->Html->scriptBlock(
    'new AdminNeighborhoods(' . json_encode($this->Url->build('/api/v1/locations'), JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) . ');',
    ['block' => true]
); ?>
