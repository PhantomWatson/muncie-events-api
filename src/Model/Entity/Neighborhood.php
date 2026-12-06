<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Neighborhood Entity
 *
 * @property int $id
 * @property string $name
 * @property string $search_name A normalized name used to match an API-returned neighborhood name to a neighborhood
 * @property string $slug
 *
 * @property \App\Model\Entity\Location[] $locations
 */
class Neighborhood extends Entity
{
    protected array $_accessible = [
        'name' => true,
        'search_name' => true,
        'slug' => true,
        'locations' => true,
    ];

    /**
     * Automatically sets search_name and slug
     *
     * @param string $name
     * @return string
     */
    protected function _setName(string $name): string
    {
        $this->search_name = preg_replace('/[^a-z]/', '', mb_strtolower($name));
        $this->slug = Event::getLocationSlug($name);
        return $name;
    }
}
