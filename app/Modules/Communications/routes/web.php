<?php

use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Http\Controllers\Admin\TemplateController;
use App\Modules\Communications\Http\Controllers\ContactMarketingController;
use App\Modules\Communications\Http\Controllers\EmailContentController;
use App\Modules\Communications\Http\Controllers\EmailThreadController;
use App\Modules\Communications\Http\Controllers\MailboxController;
use App\Modules\Communications\Http\Controllers\MessageLinkController;
use App\Modules\Communications\Http\Controllers\RecordEmailController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:'.SaveMessageTemplate::PERMISSION, 'admin.navigation'])
    ->prefix('admin/communications/templates')
    ->name('communications.templates.')
    ->group(function (): void {
        Route::get('/', [TemplateController::class, 'index'])->name('index');
        Route::get('{template}/{channel}', [TemplateController::class, 'edit'])->name('edit');
        Route::put('{template}/{channel}', [TemplateController::class, 'update'])->name('update');
        Route::put('{template}/{channel}/active', [TemplateController::class, 'setActive'])->name('active');
        Route::post('{template}/{channel}/preview', [TemplateController::class, 'preview'])->name('preview');
    });

/*
 * The page behind the unsubscribe link of an email (DES-0025). The token is the
 * key: a mail program that unsubscribes for the customer has no session, so no
 * CSRF token either.
 */
Route::prefix('m/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->middleware('throttle:public-links')->name('communications.unsubscribe.')->group(function (): void {
    Route::get('/', [MessageLinkController::class, 'show'])->name('show');
    Route::post('/', [MessageLinkController::class, 'unsubscribe'])->withoutMiddleware(PreventRequestForgery::class)->name('store');
});

Route::put('contacts/{contact}/follow-up-emails', [ContactMarketingController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->whereNumber('contact')
    ->name('communications.contacts.marketing');

/*
 * The mailbox of the signed-in user and the emails logged from mailboxes
 * (DES-0012). Reading a conversation is decided by `Access\ThreadAccess`.
 */
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::middleware('can:'.ConnectMailbox::PERMISSION)->group(function (): void {
        Route::get('settings/mailbox', [MailboxController::class, 'show'])->name('communications.mailbox.show');
        Route::delete('settings/mailbox', [MailboxController::class, 'destroy'])->name('communications.mailbox.destroy');
    });

    Route::prefix('emails')->name('communications.emails.')->group(function (): void {
        Route::prefix('of/{target}/{id}')
            ->where(['target' => '[a-z_]+\.[a-z_]+', 'id' => '[0-9]+'])
            ->group(function (): void {
                Route::get('/', [RecordEmailController::class, 'index'])->name('index');
                Route::middleware('can:'.ConnectMailbox::PERMISSION)->group(function (): void {
                    Route::post('/', [RecordEmailController::class, 'store'])->middleware('throttle:30,1')->name('store');
                    Route::get('templates/{template}', [RecordEmailController::class, 'template'])->name('template');
                });
            });

        Route::prefix('threads/{thread}')->whereNumber('thread')->name('threads.')->group(function (): void {
            Route::get('/', [EmailThreadController::class, 'show'])->name('show');
            Route::post('answers', [EmailThreadController::class, 'answer'])
                ->middleware(['can:'.ConnectMailbox::PERMISSION, 'throttle:30,1'])
                ->name('answer');
            Route::put('about', [EmailThreadController::class, 'move'])->name('move');
            Route::put('private', [EmailThreadController::class, 'setPrivate'])->name('private');
        });

        Route::get('{email}/content', [EmailContentController::class, 'show'])->whereNumber('email')->name('content');
        Route::get('{email}/attachments/{attachment}', [EmailContentController::class, 'attachment'])
            ->whereNumber('email')
            ->where('attachment', '[0-9.]+')
            ->name('attachment');
    });
});
