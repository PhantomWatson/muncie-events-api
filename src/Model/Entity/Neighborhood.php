<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\Routing\Router;

/**
 * Neighborhood Entity
 *
 * @property int $id
 * @property string $name
 * @property string $search_name A normalized name used to match an API-returned neighborhood name to a neighborhood
 * @property string $slug
 * @property string|null $url The URL of this neighborhood's own website, if it has one
 * @property string $view_url Virtual: the URL of this neighborhood's page on this site
 *
 * @property \App\Model\Entity\Location[] $locations
 * @property \App\Model\Entity\NeighborhoodAlias[] $neighborhood_aliases
 */
class Neighborhood extends Entity
{
    protected array $_accessible = [
        'name' => true,
        'search_name' => true,
        'slug' => true,
        'url' => true,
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
        $this->search_name = self::getSearchName($name);
        $this->slug = Event::getLocationSlug($name);
        return $name;
    }

    /**
     * Trims the URL and converts a blank one to NULL
     *
     * @param string|null $url
     * @return string|null
     */
    protected function _setUrl(?string $url): ?string
    {
        $url = trim((string)$url);

        return $url === '' ? null : $url;
    }

    public static function getSearchName(string $name): string
    {
        return preg_replace('/[^a-z]/', '', mb_strtolower($name));
    }

    protected function _getViewUrl(): string
    {
        return Router::url(
            [
                'prefix' => false,
                'plugin' => false,
                'controller' => 'Neighborhoods',
                'action' => 'view',
                'slug' => $this->slug,
            ]
        );
    }
}
