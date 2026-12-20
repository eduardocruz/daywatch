<?php

namespace Daywatch\Listeners;

use Daywatch\Recorder;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Log\Events\MessageLogged;
use Throwable;

/** Every exception Laravel reports, handled or not, because reporting goes through the logger. */
class CapturesExceptions
{
    public function __construct(private readonly Recorder $recorder) {}

    public function listen(Dispatcher $events): void
    {
        $events->listen(MessageLogged::class, function (MessageLogged $logged): void {
            $exception = $logged->context['exception'] ?? null;

            if (! $exception instanceof Throwable) {
                return;
            }

            try {
                $this->recorder->record([
                    'kind' => 'exception',
                    'name' => $this->where(),
                    'class' => $exception::class,
                    'message' => $exception->getMessage(),
                    'location' => basename($exception->getFile()).':'.$exception->getLine(),
                ]);
            } catch (Throwable) {
                // Never let the monitor break error reporting.
            }
        });
    }

    private function where(): string
    {
        if (app()->runningInConsole()) {
            return 'console';
        }

        $request = request();
        $route = $request->route();

        return $request->method().' '.($route && method_exists($route, 'uri') ? '/'.ltrim($route->uri(), '/') : '/'.ltrim($request->path(), '/'));
    }
}
