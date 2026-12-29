<?php

use App\Modules\Leads\Http\Controllers\Admin\AdFormController;
use App\Modules\Leads\Http\Controllers\Admin\AssignmentRuleController;
use App\Modules\Leads\Http\Controllers\Admin\ChannelRuleController;
use App\Modules\Leads\Http\Controllers\Admin\EmailSequenceController;
use App\Modules\Leads\Http\Controllers\Admin\LeadSourceController;
use App\Modules\Leads\Http\Controllers\Admin\ServiceAreaController;
use App\Modules\Leads\Http\Controllers\Admin\SubmissionController;
use App\Modules\Leads\Http\Controllers\ManualLeadController;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Queries\SubmissionList;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'module:'.LeadsModule::key()])
    ->post('deals', [ManualLeadController::class, 'store'])
    ->name('leads.deals.store');

/*
 * The admin pages (TASK-0077, TASK-0079). `module:` comes before `can:` so a
 * switched-off module answers 404 (REV-0007).
 */
Route::middleware(['auth', 'verified', 'module:'.LeadsModule::key()])->prefix('admin')->name('leads.')->group(function (): void {
    Route::middleware(['can:leads.source.update', 'admin.navigation'])
        ->prefix('lead-sources')->whereNumber('source')->name('sources.')
        ->group(function (): void {
            Route::get('/', [LeadSourceController::class, 'index'])->name('index');
            Route::get('create', [LeadSourceController::class, 'create'])->name('create');
            Route::post('ad-forms', [AdFormController::class, 'store'])->name('ad-forms');
            Route::post('/', [LeadSourceController::class, 'store'])->name('store');
            Route::get('{source}', [LeadSourceController::class, 'edit'])->name('edit');
            Route::put('{source}', [LeadSourceController::class, 'update'])->name('update');
            Route::put('{source}/active', [LeadSourceController::class, 'setActive'])->name('active');
            Route::post('{source}/key', [LeadSourceController::class, 'rotateKey'])->name('key');
            Route::post('{source}/refused', [LeadSourceController::class, 'takeInRefused'])->name('refused');
            Route::post('{source}/archive', [LeadSourceController::class, 'archive'])->name('archive');
            Route::post('{source}/unarchive', [LeadSourceController::class, 'unarchive'])->name('unarchive');
        });

    Route::middleware(['can:leads.channel_rule.update', 'admin.navigation'])
        ->prefix('channel-rules')->whereNumber('rule')->name('channel-rules.')
        ->group(function (): void {
            Route::get('/', [ChannelRuleController::class, 'index'])->name('index');
            Route::post('/', [ChannelRuleController::class, 'store'])->name('store');
            Route::put('order', [ChannelRuleController::class, 'reorder'])->name('reorder');
            Route::put('{rule}', [ChannelRuleController::class, 'update'])->name('update');
        });

    Route::middleware(['can:leads.service_area.update', 'admin.navigation'])
        ->prefix('service-areas')->whereNumber('area')->name('service-areas.')
        ->group(function (): void {
            Route::get('/', [ServiceAreaController::class, 'index'])->name('index');
            Route::post('/', [ServiceAreaController::class, 'store'])->name('store');
            Route::get('{area}', [ServiceAreaController::class, 'show'])->name('show');
            Route::put('{area}', [ServiceAreaController::class, 'update'])->name('update');
            Route::post('{area}/archive', [ServiceAreaController::class, 'archive'])->name('archive');
            Route::post('{area}/unarchive', [ServiceAreaController::class, 'unarchive'])->name('unarchive');
        });

    Route::middleware(['can:leads.assignment_rule.update', 'admin.navigation'])
        ->prefix('assignment-rules')->whereNumber('rule')->name('assignment-rules.')
        ->group(function (): void {
            Route::get('/', [AssignmentRuleController::class, 'index'])->name('index');
            Route::post('/', [AssignmentRuleController::class, 'store'])->name('store');
            Route::put('order', [AssignmentRuleController::class, 'reorder'])->name('reorder');
            Route::put('defaults', [AssignmentRuleController::class, 'updateDefaults'])->name('defaults');
            Route::put('{rule}', [AssignmentRuleController::class, 'update'])->name('update');
            Route::put('{rule}/active', [AssignmentRuleController::class, 'setActive'])->name('active');
            Route::post('{rule}/archive', [AssignmentRuleController::class, 'archive'])->name('archive');
            Route::post('{rule}/unarchive', [AssignmentRuleController::class, 'unarchive'])->name('unarchive');
        });

    Route::middleware(['can:'.EmailSequence::PERMISSION, 'admin.navigation'])
        ->prefix('email-sequences')->whereNumber('sequence')->name('email-sequences.')
        ->group(function (): void {
            Route::get('/', [EmailSequenceController::class, 'index'])->name('index');
            Route::get('create', [EmailSequenceController::class, 'create'])->name('create');
            Route::post('/', [EmailSequenceController::class, 'store'])->name('store');
            Route::post('preview', [EmailSequenceController::class, 'preview'])->name('preview');
            Route::get('{sequence}', [EmailSequenceController::class, 'edit'])->name('edit');
            Route::put('{sequence}', [EmailSequenceController::class, 'update'])->name('update');
            Route::put('{sequence}/active', [EmailSequenceController::class, 'setActive'])->name('active');
            Route::post('{sequence}/remove', [EmailSequenceController::class, 'remove'])->name('remove');
        });

    Route::get('inbound-log', [SubmissionController::class, 'index'])
        ->middleware(['can:'.SubmissionList::VIEW_PERMISSION, 'admin.navigation'])
        ->name('submissions.index');
});
