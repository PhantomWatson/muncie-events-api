<?php
namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MailingListNeighborhood Entity
 *
 * Joins a mailing list subscription to a neighborhood that it filters events by
 *
 * @property int $id
 * @property int $mailing_list_id
 * @property int $neighborhood_id
 *
 * @property \App\Model\Entity\MailingList|null $mailing_list
 * @property \App\Model\Entity\Neighborhood|null $neighborhood
 */
class MailingListNeighborhood extends Entity
{
    protected array $_accessible = [
        'mailing_list_id' => true,
        'neighborhood_id' => true,
    ];
}
