<?php
/**
 * @var array $filters
 * @var string $allEventsUrl
 * @var \Cake\ORM\ResultSet $categories
 * @var \App\View\AppView $this
 */

use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;

// Lazy hack to fix whatever's loading this without first providing a $categories view var
$categories ??= TableRegistry::getTableLocator()->get('Categories')->find()->all();

$categories = Hash::combine($categories->toArray(), '{n}.id', '{n}');
?>

<ul class="header">
    <li>
        <a href="https://muncieevents.com"><i class="icon icon-me-logo"></i>MuncieEvents.com</a>
    </li>
    <?php if (!empty($filters)): ?>
        <li>
            <a href="#" id="filter_info_toggler">Filters</a>
            <?php $this->Html->scriptBlock(
                "$('#filter_info_toggler').click(function (event) {
					event.preventDefault();
					$('#widget_filters').slideToggle('fast');
				});",
                ['block' => true]
            ); ?>
        </li>
    <?php endif; ?>
    <li>
        <?= $this->Html->link('Add Event', ['controller' => 'Events', 'action' => 'add']) ?>
    </li>
</ul>
<?php if (!empty($filters)): ?>
    <div id="widget_filters" style="display: none;">
        <div>
            Currently showing only the following kinds of events:
            <ul>
                <?php if (isset($filters['category'])): ?>
                    <li>
                        <strong>
                            <?= count($filters['category']) == 1 ? 'Category' : 'Categories' ?>:
                        </strong>
                        <?php
                            $categoryNames = [];
                            foreach ($filters['category'] as $categoryId) {
                                $categoryName = $categories[$categoryId]->name;
                                $categoryNames[] = h($categoryName);
                            }
                            echo $this->Text->toList($categoryNames);
                        ?>
                    </li>
                <?php endif; ?>
                <?php if (isset($filters['location'])): ?>
                    <li>
                        <strong>
                            Location:
                        </strong>
                        <?= h($filters['location']) ?>
                    </li>
                <?php endif; ?>
                <?php if (isset($filters['neighborhood'])): ?>
                    <li>
                        <strong>
                            Neighborhood<?= count($filters['neighborhood']) > 1 ? 's' : '' ?>:
                        </strong>
                        <?php
                            $neighborhoodNames = [];
                            $neighborhoodsTable = TableRegistry::getTableLocator()->get('Neighborhoods');
                            foreach ($filters['neighborhood'] as $neighborhoodId) {
                                $neighborhood = $neighborhoodsTable->get($neighborhoodId);
                                $neighborhoodNames[] = h($neighborhood->name);
                            }
                            sort($neighborhoodNames);
                            echo $this->Text->toList($neighborhoodNames);
                        ?>
                    </li>
                <?php endif; ?>
                <?php if (isset($filters['tags_included_names'])): ?>
                    <li>
                        <strong>
                            With <?= count($filters['tags_included_names']) == 1 ? 'tag' : 'tags' ?>:
                        </strong>
                        <?= $this->Text->toList(array_map('h', $filters['tags_included_names'])) ?>
                    </li>
                <?php endif; ?>
                <?php if (isset($filters['tags_excluded_names'])): ?>
                    <li>
                        <strong>
                            Without <?= count($filters['tags_excluded_names']) == 1 ? 'tag' : 'tags' ?>:
                        </strong>
                        <?= $this->Text->toList(array_map('h', $filters['tags_excluded_names'])) ?>
                    </li>
                <?php endif; ?>
            </ul>
            <?= $this->Html->link(
                '[View all events]',
                $allEventsUrl,
                ['target' => '_self']
            ) ?>
        </div>
    </div>
<?php endif; ?>

