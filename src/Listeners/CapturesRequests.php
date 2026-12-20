<?php

namespace Daywatch\Listeners;

use Daywatch\Recorder;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Throwable;

/** Every HTTP request, named by its route pattern, with no code in any route or controller. */
class CapturesRequests
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly Recorder $recorder, private readonly array $config) {}

    public function listen(Dispatcher $events): void
    {
        $events->listen(RequestHandled::class, function (RequestHandled $handled): void {
            try {
                $this->capture($handled->request, $handled->response->getStatusCode());
            } catch (Throwable $e) {
                // Never let the monitor break the response; leave a trace in the PHP error log.
                Recorder::report('watch: request capture failed: '.$e::class.': '.$e->getMessage());
            }
        });
    }

    private function capture(Request $request, int $status): void
    {
        if ($request->is(...($this->config['ignore_paths'] ?? []))) {
            return;
        }

        if (! $this->recorder->keepRequest(failed: $status >= 500)) {
            return;
        }

        $route = $request->route();
        $pattern = $route && method_exists($route, 'uri') ? '/'.ltrim($route->uri(), '/') : '/'.ltrim($request->path(), '/');
        $started = defined('LARAVEL_START') ? LARAVEL_START : ($request->server('REQUEST_TIME_FLOAT') ?? microtime(true));

        $this->recorder->record([
            'kind' => 'request',
            'name' => $request->method().' '.$pattern,
            'status' => $status,
            'duration_ms' => max(0, (int) round((microtime(true) - (float) $started) * 1000)),
            'user_ref' => $request->user()?->getAuthIdentifier() !== null ? (string) $request->user()->getAuthIdentifier() : null,
        ]);
    }
}
