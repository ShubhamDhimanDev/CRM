<?php

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Notifications\FailedJobAlert;
use Illuminate\Notifications\AnonymousNotifiable;

function failedJobAlert(): FailedJobAlert
{
    return new FailedJobAlert(
        jobName: 'App\\Jobs\\SendInvoice',
        queueName: 'notifications',
        connectionName: 'database',
        jobUuid: null,
        exceptionClass: RuntimeException::class,
        throttleMinutes: 60,
    );
}

it('names the brand from settings', function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();

    $mail = failedJobAlert()->toMail(new AnonymousNotifiable);

    expect($mail->subject)->toBe('[Northwind Services] Queued job failed: SendInvoice');
});

it('falls back to APP_NAME when the settings cannot be read', function () {
    config(['platform.fallback_app_name' => 'Starter Name From Env']);
    app()->instance(Settings::class, Mockery::mock(Settings::class, function ($settings): void {
        $settings->shouldReceive('get')->andThrow(new RuntimeException('Database is down.'));
    }));

    $mail = failedJobAlert()->toMail(new AnonymousNotifiable);

    expect($mail->subject)->toBe('[Starter Name From Env] Queued job failed: SendInvoice');
});
