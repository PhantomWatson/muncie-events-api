<?php
namespace App\Model\Entity;

use App\Model\Table\TagsTable;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Cake\I18n\Date;
use Cake\I18n\Time;
use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;
use Cake\View\Helper\TextHelper;
use Cake\View\View;
use DateTime;
use Sabre\VObject;
use function Cake\Core\h;

/**
 * Event Entity
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property string $location Deprecated, use $associated_location
 * @property string $location_details
 * @property string $location_slug Deprecated, use $associated_location
 * @property string $address Deprecated, use $associated_location
 * @property string $virtual_url URL of a virtual event, otherwise blank
 * @property int|null $user_id
 * @property int $category_id
 * @property int|null $series_id
 * @property \Cake\I18n\Date|null $date
 * @property \Cake\I18n\Time $time_start
 * @property \Cake\I18n\Time|null $time_end
 * @property string $age_restriction
 * @property string $cost
 * @property string $source
 * @property string $source_linked
 * @property bool $published
 * @property int|null $approved_by
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string $location_address The location's address, or a virtual event's URL
 * @property string $location_medium 'physical' or 'virtual'
 * @property string $location_name
 * @property string $description_plaintext
 * @property string|null $description_autolinked
 * @property string $ical_time_start
 * @property string $ical_time_end
 * @property string|null $start_datetime_iso8601
 * @property string|null $end_datetime_iso8601
 * @property string $google_cal_time_start
 * @property string $google_cal_time_end
 * @property \Cake\I18n\DateTime $created_local
 * @property \Cake\I18n\DateTime $modified_local
 * @property int|null $location_id
 *
 * @property \App\Model\Entity\Location|null $associated_location
 * @property \App\Model\Entity\User|null $user
 * @property \App\Model\Entity\Category $category
 * @property \App\Model\Entity\EventSeries|null $event_series
 * @property \App\Model\Entity\Image[] $images
 * @property \App\Model\Entity\Tag[] $tags
 */
class Event extends Entity
{
    const TIMEZONE = 'America/Indiana/Indianapolis';
    const VIRTUAL_LOCATION = 'Virtual Event';
    const VIRTUAL_LOCATION_SLUG = 'virtual-event';

