<?php

namespace Daywatch;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Collects events and sends them to Watch in batches. Nothing in here may throw:
 * a monitor that breaks the app it watches is worse than no monitor.
 */
class Recorder
{
    /** @var list<array<string, mixed>> */
    private array $events = [];

    private bool $sending = false;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config) {}

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? true)
            && filled($this->config['token'] ?? null)
            && filled($this->config['url'] ?? null);
    }

    /** @param array<string, mixed> $event */
    public function record(array $event): void
    {
        if (! $this->enabled()) {
            return;
        }

        $event['occurred_at_ms'] ??= (int) round(microtime(true) * 1000);
        $this->events[] = $event;

        if (count($this->events) >= (int) ($this->config['batch_size'] ?? 100)) {
            $this->flush();
        }
    }

    /** Leave a trace of a monitor failure in the app log, never throwing. */
    public static function report(string $message): void
    {
        try {
            logger()->warning($message);
        } catch (Throwable) {
            error_log($message);
        }
    }

    public function pending(): int
    {
        return count($this->events);
    }

    /** Keep this share of successful requests; failures are always kept. */
    public function keepRequest(bool $failed): bool
    {
        $rate = (float) ($this->config['request_sample_rate'] ?? 1.0);

        return $failed || $rate >= 1.0 || ($rate > 0 && mt_rand() / mt_getrandmax() < $rate);
    }

    public function flush(): void
    {
        if ($this->sending || $this->events === [] || ! $this->enabled()) {
            return;
        }

        $this->sending = true;
        $batch = array_splice($this->events, 0, 500);

        try {
            $response = Http::withToken($this->config['token'])
                ->acceptJson()
                ->timeout((float) ($this->config['timeout'] ?? 1.0))
                ->connectTimeout((float) ($this->config['timeout'] ?? 1.0))
                ->post(rtrim($this->config['url'], '/').'/api/watch/events', ['events' => $batch]);

            if ($response->failed()) {
                \Daywatch\Recorder::report('watch: server answered '.$response->status());
            }
        } catch (Throwable $e) {
            // Watch is down or slow; the events are dropped, the app carries on.
            \Daywatch\Recorder::report('watch: send failed: '.$e::class.': '.$e->getMessage());
        } finally {
            $this->sending = false;
        }
    }
}
