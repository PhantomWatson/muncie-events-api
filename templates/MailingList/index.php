<?php
/**
 * @var \App\Model\Entity\MailingList $subscription
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Category[]|\Cake\Collection\CollectionInterface $categories
 * @var \App\Model\Entity\Neighborhood[]|\Cake\Collection\CollectionInterface $neighborhoods
 * @var array $authUser
 * @var array $days
 * @var string $pageTitle
 * @var string $categoriesError
 * @var string $neighborhoodsError
 * @var string $frequencyError
 */

use Cake\Utility\Hash;

$formClasses = [];
$preselectedCategoriesMode = $subscription->all_categories || count($subscription->categories) == count($categories)
    ? 'all' : 'custom';
if ($preselectedCategoriesMode == 'all') {
    $formClasses[] = 'all-categories-preselected';
}
$preselectedCategories = Hash::extract($subscription->categories, '{n}.id');
$preselectedNeighborhoods = Hash::extract($subscription->neighborhoods ?? [], '{n}.id');
$preselectedNeighborhoodsMode = $preselectedNeighborhoods ? 'custom' : 'all';
$daysSelected = [];
foreach ($days as $code => $day) {
    if ($subscription->{"daily_$code"}) {
        $daysSelected[] = $code;
    }
}
if ($subscription->weekly && count($daysSelected) === 0) {
    $frequencyValue = 'weekly';
} elseif (!$subscription->weekly && count($daysSelected) === 7) {
    $frequencyValue = 'daily';
} else {
    $frequencyValue = 'custom';
}
$settingsValue = ($frequencyValue == 'weekly' && $preselectedCategoriesMode == 'all') ? 'default' : 'custom';
if ($settingsValue == 'default') {
    $formClasses[] = 'customize-options-hidden';
}
if ($frequencyValue != 'custom') {
    $formClasses[] = 'frequency-options-hidden';
}
?>

<?= $this->element('page_title') ?>

<div id="mailing-list-form">
    <?= $this->Form->create($subscription, [
        'id' => 'MailingListForm',
        'class' => implode(' ', $formClasses),
    ]) ?>
    <?= $this->Form->control('email', [
        'class' => 'form-control',
        'label' => 'Email address',
        'value' => ($subscription->isNew() && isset($authUser['email'])) ? $authUser['email'] : null,
    ]) ?>

    <?= $this->Form->control(
        'settings',
        [
            'type' => 'radio',
            'options' => [
                'default' => 'Default Settings',
                'custom' => 'Customize',
            ],
            'default' => 'default',
            'class' => 'mailing-list-settings-option',
            'legend' => false,
            'label' => false,
            'value' => $settingsValue,
        ]
    ) ?>

    <div id="custom_options">
        <fieldset>
            <legend>Frequency</legend>
            <?php
            $formTemplate = ['inputContainer' => '{{content}}'];
            $this->Form->setTemplates($formTemplate);
            ?>
            <?= $this->Form->radio(
                'frequency',
                [
                    [
                        'value' => 'weekly',
                        'text' => 'Weekly (every Thursday)',
                    ],
                    [
                        'value' => 'daily',
                        'text' => 'Daily',
                    ],
                    [
                        'value' => 'custom',
                        'text' => 'Custom frequency',
                    ],
                ],
                [
                    'class' => 'frequency_options',
                    'value' => $frequencyValue,
                ]
            ) ?>

            <div id="custom_frequency_options">
                <?php if (isset($frequencyError)) : ?>
                    <div class="error">
                        <?= $frequencyError ?>
                    </div>
                <?php endif; ?>
                <table>
                    <tr>
                        <th>
                            Weekly:
                        </th>
                        <td>
                            <?= $this->Form->control(
                                'weekly',
                                [
                                    'type' => 'checkbox',
                                    'label' => ' Thursday',
                                ]
                            ) ?>
                        </td>
                    </tr>
                    <tr>
                        <th>
                            Daily:
                        </th>
                        <td>
                            <?php foreach ($days as $code => $day) : ?>
                                <?= $this->Form->control(
                                    "daily_$code",
                                    [
                                        'type' => 'checkbox',
                                        'label' => false,
                                        'id' => "daily_$code",
                                    ]
                                ) ?>
                                <label for="daily_<?= $code ?>">
                                    <?= $day ?>
                                </label>
                                <br/>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                </table>
            </div>
        </fieldset>

        <fieldset>
            <legend>Event Types</legend>
            <?php
            $formTemplate = ['inputContainer' => '{{content}}'];
            $this->Form->setTemplates($formTemplate);
            ?>
            <?= $this->Form->radio(
                'event_categories',
                [
                    ['value' => 'all', 'text' => 'All events'],
                    ['value' => 'custom', 'text' => 'Specific categories'],
                ],
                [
                    'class' => 'category_options',
                    'value' => $preselectedCategoriesMode,
                ]
            ) ?>
            <div id="custom_event_type_options">
                <?php if (isset($categoriesError)) : ?>
                    <div class="error">
                        <?= $categoriesError ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($categories as $category) : ?>
                    <div class="form-control mailing-options">
                        <?= $this->Form->control(
                            "selected_categories.$category->id",
                            [
                                'escape' => false,
                                'type' => 'checkbox',
                                'label' => $this->Icon->category($category->name) . ' ' . $category->name,
                                'hiddenField' => false,
                                'checked' => in_array($category->id, $preselectedCategories),
                            ]
                        ) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset>
            <legend>Neighborhoods</legend>
            <?php
            $formTemplate = ['inputContainer' => '{{content}}'];
            $this->Form->setTemplates($formTemplate);
            ?>
            <?= $this->Form->radio(
                'event_neighborhoods',
                [
                    ['value' => 'all', 'text' => 'All neighborhoods'],
                    ['value' => 'custom', 'text' => 'Specific neighborhood(s)'],
                ],
                [
                    'class' => 'neighborhood_options',
                    'value' => $preselectedNeighborhoodsMode,
                ]
            ) ?>
            <div id="custom_neighborhood_options">
                <?php if (isset($neighborhoodsError)) : ?>
                    <div class="error">
                        <?= $neighborhoodsError ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($neighborhoods as $neighborhood) : ?>
                    <div class="form-control mailing-options">
                        <?= $this->Form->control(
                            "selected_neighborhoods.$neighborhood->id",
                            [
                                'type' => 'checkbox',
                                'label' => $neighborhood->name,
                                'hiddenField' => false,
                                'checked' => in_array($neighborhood->id, $preselectedNeighborhoods),
                            ]
                        ) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>
    </div>

    <?= $this->Form->button(
        isset($subscription->id) ? 'Update Subscription' : 'Join Event Mailing List',
        ['class' => 'btn btn-primary']
    ) ?>
    <?= $this->Form->end() ?>
    <?php if (isset($subscription->id)) : ?>
        <?= $this->Html->link(
            'Unsubscribe',
            [
                'controller' => 'MailingList',
                'action' => 'unsubscribe',
                $subscription->id,
                $subscription->hash,
            ],
            ['class' => 'btn btn-secondary']
        ) ?>
    <?php endif; ?>
</div>

<?php $this->Html->script('mailing_list.js', ['block' => true]); ?>
<?php $this->Html->scriptBlock('mailingList.init();', ['block' => true]); ?>
