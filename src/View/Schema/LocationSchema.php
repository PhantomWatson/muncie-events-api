<?php
namespace App\View\Schema;

use App\Model\Entity\Location;
use JsonApi\View\Schema\EntitySchema;
use Neomerx\JsonApi\Contracts\Schema\ContextInterface;

class LocationSchema extends EntitySchema
{
    public function getType(): string
    {
        return 'locations';
    }

    /**
     * Returns the location's ID
     *
     * @param Location $resource Location entity
     * @return string
     */
    public function getId($resource): string
    {
        return (string)$resource->get('id');
    }

    /**
     * Returns the attributes for this entity for API output
     *
     * @param Location $resource Location entity
     * @param ContextInterface $context
     * @return array
     */
    public function getAttributes($resource, ContextInterface $context): iterable
    {
        return [
            'address' => $resource->address,
            'autosuggest' => (bool)$resource->autosuggest,
            'name' => $resource->name,
            'slug' => $resource->slug,
        ];
    }

    /**
     * Returns the relationships that this entity has with any other API-gettable entities
     *
     * @param Location $resource Entity
     * @param ContextInterface $context
     * @return array
     */
    public function getRelationships($resource, ContextInterface $context): iterable
    {
        return [];
    }
}
