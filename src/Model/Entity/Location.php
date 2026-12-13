<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Location Entity
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $address
 * @property bool|null $is_mappable Whether Google Maps recognizes the address, or NULL if unchecked or blank
 * @property int|null $neighborhood_id
 * @property bool $autosuggest
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 *
 * @property \App\Model\Entity\Neighborhood|null $neighborhood
 * @property int|null $event_count Only set when selected by a query
 * @property \Cake\I18n\Date|null $latest_event_date Only set when selected by a query
 */
class Location extends Entity
{
    protected array $_accessible = [
        'name' => true,
        'slug' => true,
        'address' => true,
        'neighborhood_id' => true,
        'autosuggest' => true,
        'created' => true,
        'modified' => true,
        'neighborhood' => true,
    ];

    /**
     * Returns TRUE if this is a location for virtual events, which each have their own URL instead of an address
     *
     * @return bool
     */
    public function isVirtual(): bool
    {
        return strcasecmp($this->name, Event::VIRTUAL_LOCATION) === 0;
    }

    /**
     * Automatically sets slug
     *
     * @param string $name
     * @return string
     */
    protected function _setName(string $name): string
    {
        $this->slug = Event::getLocationSlug($name);
        return $name;
    }
}
