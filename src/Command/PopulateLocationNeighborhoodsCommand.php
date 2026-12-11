<?php
namespace App\Command;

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
     * If an address returns a neighborhood name that matches no neighborhood or neighborhood alias, the user is
     * asked whether to skip it, add it as a new neighborhood, or add it as an alias of an existing neighborhood.
     * Skipped names aren't asked about again during the same run.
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
        /** @var array<string, string> $skippedNeighborhoods Neighborhood names, keyed by normalized name */
        $skippedNeighborhoods = [];
        foreach ($locationsToProcess as $location) {
            // Virtual events have no physical address, so skip them without counting them toward the limit
            if ($location->isVirtual()) {
                continue;
            }

            $count++;
            if (isset($limit) && $count > $limit) {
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

            $neighborhood = $neighborhoodsTable
                ->find('byNameOrAlias', name: $neighborhoodName)
                ->first();
            if (!$neighborhood) {
                $searchName = Neighborhood::getSearchName($neighborhoodName);
                if (isset($skippedNeighborhoods[$searchName])) {
                    $io->out("[ ] Skipping unknown neighborhood '$neighborhoodName' for address '$location->address'");
                    continue;
                }

                $neighborhood = $this->resolveUnknownNeighborhood($io, $neighborhoodName, $location->address);
                if (!$neighborhood) {
                    $skippedNeighborhoods[$searchName] = $neighborhoodName;
                    continue;
                }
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

        if ($skippedNeighborhoods) {
            $io->out('');
            $io->out('Unknown neighborhoods skipped:');
            foreach ($skippedNeighborhoods as $skippedNeighborhood) {
                $io->out(" - $skippedNeighborhood");
            }
        }
    }

    /**
     * Asks the user what to do about a neighborhood name that matches no neighborhood or alias
     *
     * Asks again if the chosen action fails.
     *
     * @param ConsoleIo $io The console io
     * @param string $neighborhoodName The unknown neighborhood name
     * @param string $address The address that returned the unknown neighborhood name
     * @return Neighborhood|null The neighborhood that the name now refers to, or NULL if it was skipped
     */
    private function resolveUnknownNeighborhood(ConsoleIo $io, string $neighborhoodName, string $address): ?Neighborhood
    {
        $io->out("[?] Address $address returns an unknown neighborhood: $neighborhoodName");
        $io->out('    (s) Skip it');
        $io->out('    (n) Add it as a new neighborhood');
        $io->out('    (a) Add it as an alias of an existing neighborhood');

        while (true) {
            $choice = strtolower($io->askChoice('What would you like to do?', ['s', 'n', 'a'], 's'));
            if ($choice === 's') {
                return null;
            }

            $neighborhood = $choice === 'n'
                ? $this->addNeighborhood($io, $neighborhoodName)
                : $this->addNeighborhoodAlias($io, $neighborhoodName);
            if ($neighborhood) {
                return $neighborhood;
            }
        }
    }

    /**
     * Creates a neighborhood
     *
     * @param ConsoleIo $io The console io
     * @param string $name Neighborhood name
     * @return Neighborhood|null The new neighborhood, or NULL if it couldn't be saved
     */
    private function addNeighborhood(ConsoleIo $io, string $name): ?Neighborhood
    {
        $neighborhoodsTable = TableRegistry::getTableLocator()->get('Neighborhoods');
        $neighborhood = $neighborhoodsTable->newEntity(['name' => $name]);
        if (!$neighborhoodsTable->save($neighborhood)) {
            $io->err("[-] Failed to add neighborhood '$name'. Errors: " . json_encode($neighborhood->getErrors()));

            return null;
        }

        $io->out("[+] Added neighborhood '$name'");

        return $neighborhood;
    }

    /**
     * Asks which neighborhood a name should be an alias of, and creates the alias
     *
     * @param ConsoleIo $io The console io
     * @param string $name Alias name
     * @return Neighborhood|null The neighborhood that the alias was added to, or NULL if the user cancelled or
     *      the alias couldn't be saved
     */
    private function addNeighborhoodAlias(ConsoleIo $io, string $name): ?Neighborhood
    {
        $neighborhoodsTable = TableRegistry::getTableLocator()->get('Neighborhoods');
        $neighborhoods = $neighborhoodsTable
            ->find()
            ->orderByAsc('name')
            ->all()
            ->indexBy('id');
        if ($neighborhoods->isEmpty()) {
            $io->err('[-] There are no neighborhoods to add an alias to');

            return null;
        }

        $io->out('Neighborhoods:');
        foreach ($neighborhoods as $id => $neighborhood) {
            $io->out("    $id: $neighborhood->name");
        }

        while (true) {
            $id = trim($io->ask("ID of the neighborhood that '$name' is an alias of (leave blank to go back)"));
            if ($id === '') {
                return null;
            }

            $neighborhood = ctype_digit($id) ? $neighborhoods->toArray()[(int)$id] ?? null : null;
            if ($neighborhood) {
                break;
            }
            $io->err("[-] '$id' is not one of the neighborhood IDs listed above");
        }

        $aliasesTable = TableRegistry::getTableLocator()->get('NeighborhoodAliases');
        $alias = $aliasesTable->newEntity(['name' => $name, 'neighborhood_id' => $neighborhood->id]);
        if (!$aliasesTable->save($alias)) {
            $io->err("[-] Failed to add alias '$name'. Errors: " . json_encode($alias->getErrors()));

            return null;
        }

        $io->out("[+] Added alias '$name' to neighborhood '$neighborhood->name'");

        return $neighborhood;
    }
}
