<?php
namespace App\Command;

use App\Model\Entity\Location;
use App\Model\Entity\Neighborhood;
use App\Util\GoogleMaps;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\TableRegistry;

/**
 * PopulateLocationNeighborhoods command
 *
 * @property ConsoleIo $io
 */
class PopulateLocationNeighborhoodsCommand extends Command
{

    /**
     * Hook method for defining this command's option parser.
     *
     * @see https://book.cakephp.org/3.0/en/console-and-shells/commands.html#defining-arguments-and-options
     *
     * @param ConsoleOptionParser $parser The parser to be defined
     * @return ConsoleOptionParser The built parser.
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->addOption('limit', [
            'short' => 'l',
            'help' => 'Limit the number of locations to process'
        ]);

        return parent::buildOptionParser($parser);
    }

    /**
     * Populates locations.neighborhood_id based on the neighborhood of the location's address
     *
     * @param Arguments $args The command arguments.
     * @param ConsoleIo $io The console io
     * @return void
     */
    public function execute(Arguments $args, ConsoleIo $io): void
    {
        $locationsTable = TableRegistry::getTableLocator()->get('Locations');
        $locationsToProcess = $locationsTable
            ->find()
            ->where([
                'neighborhood_id IS' => null,
                'address IS NOT' => null,
                'address !=' => '',
            ])
            ->all();

        $neighborhoodsTable = TableRegistry::getTableLocator()->get('Neighborhoods');
        $limit = $args->getOption('limit');
        $count = 0;
        $unknownNeighborhoods = [];
        foreach ($locationsToProcess as $location) {
            $count++;
            if ($count > $limit) {
                $io->out("Limit of $limit reached.");
                break;
            }

            // Avoid hitting the rate limit
            sleep(1);

            $neighborhoodName = GoogleMaps::getNeighborhoodFromAddress($location->address);
            if (!$neighborhoodName) {
                $io->out("[ ] No neighborhood returned for address '$location->address'");
                continue;
            }

            $searchName = Neighborhood::getSearchName($neighborhoodName);
            $neighborhood = $neighborhoodsTable
                ->find()
                ->where([
                    'search_name' => $searchName,
                ])
                ->first();
            if (!$neighborhood) {
                $io->out("[ ] Address $location->address returns an unknown neighborhood: $neighborhoodName");
                $unknownNeighborhoods[] = $neighborhoodName;
                continue;
            }

            $location->neighborhood_id = $neighborhood->id;
            if ($locationsTable->save($location)) {
                $io->out("[+] Assigned location '$location->name' to neighborhood '$neighborhood->name'");
            } else {
                $io->err("[-] Failed to update location '$location->name' with neighborhood '$neighborhood->name'");
                $io->err("Errors: " . json_encode($location->getErrors()));
            }
        }
        $io->out('Done');

        if ($unknownNeighborhoods) {
            $io->out('');
            $io->out('Unknown neighborhoods encountered:');
            foreach (array_unique($unknownNeighborhoods) as $unknownNeighborhood) {
                $io->out(" - $unknownNeighborhood");
            }
        }
    }
}
