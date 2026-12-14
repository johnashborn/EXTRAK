<?php

namespace App\Console\Commands;

use App\Actions\Scans\PruneScans;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('extrack:prune-scans')]
#[Description('Delete expired phone scans and the page files of finished ones')]
class PruneScansCommand extends Command
{
    public function handle(PruneScans $prune): int
    {
        $prune->handle();
        $this->info('Old scans removed.');

        return self::SUCCESS;
    }
}
