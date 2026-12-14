<?php
/**
 * @var \Cake\ORM\ResultSet<int, \App\Model\Entity\Neighborhood> $neighborhoods
 */
?>

<div class="form-control">
    <label>
        <input type="radio" name="location_filter" value="all" checked="checked" class="location_filter_radio filter_toggler" />
        All locations
    </label>
</div>
<div class="form-control">
    <label>
        <input type="radio" name="location_filter" value="location" class="location_filter_radio filter_toggler" />
        Specific location
    </label>
    <div id="WidgetFilter_location" style="display: none;">
        <label for="WidgetFilter_location_input" class="sr-only">Location name</label>
        <input type="text" name="custom_location" id="WidgetFilter_location_input" class="form-control" />
        <p class="text-muted">
            Only events whose locations match the above name will be included.
        </p>
    </div>
</div>
<div class="form-control">
    <label>
        <input type="radio" name="location_filter" value="neighborhood" class="location_filter_radio filter_toggler" />
        Specific neighborhood(s)
    </label>
    <div id="WidgetFilter_neighborhood" style="display: none;">
        <label for="WidgetFilter_neighborhood_select" class="sr-only">Add a neighborhood</label>
        <select id="WidgetFilter_neighborhood_select" class="form-control">
            <option value=""></option>
            <?php foreach ($neighborhoods as $neighborhood) : ?>
                <option value="<?= $neighborhood->id ?>"><?= h($neighborhood->name) ?></option>
            <?php endforeach; ?>
        </select>
        <ul id="WidgetFilter_neighborhood_list" class="list-unstyled" aria-live="polite"></ul>
        <p class="text-muted">
            Only events in the selected neighborhoods will be included.
        </p>
    </div>
</div>
