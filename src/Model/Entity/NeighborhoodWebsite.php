<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * NeighborhoodWebsite Entity
 *
 * A website associated with a neighborhood
 *
 * @property int $id
 * @property int $neighborhood_id
 * @property string|null $name The label to use for links to this website, if it has one
 * @property string $url
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 * @property string $label Virtual: the name if there is one, otherwise the URL
 *
 * @property \App\Model\Entity\Neighborhood|null $neighborhood
 */
class NeighborhoodWebsite extends Entity
{
    protected array $_accessible = [
        'name' => true,
        'neighborhood_id' => true,
        'url' => true,
    ];

    /**
     * Trims the name and converts a blank one to NULL
     *
     * @param string|null $name
     * @return string|null
     */
    protected function _setName(?string $name): ?string
    {
        $name = trim((string)$name);

        return $name === '' ? null : $name;
    }

    /**
     * Trims the URL
     *
     * @param string|null $url
     * @return string
     */
    protected function _setUrl(?string $url): string
    {
        return trim((string)$url);
    }

    protected function _getLabel(): string
    {
        return $this->name ?? $this->url;
    }
}
