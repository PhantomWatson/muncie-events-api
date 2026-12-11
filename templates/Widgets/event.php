<?php
/**
 * @var \App\Model\Entity\Event $event
 * @var \App\View\AppView $this
 */

use Cake\Routing\Router;
use Cake\Utility\Hash;

$eventUrl = Router::url([
    'controller' => 'Events',
    'action' => 'view',
    'id' => $event->id,
], true);
?>

<div class="event">
    <h1 class="title">
        <?= $event->title ?>
    </h1>
    <div class="header_details">
        <table class="details">
            <tr>
                <th>When</th>
                <td>
                    <?= $event->date->format('l, F j, Y') ?>
                    <br />
                    <?= $this->Calendar->time($event) ?>
                </td>
            </tr>
            <tr>
                <th>Where</th>
                <td>
                    <?= h($event->location_name) ?>
                    <?= $event->location_details ? '<br />' . h($event->location_details) : '' ?>
                    <?= $event->location_address ? '<br />' . h($event->location_address) : '' ?>
                </td>
            </tr>
            <?php if ($event->cost): ?>
                <tr>
                    <th>Cost</th>
                    <td><?= $event->cost ?></td>
                </tr>
            <?php endif; ?>
            <?php if ($event->age_restriction): ?>
                <tr>
                    <th>Ages</th>
                    <td><?= $event->age_restriction ?></td>
                </tr>
            <?php endif; ?>
        </table>
    </div>
    <div class="description">
        <?= $event->description_autolinked ?>
    </div>
    <?php if ($event->images): ?>
        <div class="images">
            <?php foreach ($event->images as $image): ?>
                <?= $this->Calendar->thumbnail(
                    'small',
                    [
                        'filename' => $image->filename,
                        'caption' => $image->caption,
                        'group' => 'event_view' . $event->id,
                    ]
                ) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="footer">
        <?php if ($event->source): ?>
            <p class="source">
                Source:
                <?= $event->source_linked ?>
            </p>
        <?php endif; ?>
        <div class="text-center">
            <?= $this->element('Events/actions', ['event' => $event, 'widget' => true]) ?>
            <?= $this->Html->link('Go to event page', $eventUrl, ['class' => 'btn btn-sm btn-primary']) ?>
        </div>
    </div>
</div>
