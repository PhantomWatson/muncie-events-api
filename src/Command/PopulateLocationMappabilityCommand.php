<?php
namespace App\Command;

use App\Model\Entity\Event;
use App\Model\Entity\Location;
use App\Util\GoogleMaps;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\ResultSet;
use Exception;

/**
 * PopulateLocationMappability command
 */
class PopulateLocationMappabilityCommand extends Command
{
    use LocatorAwareTrait;

    /**
     * The number of consecutive failed checks after which the command gives up, since the problem is probably not
     * specific to those addresses (e.g. an invalid API key or a quota that has been exceeded)
     */
    private const MAX_CONSECUTIVE_FAILURES = 3;

    /**
     * Hook method for defining this command's option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The parser to be defined
     * @return \Cake\Console\ConsoleOptionParser The built parser.
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->setDescription(
                'Populates locations.is_mappable for locations with an address that has not been checked yet'
            )
            ->addOption('limit', [
                'help' => 'Limit the number of locations to process',
                'short' => 'l',
            ]);

        return parent::buildOptionParser($parser);
    }

    /**
     * Checks whether Google Maps recognizes the address of each location whose is_mappable is NULL
     *
     * A location whose check fails is left as NULL, so running this command again retries it.
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int|null
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $locationsTable = $this->fetchTable('Locations');

        // Take care of all virtual and blank-address locations first
        $updatedCount = $locationsTable->updateAll(
            ['is_mappable' => false],
            ['Locations.name' => Event::VIRTUAL_LOCATION]
        );
        $io->out('Updated ' . $updatedCount . ' virtual locations');
        $locationsTable->updateAll(
            ['is_mappable' => false],
            [
                'OR' => [
                    ['Locations.address IS' => null],
                    ['Locations.address' => ''],
                ],
            ]
        );
        $io->out('Updated ' . $updatedCount . ' locations with blank addresses');

        // Now handle non-virtual locations with non-blank addresses
        $query = $locationsTable
            ->find('notVirtual')
            ->where([
                'Locations.is_mappable IS' => null,
                'Locations.address IS NOT' => null,
                'Locations.address !=' => '',
            ])
            ->orderByAsc('Locations.id');
        $limit = $args->getOption('limit');
        if ($limit !== null) {
            $query->limit((int)$limit);
        }
        /** @var ResultSet<int, Location> $locations */
        $locations = $query->all();

        $failures = 0;
        $counts = [true => 0, false => 0];
        foreach ($locations as $location) {
            if ($location->address) {
                try {
                    // Avoid hitting the rate limit
                    sleep(1);

                    $isMappable = GoogleMaps::isAddressMappable($location->address);
                } catch (Exception $e) {
                    $io->err("[-] Could not check '$location->address': " . $e->getMessage());
                    if (++$failures >= self::MAX_CONSECUTIVE_FAILURES) {
                        $io->err('Stopping after ' . self::MAX_CONSECUTIVE_FAILURES . ' failures in a row.');
                        return static::CODE_ERROR;
                    }

                    continue;
                }

                // Since there was a successful check, reset the consecutive-failure count
                $failures = 0;
            } else {
                $isMappable = false;
            }

            // Avoid save() so that locations.modified isn't changed
            $locationsTable->updateAll(['is_mappable' => $isMappable], ['id' => $location->id]);
            $counts[$isMappable]++;
            $io->out(($isMappable ? '[+] Recognized' : '[ ] Not recognized') . ": '$location->address'");
        }

        $io->out("Done. {$counts[true]} recognized, {$counts[false]} not recognized.");

        return static::CODE_SUCCESS;
    }
}
