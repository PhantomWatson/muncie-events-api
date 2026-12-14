<?php
namespace App\Model\Entity;

use Cake\I18n\FrozenTime;
use Cake\ORM\Entity;
use Cake\Utility\Security;

/**
 * MailingList Entity
 *
 * @property int $id
 * @property string $email
 * @property bool $all_categories
 * @property bool $weekly
 * @property bool $daily_sun
 * @property bool $daily_mon
 * @property bool $daily_tue
 * @property bool $daily_wed
 * @property bool $daily_thu
 * @property bool $daily_fri
 * @property bool $daily_sat
 * @property bool $new_subscriber
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \Cake\I18n\DateTime|null $processed_daily
 * @property \Cake\I18n\DateTime|null $processed_weekly
 * @property string $hash
 * @property bool $enabled
 *
 * @property \App\Model\Entity\User[] $users
 * @property \App\Model\Entity\Category[] $categories
 * @property \App\Model\Entity\Neighborhood[] $neighborhoods
 */
class MailingList extends Entity
{

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array
     */
    protected array $_accessible = [
        'email' => true,
        'all_categories' => true,
        'weekly' => true,
        'daily_sun' => true,
        'daily_mon' => true,
        'daily_tue' => true,
        'daily_wed' => true,
        'daily_thu' => true,
        'daily_fri' => true,
        'daily_sat' => true,
        'new_subscriber' => true,
        'created' => true,
        'modified' => true,
        'processed_daily' => true,
        'processed_weekly' => true,
        'users' => true,
        'categories' => true,
        'neighborhoods' => true,
    ];

    /**
     * A virtual field that returns the salted hash of this mailing list subscription's ID
     *
     * Used to provide subscribers with links to control their subscription that can't be altered to iterate through
     * other user IDs
     *
     * @return string
     * @see \App\Model\Entity\MailingList::$hash
     */
    protected function _getHash()
    {
        return Security::hash($this->id, null, true);
    }

    /**
     * Automatically trims and lowercases email
     *
     * @param string $email Email address
     * @return bool|string
     * @see \App\Model\Entity\MailingList::$email
     */
    protected function _setEmail($email)
    {
        $email = trim($email);
        $email = mb_strtolower($email);

        return $email;
    }
}
