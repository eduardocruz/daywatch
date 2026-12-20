<?php

namespace Daywatch\Listeners;

use Daywatch\Recorder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;

/** Scheduled tasks, whether they are commands, closures or jobs. */
class CapturesScheduledTasks
{
    public function __construct(private readonly Recorder $recorder) {}

    public function listen(Dispatcher $events): void
    {
        $events->listen(ScheduledTaskFinished::class, function (ScheduledTaskFinished $event): void {
            $this->record($event->task, 'ok', (int) round($event->runtime * 1000));
        });

        $events->listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event): void {
            $this->record($event->task, 'failed', null, $event->exception->getMessage());
        });
    }

    private function record(object $task, string $outcome, ?int $durationMs, ?string $message = null): void
    {
        try {
            $this->recorder->record(array_filter([
                'kind' => 'scheduled_task',
                'name' => $this->name($task),
                'outcome' => $outcome,
                'duration_ms' => $durationMs,
                'message' => $message,
            ], fn ($value) => $value !== null));
        } catch (Throwable) {
            // Never let the monitor break the scheduler.
        }
    }

    private function name(object $task): string
    {
        if (filled($task->description ?? null)) {
            return (string) $task->description;
        }

        // A command task looks like "'/usr/bin/php' 'artisan' monitors:check"; keep the command.
        $command = (string) ($task->command ?? $task->getSummaryForDisplay());

        return trim(preg_replace("#^.*artisan['\"]?\\s+#", '', $command) ?? $command);
    }
}