    /**
     * Matches the opening tag of an anchor element, e.g. '<a href="/">'
     *
     * @var string
     */
    private const string ANCHOR_OPENING_TAG_PATTERN = <<<'REGEX'
        ~
        <a \b               # "<a", but not "<abbr", etc.
        (?:
            [^>"']          # any character other than a quote or the end of the tag
            | "[^"]*"       # a double-quoted attribute value (which may contain ">")
            | '[^']*'       # a single-quoted attribute value (which may contain ">")
        )*
        >
        ~ix
        REGEX;

    /**
     * Matches a rel attribute (including the whitespace before it) and captures its value in one of three groups,
     * depending on how it was quoted
     *
     * @var string
     */
    private const string REL_ATTRIBUTE_PATTERN = <<<'REGEX'
        ~
        \s rel \s* = \s*
        (?:
            " (?<double>[^"]*) "
            | ' (?<single>[^']*) '
            | (?<bare>[^\s>"']+)
        )
        ~ix
        REGEX;

    /**
     * Matches the end of an opening tag: '>' or '/>', along with any whitespace before it
     *
     * @var string
     */
    private const string TAG_ENDING_PATTERN = '~\s*/?>$~';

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
        'title' => true,
        'description' => true,
        'location_details' => true,
        'user_id' => true,
        'category_id' => true,
        'series_id' => true,
        'date' => true,
        'time_start' => true,
        'time_end' => true,
        'age_restriction' => true,
        'cost' => true,
        'source' => true,
        'published' => true,
        'approved_by' => true,
        'created' => true,
        'modified' => true,
        'user' => true,
        'category' => true,
        'event_series' => true,
        'images' => true,
        'tags' => true,
        'associated_location' => true,
        'location_id' => true,
        'virtual_url' => true,
    ];

    /**
     * Fields that API users are not allowed to directly update
     *
     * @var array
     */
    public $updateProtectedFields = [
        'published',
        'approved_by',
        'created',
        'modified',
        'user_id',
        'series_id',
        'user',
        'category',
        'event_series',
        'tags',
    ];

    /**
     * Takes an array of image data and sets proper join data for the next save operation
     *
     * @param array $imagesData Array of ['id' => $imageId, 'caption' => ...] or [$imageId => $caption] arrays
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function setImageJoinData($imagesData)
    {
        $this->images = [];
        $imagesTable = TableRegistry::getTableLocator()->get('Images');
        $weight = 1;
        foreach ($imagesData as $key => $value) {
            if (is_array($value)) {
                $imageId = $value['id'];
                $caption = $value['caption'] ?? '';
            } else {
                $imageId = $key;
                $caption = $value;
            }

            try {
                $image = $imagesTable->get($imageId);
            } catch (RecordNotFoundException $e) {
                throw new BadRequestException("Invalid image ID selected (#$imageId)");
            }

            $image->_joinData = new Entity([
                'weight' => $weight,
                'caption' => $caption,
            ]);
            $this->images[] = $image;
            $weight++;
        }
    }

    /**
     * Returns a DateTime object combining $date with the hours and minutes of $localTime, with the correct
     * UTC offset for the event's timezone
     *
     * Example: Events taking place at 10am in Indiana are stored as "10:00:00", a time-only value with no date
     * or timezone info, which may be assumed incorrectly to be today's date and/or UTC. This method returns an
     * object with the correct timezone offset, time, and date
     *
     * @param \Cake\I18n\Date $date Date object
     * @param \Cake\I18n\Time|null $localTime Time object
     * @return \Cake\I18n\DateTime|null
     */
    private static function getCorrectedTime(Date $date, ?Time $localTime): ?\Cake\I18n\DateTime
    {
        if (!$localTime) {
            return null;
        }

        return new \Cake\I18n\DateTime()
            ->setTimezone(self::TIMEZONE)
            ->setDate($date->year, $date->month, $date->day)
            ->setTime($localTime->getHours(), $localTime->getMinutes());
    }

    /**
     * Returns start time in format expected by iCal
     *
     * Note that this is expected to be in local time, with timezone info specified separately from this return value
     *
     * @return string
     * @see \App\Model\Entity\Event::$ical_time_start
     */
    protected function _getIcalTimeStart()
    {
        return self::getCorrectedTime($this->date, $this->time_start)->format('Ymd\THis');
    }

    /**
     * Returns end time in format expected by iCal
     *
     * Note that this is expected to be in local time, with timezone info specified separately from this return value
     *
     * @return string
     * @see \App\Model\Entity\Event::$ical_time_end
     */
    protected function _getIcalTimeEnd()
    {
        return self::getCorrectedTime($this->date, $this->time_end)?->format('Ymd\THis');
    }

    /**
     * Returns this event's start date/time in ISO 8601 format with UTC offset, for use in
     * schema.org/JSON-LD structured data
     *
     * @return string|null
     * @see \App\Model\Entity\Event::$start_datetime_iso8601
     */
    protected function _getStartDatetimeIso8601()
    {
        return self::getCorrectedTime($this->date, $this->time_start)?->format(DATE_ATOM);
    }

    /**
     * Returns this event's end date/time in ISO 8601 format with UTC offset, or NULL if no end
     * time is set, for use in schema.org/JSON-LD structured data
     *
     * @return string|null
     * @see \App\Model\Entity\Event::$end_datetime_iso8601
     */
    protected function _getEndDatetimeIso8601()
    {
        return self::getCorrectedTime($this->date, $this->time_end)?->format(DATE_ATOM);
    }

    /**
     * Sets the event to approved if $user (the user submitting the form) is an administrator
     *
     * @param User|null $user The user submitting the form (not necessarily the original event author)
     * @return void
     * @throws InternalErrorException
     */
    public function autoApprove(User|null $user): void
    {
        if (!$user?->role || $user->role != User::ROLE_ADMIN) {
            return;
        }

        if (!$user->id) {
            throw new InternalErrorException('Cannot approve event. Administrator ID unknown.');
        }

        $this->approved_by = $user->id;
    }

    /**
     * Sets the event to published if the user submitting the form qualifies
     *
     * @param array|User|null $user The user submitting the form (not necessarily the original event author)
     * @return void
     * @throws InternalErrorException
     */
    public function autoPublish($user)
    {
        $this->published = $this->userIsAutoPublishable($user);
    }

    /**
     * Returns TRUE if the specified user should have their events automatically published
     *
     * @param array|User|null $user Array of user record info, empty for anonymous users
     * @return bool
     */
    public function userIsAutoPublishable($user)
    {
        if (!$user) {
            return false;
        }

        if (!is_array($user)) {
            $user = $user->toArray();
        }
        if (!isset($user['id'])) {
            return false;
        }

        if (isset($user['role']) && $user['role'] == User::ROLE_ADMIN) {
            return true;
        }

        // Users who have submitted events that were published by admins have all subsequent events auto-published
        return $this->userHasPublished($user['id']);
    }

    /**
     * Returns TRUE if the user with the specified ID has any associated published events
     *
     * @param int $userId User ID
     * @return bool
     */
    private function userHasPublished($userId)
    {
        $eventsTable = TableRegistry::getTableLocator()->get('Events');

        return $eventsTable->exists([
            'published' => true,
            'user_id' => $userId,
        ]);
    }

    /**
     * Adds tag entities to this event entity, creating new records if necessary
     *
     * @param int[] $tagIds An array of tag IDs
     * @param string|string[] $tagNames An array of tag names or a comma-delimited string
     * @return void
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function processTags($tagIds, $tagNames)
    {
        $tagsTable = TableRegistry::getTableLocator()->get('Tags');
        $this->tags = $this->tags ?? [];
        foreach ($tagIds as $tagId) {
            try {
                $this->tags[] = $tagsTable->get($tagId);
            } catch (RecordNotFoundException $e) {
                throw new BadRequestException('Invalid tag ID selected (#' . $tagId . ')');
            }
        }

        if (!is_array($tagNames)) {
            $tagNames = explode(',', $tagNames);
        }
        $tagNames = array_map('trim', $tagNames);
        $tagNames = array_map('mb_strtolower', $tagNames);
        $tagNames = array_unique($tagNames);

        foreach ($tagNames as $tagName) {
            if ($tagName == '') {
                continue;
            }

            /** @var Tag $existingTag */
            $existingTag = $tagsTable->find()
                ->where(['name' => $tagName])
                ->first();

            // Tag already exists
            if ($existingTag) {
                if ($existingTag->selectable) {
                    $this->tags[] = $existingTag;
                }

                continue;
            }

            // Tag should be created
            $newTag = $tagsTable->newEntity([
                'name' => $tagName,
                'user_id' => $this->user_id,
                'parent_id' => TagsTable::UNLISTED_GROUP_ID,
                'listed' => false,
                'selectable' => true,
            ]);
            if (!$tagsTable->save($newTag)) {
                throw new BadRequestException('There was an error adding the tag ' . $tagName);
            }
            $this->tags[] = $newTag;
        }

        // Remove duplicates
        $tagIds = [];
        foreach ($this->tags as $k => $tag) {
            if (in_array($tag->id, $tagIds)) {
                unset($this->tags[$k]);
                continue;
            }

            $tagIds[] = $tag->id;
        }
    }

    /**
     * Associates this event with a location
     *
     * @param \App\Model\Entity\Location $location Location
     * @param string $virtualUrl URL of the event, which is only kept if the location is virtual
     * @return void
     */
    public function setAssociatedLocation(Location $location, string $virtualUrl = ''): void
    {
        $this->location_id = $location->id;
        $this->virtual_url = $location->isVirtual() ? trim($virtualUrl) : '';
        $this->associated_location = $location;

        // Saving an event must never also save its location
        $this->setDirty('associated_location', false);
    }

    /**
     * Sets the location_slug property according to the value of the location property
     *
     * @return void
     */
    public function setLocationSlug()
    {
        $this->location_slug = self::getLocationSlug($this->location);
    }

    public static function getLocationSlug(string $locationName): string
    {
        $slug = str_replace('\'', '', $locationName);
        $slug = mb_strtolower($slug);
        return Text::slug($slug);
    }

    /**
     * A virtual field that returns this event's URL if it's virtual, or otherwise its location's address
     *
     * Requires the AssociatedLocations association to be contained
     *
     * @return string
     * @see \App\Model\Entity\Event::$location_address
     */
    protected function _getLocationAddress(): string
    {
        if ($this->associated_location?->isVirtual()) {
            return $this->virtual_url;
        }

        return (string)$this->associated_location?->address;
    }

    /**
     * A virtual field that returns 'virtual' or 'physical' depending on whether this event's location is virtual
     *
     * Requires the AssociatedLocations association to be contained
     *
     * @return string
     * @see \App\Model\Entity\Event::$location_medium
     */
    protected function _getLocationMedium()
    {
        return $this->associated_location?->isVirtual() ? 'virtual' : 'physical';
    }

    /**
     * A virtual field that returns the name of this event's location
     *
     * Requires the AssociatedLocations association to be contained
     *
     * @return string
     * @see \App\Model\Entity\Event::$location_name
     */
    protected function _getLocationName(): string
    {
        return (string)$this->associated_location?->name;
    }

    /**
     * A virtual field that returns this event's description in plain text, with HTML removed
     *
     * @return string
     * @see \App\Model\Entity\Event::$description_plaintext
     */
    protected function _getDescriptionPlaintext()
    {
        $plaintext = $this->description;
        $plaintext = str_replace(['<br>', '<br />'], "\n", $plaintext);
        $plaintext = str_replace('</p>', "\n\n", $plaintext);
        $plaintext = strip_tags($plaintext);

        return trim($plaintext);
    }

    /**
     * A virtual field that returns this event's description with plain URLs and email addresses converted to links
     *
     * Email addresses are linked via {@see \Cake\View\Helper\TextHelper::autoLinkEmails()}. URLs are linked by
     * {@see \App\Model\Entity\Event::autoLinkBoundedUrls()}, which behaves like
     * {@see \Cake\View\Helper\TextHelper::autoLinkUrls()} but only links a URL when it is set off from the
     * surrounding content by whitespace or a string boundary. That restriction keeps a manually-created link
     * whose href contains a second URL-like substring, e.g.
     * "https://urldefense.com/v3/__https:/www.thefiercemusic.com/the-songwriter-sessions/february-2026__;!!NHHyjs",
     * from having that substring ("www.thefiercemusic.com/...") wrapped in a nested anchor tag, which would
     * produce invalid HTML.
     *
     * @return string|null
     * @see \App\Model\Entity\Event::$description_autolinked
     */
    protected function _getDescriptionAutolinked(): ?string
    {
        if ($this->description === null || $this->description === '') {
            return $this->description;
        }

        $linked = self::autoLinkBoundedUrls($this->description);

        $linked = new TextHelper(new View())->autoLinkEmails($linked, ['escape' => false]);

        return self::qualifyUserGeneratedLinks($linked);
    }

    /**
     * A virtual field that returns this event's source with the text escaped and URLs and email addresses converted to
     * links that are qualified with rel="nofollow noopener ugc"
     *
     * @return string
     * @see \App\Model\Entity\Event::$source_linked
     */
    protected function _getSourceLinked(): string
    {
        if (empty(trim($this->source))) {
            return '';
        }

        $linked = new TextHelper(new View())->autoLink($this->source);

        return self::qualifyUserGeneratedLinks($linked);
    }

    /**
     * Adds rel="nofollow noopener ugc" to every anchor tag in $html, preserving any other rel values already present
     *
     * Links in event descriptions are user-generated, so they are qualified to discourage link spam and to prevent
     * the linked page from accessing window.opener.
     *
     * @param string $html HTML that may contain anchor tags
     * @return string
     */
    private static function qualifyUserGeneratedLinks(string $html): string
    {
        return (string)preg_replace_callback(
            self::ANCHOR_OPENING_TAG_PATTERN,
            fn (array $matches) => self::addRelValues($matches[0], ['nofollow', 'noopener', 'ugc']),
            $html,
        );
    }

    /**
     * Returns an anchor's opening tag with $newRels merged into its rel attribute (which is created if missing)
     *
     * @param string $openingTag An opening anchor tag, e.g. '<a href="/" rel="external">'
     * @param string[] $newRels Values to add to the tag's rel attribute
     * @return string
     */
    private static function addRelValues(string $openingTag, array $newRels): string
    {
        // Strip out the existing rel attribute (if any), remembering its values
        $oldRels = [];
        $openingTag = (string)preg_replace_callback(
            self::REL_ATTRIBUTE_PATTERN,
            function (array $matches) use (&$oldRels) {
                $value = ($matches['double'] ?? '') . ($matches['single'] ?? '') . ($matches['bare'] ?? '');
                $oldRels = array_merge($oldRels, preg_split('/\s+/', strtolower(trim($value))));

                return '';
            },
            $openingTag,
        );

        $rels = array_unique(array_filter(array_merge($oldRels, $newRels)));
        sort($rels);

        // Re-add the merged rel attribute just before the tag's closing '>' or '/>'
        return (string)preg_replace(
            self::TAG_ENDING_PATTERN,
            sprintf(' rel="%s"$0', implode(' ', $rels)),
            $openingTag,
            1,
        );
    }

    /**
     * Wraps bare URLs in $text in anchor tags
     *
     * This is equivalent to {@see \Cake\View\Helper\TextHelper::autoLinkUrls()} except that a URL is only linked
     * when the character immediately before and after it is whitespace or a string boundary, so URL-like
     * substrings embedded in a larger token (such as inside the href of an existing link) are left alone.
     *
     * @param string $text Text that may contain URLs and existing HTML markup
     * @return string
     */
    private static function autoLinkBoundedUrls(string $text): string
    {
        $pattern = '#(?<!\S)(' .
            '(?:https?|ftp|nntp)://[\p{L}0-9.\-_:]+' .
            '(?:[/?][\p{L}0-9.\-_:/?=&>\[\]()\#@+~!;,%]+[^-_:?>\[(@+~!;<,.%\s])?' .
            '|' .
            'www\.[^\s%<]+[^\s<%,.](?<!\))' .
            ')(?!\S)#iu';

        return (string)preg_replace_callback(
            $pattern,
            function (array $matches) {
                $label = $matches[1];
                $url = preg_match('#^[a-z]+://#i', $label) ? $label : 'http://' . $label;

                return sprintf('<a href="%s">%s</a>', h($url), h($label));
            },
            $text,
        );
    }

    /**
     * Adds to $vcalendar a VTIMEZONE component for a Olson timezone identifier with daylight transitions covering the
     * given date range.
     *
     * Adapted from https://gist.github.com/thomascube/47ff7d530244c669825736b10877a200
     *
     * @param \Sabre\VObject\Component\VCalendar $vcalendar
     * @param string $tzid Timezone ID as used in PHP's Date functions
     * @param integer $from Unix timestamp with first date/time in this timezone
     * @param integer $to Unix timestap with last date/time in this timezone
     * @return \Sabre\VObject\Component\VCalendar|false VCalendar or false if no timezone information is available
     * @throws \Exception
     */
    public static function addVtimezone($vcalendar, $tzid, $from = 0, $to = 0)
    {
        if (!$from) $from = time();
        if (!$to)   $to = $from;

        try {
            $tz = new \DateTimeZone($tzid);
        }
        catch (\Exception $e) {
            return false;
        }

        // get all transitions for one year back/ahead
        $year = 86400 * 360;
        $transitions = $tz->getTransitions($from - $year, $to + $year);

        $vt = $vcalendar->createComponent('VTIMEZONE');

        /* The timezone name must be in all caps because $vcalendar->add('VEVENT', $vEvent) appears to strtoupper all
         * keys in the $vEvent array, which includes the TZID value */
        $vt->TZID = strtoupper($tz->getName());

        $std = null; $dst = null;
        foreach ($transitions as $i => $trans) {
            $cmp = null;

            // skip the first entry...
            if ($i == 0) {
                // ... but remember the offset for the next TZOFFSETFROM value
                $tzfrom = $trans['offset'] / 3600;
                continue;
            }

            // daylight saving time definition
            if ($trans['isdst']) {
                $t_dst = $trans['ts'];
                $dst = $vcalendar->createComponent('DAYLIGHT');
                $cmp = $dst;
            }
            // standard time definition
            else {
                $t_std = $trans['ts'];
                $std = $vcalendar->createComponent('STANDARD');
                $cmp = $std;
            }

            if ($cmp) {
                $dt = new DateTime($trans['time']);
                $offset = $trans['offset'] / 3600;

                $cmp->DTSTART = $dt->format('Ymd\THis') . 'Z';
                $cmp->TZOFFSETFROM = sprintf('%s%02d%02d', $tzfrom >= 0 ? '+' : '-', abs(floor($tzfrom)), ($tzfrom - floor($tzfrom)) * 60);
                $cmp->TZOFFSETTO   = sprintf('%s%02d%02d', $offset >= 0 ? '+' : '-', abs(floor($offset)), ($offset - floor($offset)) * 60);

                // add abbreviated timezone name if available
                if (!empty($trans['abbr'])) {
                    $cmp->TZNAME = $trans['abbr'];
                }

                $tzfrom = $offset;
                $vt->add($cmp);
            }

            // we covered the entire date range
            if ($std && $dst && min($t_std, $t_dst) < $from && max($t_std, $t_dst) > $to) {
                break;
            }
        }

        // add X-MICROSOFT-CDO-TZID if available
        $microsoftExchangeMap = array_flip(VObject\TimeZoneUtil::$microsoftExchangeMap);
        if (array_key_exists($tz->getName(), $microsoftExchangeMap)) {
            $vt->add('X-MICROSOFT-CDO-TZID', $microsoftExchangeMap[$tz->getName()]);
        }

        $vcalendar->add($vt);

        return $vcalendar;
    }

    /**
     * @return string
     * @see \App\Model\Entity\Event::$google_cal_time_start
     */
    protected function _getGoogleCalTimeStart()
    {
        return self::getCorrectedTime($this->date, $this->time_start)->format('Ymd\THis');
    }

    /**
     * @return string
     * @see \App\Model\Entity\Event::$google_cal_time_end
     */
    protected function _getGoogleCalTimeEnd()
    {
        $time = $this->time_end ?: $this->time_start;

        return self::getCorrectedTime($this->date, $time)->format('Ymd\THis');
    }

    /**
     * Returns the created time in the local timezone
     *
     * @return \Cake\I18n\DateTime
     * @see \App\Model\Entity\Event::$created_local
     */
    protected function _getCreatedLocal()
    {
        return (clone $this->created)->setTimezone(self::TIMEZONE);
    }

    /**
     * Returns the modified time in the local timezone
     *
     * @return \Cake\I18n\DateTime
     * @see \App\Model\Entity\Event::$modified_local
     */
    protected function _getModifiedLocal()
    {
        return (clone $this->modified)->setTimezone(self::TIMEZONE);
    }
}
