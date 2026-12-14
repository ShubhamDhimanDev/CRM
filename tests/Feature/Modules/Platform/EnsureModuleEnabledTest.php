<?php

use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    registerFixtureModules();

    Route::middleware(['web', 'auth', 'module:invoicing'])->get('/testing/invoices', fn (): string => 'Invoices');
    Route::middleware(['web', 'auth', 'module:payroll'])->get('/testing/payslips', fn (): string => 'Payslips');
});

it('lets requests through to an enabled module', function () {
    $this->actingAs(userWithRole(DefaultRole::Agent))
        ->get('/testing/invoices')
        ->assertOk()
        ->assertSee('Invoices');
});

it('answers 404 for a disabled module, even to the Owner', function () {
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);

    $this->actingAs(userWithRole(DefaultRole::Owner))
        ->get('/testing/invoices')
        ->assertNotFound();
});

it('answers 404 for a module key that is not registered', function () {
    $this->actingAs(userWithRole(DefaultRole::Owner))
        ->get('/testing/payslips')
        ->assertNotFound();
});
