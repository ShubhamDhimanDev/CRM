<?php

use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use Illuminate\Validation\ValidationException;

it('reads the generic defaults on a fresh install', function () {
    $terms = app(Settings::class)->get(PaymentTermsSettings::class);

    expect($terms->due_days)->toBe(14)
        ->and($terms->terms_text)->toBeNull()
        ->and($terms->bank_details)->toBe([])
        ->and($terms->document_title)->toBe('Invoice')
        ->and($terms->invoice_footer)->toBeNull();
});

it('stores bank details unencrypted and audits them in full', function () {
    $bankDetails = [
        ['label' => 'Account name', 'value' => 'Northwind Services'],
        ['label' => 'Account number', 'value' => '12345678'],
    ];

    app(UpdateSettings::class)->handle(null, PaymentTermsSettings::class, ['bank_details' => $bankDetails, 'due_days' => 7]);

    expect(Setting::query()->where('group', 'platform.payment_terms')->sole()->payload['bank_details'])->toBe($bankDetails)
        ->and(AuditLog::query()->sole()->diff)->toBe([
            'before' => ['due_days' => 14, 'bank_details' => []],
            'after' => ['due_days' => 7, 'bank_details' => $bankDetails],
        ]);
});

test('the audit secret-name rule never matches the bank details', function (string $key) {
    expect(RecordAudit::hasSecretName($key))->toBeFalse();
})->with(['bank_details', 'label', 'value']);

it('accepts values at the limits', function (array $values) {
    $saved = app(UpdateSettings::class)->handle(null, PaymentTermsSettings::class, $values);

    expect($saved->toArray())->toMatchArray($values);
})->with([
    'due on receipt' => [['due_days' => 0]],
    'due in 365 days' => [['due_days' => 365]],
    'eight bank details at full length' => [['bank_details' => array_map(fn (int $i): array => ['label' => str_pad("Label {$i} ", 50, 'l'), 'value' => str_repeat('v', 100)], range(1, 8))]],
    'terms of 2000 characters' => [['terms_text' => str_repeat('t', 2000)]],
    'title of 100 characters' => [['document_title' => str_repeat('d', 100)]],
    'footer of 1000 characters' => [['invoice_footer' => str_repeat('f', 1000)]],
]);

it('rejects invalid values and writes nothing', function (array $values, string $errorKey) {
    expect(fn () => app(UpdateSettings::class)->handle(null, PaymentTermsSettings::class, $values))
        ->toThrow(function (ValidationException $exception) use ($errorKey): void {
            expect($exception->errors())->toHaveKey($errorKey);
        });

    expect(Setting::query()->count())->toBe(0);
})->with([
    'negative due days' => [['due_days' => -1], 'due_days'],
    'due days over 365' => [['due_days' => 366], 'due_days'],
    'nine bank details' => [['bank_details' => array_fill(0, 9, ['label' => 'BSB', 'value' => '000-000'])], 'bank_details'],
    'bank label over 50 characters' => [['bank_details' => [['label' => str_repeat('l', 51), 'value' => '1']]], 'bank_details.0.label'],
    'bank value over 100 characters' => [['bank_details' => [['label' => 'IBAN', 'value' => str_repeat('v', 101)]]], 'bank_details.0.value'],
    'bank detail without a value' => [['bank_details' => [['label' => 'IBAN', 'value' => '']]], 'bank_details.0.value'],
    'repeated bank label' => [['bank_details' => [['label' => 'Account', 'value' => '1111'], ['label' => 'Account', 'value' => '2222']]], 'bank_details.1.label'],
    'bank label repeated in another case' => [['bank_details' => [['label' => 'IBAN', 'value' => 'GB00 1111'], ['label' => 'iban', 'value' => 'GB00 2222']]], 'bank_details.1.label'],
    'terms over 2000 characters' => [['terms_text' => str_repeat('t', 2001)], 'terms_text'],
    'empty title' => [['document_title' => ''], 'document_title'],
    'title over 100 characters' => [['document_title' => str_repeat('d', 101)], 'document_title'],
    'footer over 1000 characters' => [['invoice_footer' => str_repeat('f', 1001)], 'invoice_footer'],
]);
