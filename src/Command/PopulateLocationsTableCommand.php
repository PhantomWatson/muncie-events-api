<?php
namespace App\Command;

use App\Model\Entity\Location;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\TableRegistry;

/**
 * PopulateLocationsTable command
 *
 * @property ConsoleIo $io
 */
class PopulateLocationsTableCommand extends Command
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
        return parent::buildOptionParser($parser);
    }

    /**
     * Creates a Location record for each unique location name in the events table and updates events.location_id
     *
     * @param Arguments $args The command arguments.
     * @param ConsoleIo $io The console io
     * @return void
     */
    public function execute(Arguments $args, ConsoleIo $io): void
    {
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $locationsTable = TableRegistry::getTableLocator()->get('Locations');

        // First, trim all the location names in the events table
        $trimmableLocationNames = $eventsTable
            ->find()
            ->select(['location'])
            ->where([
                'OR' => [
                    ['location LIKE' => ' %'],
                    ['location LIKE' => '% '],
                ],
            ])
            ->distinct(['location'])
            ->all();
        foreach ($trimmableLocationNames as $event) {
            $trimmedLocation = trim($event->location);
            $io->out("Trimming location name '$event->location' to '$trimmedLocation'");
            $rowCount = $eventsTable->updateAll(
                ['location' => $trimmedLocation],
                ['location' => $event->location]
            );
            if ($rowCount === 0) {
                throw new \RuntimeException("No events updated for location '$event->location'.");
            }
        }

        // Next, trim all of the addresses in the events table
        $trimmableAddresses = $eventsTable
            ->find()
            ->select(['address'])
            ->where([
                'OR' => [
                    ['address LIKE' => ' %'],
                    ['address LIKE' => '% '],
                ],
            ])
            ->distinct(['address'])
            ->all();
        foreach ($trimmableAddresses as $event) {
            $trimmedAddress = trim($event->address);
            $io->out("Trimming address '$event->address' to '$trimmedAddress'");
            $rowCount = $eventsTable->updateAll(
                ['address' => $trimmedAddress],
                ['address' => $event->address]
            );
            if ($rowCount === 0) {
                throw new \RuntimeException("No events updated for address '$event->address'.");
            }
        }

        $unprocessedLocations = $eventsTable
            ->find()
            ->select(['location', 'address'])
            ->where(['location_id IS' => null])
            ->distinct(['location', 'address'])
            ->all();
        if (!$unprocessedLocations->isEmpty()) {
            $io->out('Processing ' . $unprocessedLocations->count() . ' unique locations...');

            /** @var array<string, int> $knownLocations */
            $knownLocations = [];
            foreach ($unprocessedLocations as $event) {
                // Skip blank names
                if (!$event->location) {
                    continue;
                }

                // Assign an already-fetched location
                $locationKey = $event->location . $event->address;
                if ($knownLocations[$locationKey] ?? false) {
                    $this->updateMatchingEvents($io, $event->location, $event->address, $knownLocations[$locationKey]);
                    continue;
                }

                // Assign a newly-fetched existing location
                $conditions = ['name' => $event->location];
                if ($event->address) {
                    $conditions['address'] = $event->address;
                } else {
                    $conditions['OR'] = [
                        ['address IS' => null],
                        ['address' => '']
                    ];
                }
                $existingLocation = $locationsTable
                    ->find()
                    ->where($conditions)
                    ->first();
                if ($existingLocation) {
                    $this->updateMatchingEvents($io, $event->location, $event->address, $existingLocation->id);
                    $knownLocations[$locationKey] = $existingLocation->id;
                    continue;
                }

                // Create new location
                $newLocation = $locationsTable->newEntity([
                    'name' => $event->location,
                    'address' => $event->address
                ]);
                if (!$locationsTable->save($newLocation)) {
                    $io->err("Error creating location for $event->location - $event->address. Details:");
                    $io->out(print_r($newLocation->getErrors(), true));
                    $this->abort();
                }
                $knownLocations[$locationKey] = $newLocation->id;

                // Assign the new location
                $this->updateMatchingEvents($io, $event->location, $event->address, $newLocation->id);
            }
        }

        // Collapse locations without addresses into locations with addresses
        $locationsWithoutAddresses = $locationsTable
            ->find()
            ->where([
                'OR' => [
                    ['address IS' => null],
                    ['address' => ''],
                ],
            ])
            ->all();
        foreach ($locationsWithoutAddresses as $locationWithoutAddress) {
            /** @var Location|null $matchingLocationWithAddress */
            $matchingLocationWithAddress = $locationsTable
                ->find()
                ->where([
                    'name' => $locationWithoutAddress->name,
                    'address IS NOT' => null,
                    'address !=' => '',
                ])
                ->first();
            if ($matchingLocationWithAddress) {
                $io->out("Collapsing missing-address location #$locationWithoutAddress->id ($locationWithoutAddress->name) into #$matchingLocationWithAddress->id ($matchingLocationWithAddress->name - $matchingLocationWithAddress->address)");
                $rowCount = $eventsTable->updateAll(
                    ['location_id' => $matchingLocationWithAddress->id],
                    ['location_id' => $locationWithoutAddress->id]
                );
                if ($rowCount === 0) {
                    $io->err("No events updated for location #$locationWithoutAddress->id ($locationWithoutAddress->name).");
                }
                $locationsTable->delete($locationWithoutAddress);
            }
        }
    }

    private function updateMatchingEvents($io, string $locationName, string $locationAddress, int $locationId): void
    {
        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $io->out("Location #$locationId: $locationName - $locationAddress");
        $rowCount = $eventsTable->updateAll(
            ['location_id' => $locationId],
            [
                'address' => $locationAddress,
                'location' => $locationName,
                'location_id IS' => null,
            ]
        );
        if ($rowCount === 0) {
            throw new \RuntimeException("No events updated for location '$locationName' at '$locationAddress'.");
        }
    }
}
