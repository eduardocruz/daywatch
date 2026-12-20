<?php

namespace Daywatch\Listeners;

use Daywatch\Recorder;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;

/** Artisan commands run by hand or by a deploy. Scheduled ones are already reported as tasks. */
class CapturesCommands
{
    /** @var array<string, float> */
    private array $started = [];

    /** @param list<string> $ignored */
    public function __construct(private readonly Recorder $recorder, private readonly array $ignored) {}

    public function listen(Dispatcher $events): void
    {
        $events->listen(CommandStarting::class, function (CommandStarting $event): void {
            $this->started[$event->command ?? ''] = microtime(true);
        });

        $events->listen(CommandFinished::class, function (CommandFinished $event): void {
            try {
                $command = (string) $event->command;

                if ($command === '' || in_array($command, $this->ignored, true) || ! isset($this->started[$command])) {
                    return;
                }

                $this->recorder->record([
                    'kind' => 'command',
                    'name' => $command,
                    'outcome' => $event->exitCode === 0 ? 'ok' : 'failed',
                    'duration_ms' => (int) round((microtime(true) - $this->started[$command]) * 1000),
                ]);
                unset($this->started[$command]);
            } catch (Throwable) {
                // Never let the monitor break a command.
            }
        });
    }
}
