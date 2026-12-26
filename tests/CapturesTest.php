<?php

namespace Daywatch\Tests;

use Daywatch\Recorder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RuntimeException;

class SendReceipt implements ShouldQueue
{
    use Dispatchable;

    public function handle(): void {}
}

class BrokenJob implements ShouldQueue
{
    use Dispatchable;

    public function handle(): void
    {
        throw new RuntimeException('broken');
    }
}

class CapturesTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private function sent(): array
    {
        $events = [];
        Http::assertSent(function (ClientRequest $request) use (&$events) {
            $events = array_merge($events, $request->data()['events'] ?? []);

            return true;
        });

        return $events;
    }

    private function flush(): void
    {
        $this->app->make(Recorder::class)->flush();
    }

    public function test_a_request_is_named_by_its_route_pattern_without_any_code_in_the_route(): void
    {
        Http::fake();
        Route::get('/contacts/{id}', fn () => 'ok');

        $this->get('/contacts/5')->assertOk();
        $this->flush();

        $events = $this->sent();
        $this->assertSame('request', $events[0]['kind']);
        $this->assertSame('GET /contacts/{id}', $events[0]['name']);
        $this->assertSame(200, $events[0]['status']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://watch.test/api/watch/events'
            && $request->hasHeader('Authorization', 'Bearer tlw_test'));
    }

    public function test_each_batch_says_which_laravel_and_php_the_app_runs_on(): void
    {
        Http::fake();
        Route::get('/fine', fn () => 'ok');

        $this->get('/fine')->assertOk();
        $this->flush();

        Http::assertSent(fn (ClientRequest $request) => $request['stack'] === 'Laravel '.$this->app->version()
            .', PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION);
    }

    public function test_sampling_drops_successes_but_never_a_server_error(): void
    {
        Http::fake();
        config()->set('watch.request_sample_rate', 0.0);
        $this->app->forgetInstance(Recorder::class);
        $this->app->singleton(Recorder::class, fn ($app) => new Recorder($app['config']->get('watch')));
        Route::get('/fine', fn () => 'ok');
        Route::get('/boom', fn () => abort(500));

        $this->get('/fine');
        $this->assertSame(0, $this->app->make(Recorder::class)->pending());
        $this->assertTrue($this->app->make(Recorder::class)->keepRequest(failed: true));
        $this->assertFalse($this->app->make(Recorder::class)->keepRequest(failed: false));
    }

    public function test_ignored_paths_are_not_reported(): void
    {
        Http::fake();
        Route::get('/up', fn () => 'ok');

        $this->get('/up')->assertOk();

        $this->assertSame(0, $this->app->make(Recorder::class)->pending());
    }

    public function test_a_reported_exception_becomes_an_event(): void
    {
        Http::fake();

        report(new RuntimeException('Contact 9 not found'));
        $this->flush();

        $event = collect($this->sent())->firstWhere('kind', 'exception');
        $this->assertSame(RuntimeException::class, $event['class']);
        $this->assertSame('Contact 9 not found', $event['message']);
        $this->assertStringContainsString('CapturesTest.php', $event['location']);
    }

    public function test_jobs_report_success_and_failure(): void
    {
        Http::fake();

        SendReceipt::dispatch();
        try {
            BrokenJob::dispatch();
        } catch (RuntimeException) {
        }
        $this->flush();

        $jobs = collect($this->sent())->where('kind', 'job')->keyBy('name');
        $this->assertSame('ok', $jobs[SendReceipt::class]['outcome']);
        $this->assertSame('failed', $jobs[BrokenJob::class]['outcome']);
    }

    public function test_scheduled_tasks_are_reported_by_name(): void
    {
        Http::fake();
        $this->app->make(Schedule::class)->call(fn () => true)->name('monitors:check')->everyMinute();

        Artisan::call('schedule:run');
        $this->flush();

        $task = collect($this->sent())->firstWhere('kind', 'scheduled_task');
        $this->assertSame('monitors:check', $task['name']);
        $this->assertSame('ok', $task['outcome']);
    }

    public function test_the_app_is_untouched_when_watch_is_down(): void
    {
        Http::fake(fn () => throw new ConnectionException('Watch is down'));
        Route::get('/fine', fn () => 'ok');

        $this->get('/fine')->assertOk();
        $this->flush();

        $this->assertSame(0, $this->app->make(Recorder::class)->pending());
    }

    public function test_nothing_is_sent_without_a_token(): void
    {
        Http::fake();
        config()->set('watch.token', null);
        $recorder = new Recorder(config('watch'));

        $recorder->record(['kind' => 'request', 'name' => 'GET /']);
        $recorder->flush();

        $this->assertFalse($recorder->enabled());
        Http::assertNothingSent();
    }

    public function test_watch_test_confirms_a_working_token(): void
    {
        Http::fake(['watch.test/*' => Http::response(['accepted' => 1], 200)]);

        $this->artisan('watch:test')->expectsOutputToContain('accepted')->assertExitCode(0);
    }

    public function test_watch_test_says_when_the_token_is_wrong(): void
    {
        Http::fake(['watch.test/*' => Http::response('', 401)]);

        $this->artisan('watch:test')->expectsOutputToContain('token is wrong')->assertExitCode(1);
    }

    public function test_exception_messages_are_scrubbed_before_leaving_the_app(): void
    {
        $recorder = new \Daywatch\Recorder(['enabled' => true, 'token' => 't', 'url' => 'https://watch.test']);

        $clean = $recorder->scrub("Duplicate entry 'ana@example.com' for key users.email from 10.0.0.12 order 123456789 tok ".str_repeat('a', 40));

        $this->assertStringNotContainsString('ana@example.com', $clean);
        $this->assertStringNotContainsString('10.0.0.12', $clean);
        $this->assertStringNotContainsString('123456789', $clean);
        $this->assertStringNotContainsString(str_repeat('a', 40), $clean);
        $this->assertStringContainsString('Duplicate entry', $clean);
    }

    public function test_long_messages_are_capped(): void
    {
        $recorder = new \Daywatch\Recorder(['message_limit' => 20, 'redact' => false]);

        $this->assertSame(21, mb_strlen($recorder->scrub(str_repeat('x', 100))));
    }
}
