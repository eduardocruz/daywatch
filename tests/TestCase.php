<?php

namespace Daywatch\Tests;

use Daywatch\WatchServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WatchServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('watch.token', 'tlw_test');
        $app['config']->set('watch.url', 'https://watch.test');
        $app['config']->set('queue.default', 'sync');
    }
}
