<?php

namespace Daywatch\Listeners;

use Daywatch\Recorder;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Throwable;

/** Queued jobs: every run, its duration and whether it failed. */
class CapturesJobs
{
    /** @var array<string, float> */
    private array $started = [];

    public function __construct(private readonly Recorder $recorder) {}

    public function listen(Dispatcher $events): void
    {
        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->started[$this->key($event->job)] = microtime(true);
        });

        $events->listen(JobProcessed::class, fn (JobProcessed $event) => $this->finish($event->job, 'ok'));
        $events->listen(JobFailed::class, fn (JobFailed $event) => $this->finish($event->job, 'failed', $event->exception));
    }

    private function finish(object $job, string $outcome, ?Throwable $exception = null): void
    {
        try {
            $key = $this->key($job);
            $duration = isset($this->started[$key]) ? (int) round((microtime(true) - $this->started[$key]) * 1000) : null;
            unset($this->started[$key]);

            $this->recorder->record(array_filter([
                'kind' => 'job',
                'name' => $job->resolveName(),
                'outcome' => $outcome,
                'duration_ms' => $duration,
                'message' => $exception?->getMessage(),
            ], fn ($value) => $value !== null));

            // A worker never terminates, so send after every job.
            $this->recorder->flush();
        } catch (Throwable) {
            // Never let the monitor break the queue.
        }
    }

    private function key(object $job): string
    {
        return method_exists($job, 'getJobId') ? (string) $job->getJobId() : spl_object_hash($job);
    }
}
