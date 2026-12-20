<?php

namespace Daywatch\Commands;

use Daywatch\Recorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class WatchTestCommand extends Command
{
    protected $signature = 'watch:test';

    protected $description = 'Send one test event to Watch and say whether it was accepted';

    public function handle(Recorder $recorder): int
    {
        if (! $recorder->enabled()) {
            $this->components->error('Set WATCH_URL and WATCH_TOKEN (and WATCH_ENABLED=true) first.');

            return self::FAILURE;
        }

        $response = Http::withToken(config('watch.token'))->acceptJson()->timeout(5)
            ->post(rtrim(config('watch.url'), '/').'/api/watch/events', ['events' => [[
                'kind' => 'command',
                'name' => 'watch:test',
                'outcome' => 'ok',
                'duration_ms' => 1,
            ]]]);

        if ($response->successful()) {
            $this->components->info('Watch accepted the test event ('.$response->json('accepted', 0).' stored).');

            return self::SUCCESS;
        }

        $this->components->error('Watch answered '.$response->status().($response->status() === 401 ? ': the token is wrong.' : '.'));

        return self::FAILURE;
    }
}
