<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Neighborhood[] $neighborhoods
 * @var string $pageTitle
 */
?>

<?= $this->element('page_title') ?>

<fieldset class="admin-neighborhoods">
    <legend>
        <h2>Add a neighborhood</h2>
    </legend>
    <?= $this->Form->create(null, ['url' => ['action' => 'add']]) ?>
    <?= $this->Form->control('name', [
        'autocomplete' => 'off',
        'id' => 'new-neighborhood',
        'label' => 'Neighborhood name',
        'maxlength' => 255,
        'required' => true,
        'type' => 'text',
    ]) ?>
    <?= $this->Form->submit('Create neighborhood', ['class' => 'btn btn-primary']) ?>
    <?= $this->Form->end() ?>
</fieldset>

<?php if (!$neighborhoods) : ?>
    <p>
        No neighborhoods have been created yet.
    </p>
<?php else : ?>
    <table class="table">
        <thead>
            <tr>
                <th>Neighborhood</th>
                <th>Events</th>
                <th>Locations</th>
                <th>Websites</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($neighborhoods as $neighborhood) : ?>
                <tr>
                    <td>
                        <?= $this->Html->link(
                            $neighborhood->name,
                            [
                                'controller' => 'Neighborhoods',
                                'action' => 'view',
                                $neighborhood->id,
                            ]
                        ) ?>
                        <?php if ($neighborhood->neighborhood_aliases) : ?>
                            <br>
                            <small class="text-muted">
                                a.k.a.
                                <?= h(
                                    implode(
                                        ', ',
                                        collection($neighborhood->neighborhood_aliases)->extract('name')->toList()
                                    )
                                ) ?>
                            </small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= $neighborhood->events_count ?: '' ?>
                    </td>
                    <td>
                        <?= $neighborhood->locations_count ?: '' ?>
                    </td>
                    <td>
                        <?= $neighborhood->websites_count ?: '' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
