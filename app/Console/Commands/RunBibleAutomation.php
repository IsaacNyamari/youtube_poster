<?php

namespace App\Console\Commands;

use App\Models\BibleLog;
use App\Models\BibleTranslation;
use App\Services\Bible\BibleAutomation;
use App\Services\Shorts\Module;
use App\Support\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('bible:automate')]
#[Description('Choose daily verses and queue each user\'s Bible videos (no AI services are used)')]
class RunBibleAutomation extends Command
{
    public function handle(BibleAutomation $automation): int
    {
        if (BibleTranslation::active() === null) {
            $this->info('No Bible translation has been imported.');

            return self::SUCCESS;
        }

        $automation->chooseUpcomingVerses();
        $queued = 0;

        Tenant::eachUser(function ($user) use ($automation, &$queued): void {
            if (! $user->canAccessModule(Module::BIBLE)) {
                return;
            }

            try {
                $queued += $automation->runForCurrentUser();
            } catch (Throwable $e) {
                // One user's problem must not stop the others.
                report($e);
                BibleLog::record('failed', $e->getMessage(), $user->id);
            }
        });

        $this->info("Queued {$queued} Bible video(s).");

        return self::SUCCESS;
    }
}
