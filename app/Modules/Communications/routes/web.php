<?php

use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Http\Controllers\Admin\EmailCampaignController;
use App\Modules\Communications\Http\Controllers\Admin\TemplateController;
use App\Modules\Communications\Http\Controllers\BouncedEmailController;
use App\Modules\Communications\Http\Controllers\ChatController;
use App\Modules\Communications\Http\Controllers\ContactMarketingController;
use App\Modules\Communications\Http\Controllers\EmailContentController;
use App\Modules\Communications\Http\Controllers\EmailThreadController;
use App\Modules\Communications\Http\Controllers\MailboxController;
use App\Modules\Communications\Http\Controllers\MarketingConsentController;
use App\Modules\Communications\Http\Controllers\MessageLinkController;
use App\Modules\Communications\Http\Controllers\RecordEmailController;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\EmailCampaign;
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
 * Email campaigns (DES-0033, #56).
 */
Route::middleware(['auth', 'verified', 'can:'.EmailCampaign::PERMISSION, 'admin.navigation'])
    ->prefix('admin/communications/campaigns')
    ->name('communications.campaigns.')
    ->group(function (): void {
        Route::get('/', [EmailCampaignController::class, 'index'])->name('index');
        Route::get('create', [EmailCampaignController::class, 'create'])->name('create');
        Route::post('/', [EmailCampaignController::class, 'store'])->name('store');
        Route::post('preview', [EmailCampaignController::class, 'preview'])->name('preview');
        Route::post('audience', [EmailCampaignController::class, 'audience'])->name('audience');

        Route::prefix('{campaign}')->whereNumber('campaign')->group(function (): void {
            Route::get('/', [EmailCampaignController::class, 'show'])->name('show');
            Route::put('/', [EmailCampaignController::class, 'update'])->name('update');
            Route::post('send', [EmailCampaignController::class, 'send'])->name('send');
            Route::post('stop', [EmailCampaignController::class, 'stop'])->name('stop');
            Route::post('resume', [EmailCampaignController::class, 'resume'])->name('resume');
            Route::post('test', [EmailCampaignController::class, 'test'])->middleware('throttle:10,1')->name('test');
            Route::post('copy', [EmailCampaignController::class, 'copy'])->name('copy');
            Route::post('remove', [EmailCampaignController::class, 'remove'])->name('remove');
        });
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

Route::prefix('contacts/{contact}/marketing-consent')->whereNumber('contact')->middleware(['auth', 'verified'])->name('communications.contacts.consent.')->group(function (): void {
    Route::post('/', [MarketingConsentController::class, 'store'])->name('store');
    Route::delete('/', [MarketingConsentController::class, 'destroy'])->name('destroy');
});

Route::delete('contacts/{contact}/bounced-email', [BouncedEmailController::class, 'destroy'])
    ->middleware(['auth', 'verified', 'throttle:30,1'])
    ->whereNumber('contact')
    ->name('communications.contacts.bounced-email.destroy');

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

/*
 * The chats with customers in messaging apps (DES-0036, #11). Which ones a
 * user may open is decided by `Access\ChatAccess`.
 */
Route::middleware(['auth', 'verified', 'can:'.Chat::PERMISSION])->prefix('chats')->name('communications.chats.')->group(function (): void {
    Route::get('/', [ChatController::class, 'index'])->name('index');

    Route::prefix('{chat}')->whereNumber('chat')->group(function (): void {
        Route::get('/', [ChatController::class, 'show'])->name('show');
        Route::get('templates', [ChatController::class, 'templates'])->name('templates');
        Route::post('messages', [ChatController::class, 'reply'])->middleware('throttle:60,1')->name('reply');
        Route::put('read', [ChatController::class, 'markRead'])->name('read');
        Route::put('done', [ChatController::class, 'setDone'])->name('done');
        Route::get('files/{message}', [ChatController::class, 'file'])->whereNumber('message')->name('file');
    });
});
