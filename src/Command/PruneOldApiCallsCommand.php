<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\DateTime;

/**
 * Deletes the records of API calls that are more than a year old
 */
class PruneOldApiCallsCommand extends Command
{
    /**
     * Hook method for defining this command's option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The parser to be defined
     * @return \Cake\Console\ConsoleOptionParser The built parser.
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription('Delete API call records that are more than a year old.');

        return $parser;
    }

    /**
     * Deletes API call records created more than a year ago
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int The exit code
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $deleted = $this->fetchTable('ApiCalls')->deleteAll(['created <' => new DateTime('-1 year')]);
        $io->success(sprintf('Deleted %d API call record%s.', $deleted, $deleted === 1 ? '' : 's'));

        return static::CODE_SUCCESS;
    }
}
