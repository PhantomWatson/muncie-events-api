<?php
/**
 * @var \App\View\AppView $this
 * @var int $unapprovedCount
 */
?>

<ul class="admin_actions">
    <li>
        <?= $this->Html->link('Events', [
            'plugin' => false,
            'prefix' => 'Admin',
            'controller' => 'Events',
            'action' => 'moderate',
        ]) ?>
        <?php if ($unapprovedCount) : ?>
            <span class="count">
                <?= $unapprovedCount ?>
            </span>
        <?php endif; ?>
    </li>
    <li>
        <?= $this->Html->link('Neighborhoods', [
            'action' => 'index',
            'controller' => 'Neighborhoods',
            'plugin' => false,
            'prefix' => 'Admin',
        ]) ?>
    </li>
    <li>
        <?= $this->Html->link('Tags', [
            'plugin' => false,
            'prefix' => 'Admin',
            'controller' => 'Tags',
            'action' => 'manage',
        ]) ?>
    </li>
    <li>
        <?= $this->Html->link('Locations', [
            'plugin' => false,
            'prefix' => 'Admin',
            'controller' => 'Locations',
            'action' => 'index',
        ]) ?>
    </li>
</ul>
