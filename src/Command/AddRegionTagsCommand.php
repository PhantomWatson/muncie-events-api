<?php
declare(strict_types=1);

namespace App\Command;

use App\Alert\ErrorAlert;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\TableRegistry;

/**
 * Adds missing region tags to events that qualify for them
 */
class AddRegionTagsCommand extends Command
{
    /**
     * Hook method for defining this command's option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The parser to be defined
     * @return \Cake\Console\ConsoleOptionParser The built parser.
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->setDescription('Add missing region tags to events that qualify for them')
            ->addOption('all', [
                'help' => 'For all events',
                'boolean' => true
            ])
            ->addOption('recent', [
                'help' => 'For events that were created or updated in the last hour',
                'boolean' => true
            ]);

        return $parser;
    }

    /**
     * Updates events to add missing region tags
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int The exit code
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $isAll = $args->getOption('all');
        $isRecent = $args->getOption('recent');
        if (!$isAll && !$isRecent) {
            $io->err('You must specify either --all or --recent');

            return static::CODE_ERROR;
        }
        if ($isAll && $isRecent) {
            $io->err('Which is it? --all or --recent?');

            return static::CODE_ERROR;
        }

        $tagsTable = TableRegistry::getTableLocator()->get('Tags');
        $regions = $tagsTable
            ->find()
            ->select(['Tags.id', 'Tags.name'])
            ->where(['Tags.is_region' => true])
            ->contain(['Locations'])
            ->all();

        $eventsTable = TableRegistry::getTableLocator()->get('Events');
        $eventsQuery = $eventsTable
            ->find()
            ->select(['Events.id'])
            ->contain([
                'Tags' => function ($q) {
                    return $q->select(['Tags.id']);
                }
            ]);
        if ($isRecent) {
            $eventsQuery->where([
                'OR' => [
                    ['Events.created >=' => new \DateTimeImmutable('-1 hour')],
                    ['Events.modified >=' => new \DateTimeImmutable('-1 hour')],
                ],
            ]);
        }

        foreach ($regions as $region) {
            $header = "Region: $region->region_name";
            $io->out($header);
            $io->out(str_repeat('-', strlen($header)));

            if (!$region->locations) {
                $io->out('- No locations');
                $io->out('');
                continue;
            }

            foreach ($region->locations as $location) {
                $io->out('Location: ' . $location->name);
                $events = (clone $eventsQuery)
                    ->where(['Events.location' => $location->name])
                    ->all();
                if ($events->isEmpty()) {
                    $io->out('- No events');
                    continue;
                }

                foreach ($events as $event) {
                    $tagIds = array_map(fn ($tag) => $tag->id, $event->tags);
                    if (in_array($region->id, $tagIds)) {
                        continue;
                    }

                    $event->tags[] = $region;
                    $event->setDirty('tags');
                    if ($eventsTable->save($event, ['associated' => ['Tags']])) {
                        $io->out("- Updated event #$event->id");
                    } else {
                        $io->err("- Failed to add region tag to event #$event->id");
                        $errorDetails = print_r($event->getErrors(), true);
                        $io->err($errorDetails);
                        ErrorAlert::send(
                            "Failed to add region tag #$region->id to event #$event->id. Details: $errorDetails"
                        );
                        return static::CODE_ERROR;
                    }
                }

                $io->out('- Done');
            }
            $io->out('');
        }

        return static::CODE_SUCCESS;
    }
}
