<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Courses\Grades\SelfSkippedRequestMover;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * One-time move (single identity D33): open grade-override requests that skipped the step their requester
 * holds go back to that step. Back up first. Nothing is written without --apply; any other flag (or none) is a
 * dry run.
 *
 *   php spark grades:move-self-skipped                    dry run: list what would move, change nothing
 *   php spark grades:move-self-skipped --apply            move them, record each, tell the people concerned
 *   php spark grades:move-self-skipped --revert           dry run: list what a revert would restore
 *   php spark grades:move-self-skipped --revert --apply   restore every un-reverted move whose request is unchanged since
 *
 * Safe to run twice: a request already moved is skipped. No row is ever deleted.
 */
class MoveSelfSkippedRequests extends BaseCommand
{
    protected $group       = 'Mentora';
    protected $name        = 'grades:move-self-skipped';
    protected $description = 'Moves open override requests that skipped their requester back to the requester step (dry run unless --apply).';
    protected $usage       = 'grades:move-self-skipped [--revert] [--apply]';
    protected $options     = [
        '--apply'  => 'Write the changes. Without it nothing is changed.',
        '--revert' => 'Work on undoing earlier moves instead (needs --apply to write).',
    ];

    public function run(array $params)
    {
        $mover  = new SelfSkippedRequestMover();
        $apply  = array_key_exists('apply', $params) || CLI::getOption('apply') !== null;
        $revert = array_key_exists('revert', $params) || CLI::getOption('revert') !== null;

        if ($revert) {
            if ($apply) {
                CLI::write('Restored ' . $mover->revert() . ' request(s).');

                return EXIT_SUCCESS;
            }

            $moves = $mover->revertible();

            foreach ($moves as $move) {
                CLI::write("request #{$move['request_id']}  {$move['new_status']} -> {$move['previous_status']}");
            }

            CLI::write('Dry run: ' . count($moves) . ' request(s) would be restored. Nothing was changed. Add --apply to restore them.');

            return EXIT_SUCCESS;
        }

        if ($apply) {
            CLI::write('Moved ' . $mover->move() . ' request(s).');

            return EXIT_SUCCESS;
        }

        $plan = $mover->plan();

        foreach ($plan as $row) {
            CLI::write(SelfSkippedRequestMover::line($row));
        }

        CLI::write('Dry run: ' . count($plan) . ' request(s) would move. Nothing was changed. Add --apply to move them.');

        return EXIT_SUCCESS;
    }
}
