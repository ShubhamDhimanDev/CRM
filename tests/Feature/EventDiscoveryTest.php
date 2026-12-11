<?php

use Illuminate\Foundation\Support\Providers\EventServiceProvider;

test('listeners are discovered in app/Listeners and in every module Listeners folder', function () {
    $provider = new class(app()) extends EventServiceProvider
    {
        /**
         * @return list<string>
         */
        public function discoveryPaths(): array
        {
            return array_values(collect($this->discoverEventsWithin())->all());
        }
    };

    expect($provider->discoveryPaths())
        ->toContain(app_path('Listeners'))
        ->toContain(app_path('Modules/*/Listeners'));
});
