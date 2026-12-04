<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Location Entity
 *
 * @property int $id
 * @property string $name
 *
 * @property \App\Model\Entity\Tag[] $tags
 */
class Location extends Entity
{
    protected array $_accessible = [
        'name' => true,
    ];
}
