<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Adds the tables of the test-only models to the migrations, so no test
     * has to create one.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $app->make('migrator')->path(__DIR__.'/Fixtures/Migrations');

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
