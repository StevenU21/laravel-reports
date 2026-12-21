<?php

namespace Deifhelt\LaravelReports\Tests;

use Barryvdh\DomPDF\ServiceProvider;
use Deifhelt\LaravelReports\LaravelReportsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            LaravelReportsServiceProvider::class,
            ServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
    }
}
