<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * NeighborhoodAlias Entity
 *
 * An alternate name for a neighborhood
 *
 * @property int $id
 * @property string $name
 * @property string $search_name A normalized name used to match an alternate neighborhood name to a neighborhood
 * @property int $neighborhood_id
 *
 * @property \App\Model\Entity\Neighborhood|null $neighborhood
 */
class NeighborhoodAlias extends Entity
{
    protected array $_accessible = [
        'name' => true,
        'neighborhood_id' => true,
    ];

    /**
     * Automatically sets search_name
     *
     * @param string $name
     * @return string
     */
    protected function _setName(string $name): string
    {
        $this->search_name = Neighborhood::getSearchName($name);

        return $name;
    }
}
