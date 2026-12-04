<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * LocationsTag Entity
 *
 * @property int $id
 * @property int $location_id
 * @property int $tag_id
 */
class LocationsTag extends Entity
{
    protected array $_accessible = [
        'location_id' => true,
        'tag_id' => true,
    ];
}
