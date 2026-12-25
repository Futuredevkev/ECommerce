<?php

namespace Webkul\Theme\Console\Commands;

use Illuminate\Console\Command;
use Throwable;
use Webkul\Theme\DesignPublisher;
use Webkul\Theme\Repositories\DesignScheduleRepository;

class PublishScheduledDesigns extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'theme:publish-scheduled';

    /**
     * The console command description.
     */
    protected $description = 'Publish the store designs whose time has come and bring back the ones that end';

    /**
     * Carry out every due schedule, so that one that fails does not hold the others.
     */
    public function handle(DesignScheduleRepository $schedules, DesignPublisher $publisher): int
    {
        foreach ($schedules->due() as $schedule) {
            try {
                $publisher->run($schedule);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return self::SUCCESS;
    }
}
