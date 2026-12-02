<?php

/**
 * @file tools/adoptVolume.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @brief Bring an edited volume that was set up before the plugin into the
 *        collection pipeline. See classes/VolumeAdopter.php. Sends no email.
 *
 * Run from the OMP root as the web server user:
 *   php plugins/generic/ompCollectionManager/tools/adoptVolume.php \
 *     <submissionId> <decidedByUsername> [--deadline=YYYY-MM-DD] [--dry-run]
 */

require dirname(__DIR__, 4) . '/tools/bootstrap.php';

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\VolumeAdopter;
use PKP\cliTool\CommandLineTool;

class AdoptVolumeTool extends CommandLineTool
{
    public function usage(): void
    {
        echo "Usage: php plugins/generic/ompCollectionManager/tools/adoptVolume.php"
            . " <submissionId> <decidedByUsername> [--deadline=YYYY-MM-DD] [--dry-run]\n";
    }

    public function execute(): void
    {
        $positional = array_values(array_filter($this->argv, fn ($arg) => !str_starts_with($arg, '--')));
        if (count($positional) !== 2 || !ctype_digit($positional[0])) {
            $this->usage();
            exit(1);
        }
        $deadline = null;
        foreach ($this->argv as $arg) {
            if (str_starts_with($arg, '--deadline=')) {
                $deadline = substr($arg, strlen('--deadline='));
            }
        }
        $user = Repo::user()->getByUsername($positional[1], true);
        if (!$user) {
            echo "No user {$positional[1]}.\n";
            exit(1);
        }

        try {
            $report = (new VolumeAdopter())->adopt(
                (int) $positional[0],
                (int) $user->getId(),
                $deadline,
                in_array('--dry-run', $this->argv, true)
            );
        } catch (InvalidArgumentException $e) {
            echo $e->getMessage() . "\n";
            exit(1);
        }
        echo implode("\n", $report) . "\n";
    }
}

$tool = new AdoptVolumeTool($argv ?? []);
$tool->execute();
