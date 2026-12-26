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

        if (isset($event['message']) && is_string($event['message'])) {
            $event['message'] = $this->scrub($event['message']);
        }

        $event['occurred_at_ms'] ??= (int) round(microtime(true) * 1000);
        $this->events[] = $event;

        if (count($this->events) >= (int) ($this->config['batch_size'] ?? 100)) {
            $this->flush();
        }
    }

    /**
     * Strips what a visitor could have typed into an error message (emails, IPs, long numbers,
     * long tokens, the value in a duplicate-key or constraint error) and caps its length.
     */
    public function scrub(string $message): string
    {
        if ((bool) ($this->config['redact'] ?? true)) {
            $message = preg_replace([
                '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
                '/\b\d{1,3}(?:\.\d{1,3}){3}\b/',
                '/\b[A-Za-z0-9_\-]{32,}\b/',
                '/(Duplicate entry )\'[^\']*\'/i',
                '/(Key \([^)]*\)=)\([^)]*\)/',
                '/\b\d{6,}\b/',
            ], [
                '[email]',
                '[ip]',
                '[token]',
                '$1\'[redacted]\'',
                '$1([redacted])',
                '[number]',
            ], $message) ?? '';
        }

        $limit = (int) ($this->config['message_limit'] ?? 500);

        return mb_strlen($message) > $limit ? mb_substr($message, 0, $limit).'…' : $message;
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

    /** What the app runs on, e.g. "Laravel 12.1.0, PHP 8.4.2". Built from the numbers: PHP_VERSION can carry a distro suffix. */
    private function stack(): string
    {
        return sprintf('Laravel %s, PHP %d.%d.%d', app()->version(), PHP_MAJOR_VERSION, PHP_MINOR_VERSION, PHP_RELEASE_VERSION);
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
                ->post(rtrim($this->config['url'], '/').'/api/watch/events', ['events' => $batch, 'stack' => $this->stack()]);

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
