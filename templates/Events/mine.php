<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Event[]|\Cake\Collection\CollectionInterface $events
 * @var string $pageTitle
 * @var \App\Model\Entity\Image $image
 */

use Cake\Routing\Router;

?>

<?= $this->element('page_title') ?>

<?php if ($events): ?>
    <?= $this->element('pagination', ['passQueryParams' => true]) ?>

    <table class="table" id="my-events">
        <thead>
            <tr>
                <th>
                    Date
                </th>
                <th>
                    Event
                </th>
                <th>
                    Actions
                </th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($events as $event): ?>
                <tr>
                    <td class="date">
                        <?= $event->date->format('F j, Y') ?>
                    </td>
                    <td class="title">
                        <?= $this->Html->link(
                            $event->title,
                            [
                                'controller' => 'Events',
                                'action' => 'view',
                                'id' => $event->id,
                            ]
                        ) ?>
                    </td>
                    <td class="actions">
                        <?= $this->Html->link(
                            'Duplicate',
                            [
                                'controller' => 'Events',
                                'action' => 'duplicate',
                                'id' => $event->id,
                            ],
                            ['class' => 'btn btn-sm btn-secondary']
                        ) ?>
                        <?= $this->Html->link(
                            'Edit',
                            [
                                'controller' => 'Events',
                                'action' => 'edit',
                                'id' => $event->id,
                            ],
                            ['class' => 'btn btn-sm btn-secondary']
                        ) ?>
                        <?= $this->Form->postLink(
                            'Delete',
                            [
                                'controller' => 'Events',
                                'action' => 'delete',
                                'id' => $event->id,
                                '?' => [
                                    'redirect' => Router::url([
                                        'controller' => 'Events',
                                        'action' => 'mine',
                                    ]),
                                ],
                            ],
                            [
                                'class' => 'btn btn-sm btn-danger',
                                'confirm' => 'Are you sure you want to delete this event?',
                            ]
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?= $this->element('pagination', ['passQueryParams' => true]) ?>
<?php else: ?>
    <p>
        You haven't contributed any events yet.
        <br />
        <?= $this->Html->link(
            'Add an event',
            [
                'controller' => 'Events',
                'action' => 'form',
            ],
            ['class' => 'btn btn-sm btn-primary']
        ) ?>
    </p>
<?php endif; ?>
