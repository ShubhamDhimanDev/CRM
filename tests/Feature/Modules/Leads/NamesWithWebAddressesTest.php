<?php

use App\Modules\Leads\Actions\MapFormFields;
use App\Modules\Leads\Models\LeadSource;

/*
| The acknowledgement email greets people by the name they typed in a form, so
| a web address in a name must not become a link in it (REV-0022).
*/

test('a web address in a name goes into the message', function (string $name) {
    $source = LeadSource::factory()->create(['field_map' => ['name' => 'contact.first_name', 'email' => 'contact.email', 'text' => 'message']]);

    $lead = app(MapFormFields::class)->handle($source, ['name' => $name, 'email' => 'sam@example.com', 'text' => 'Hello']);

    expect($lead->contact->firstName)->toBe('')
        ->and($lead->contact->email)->toBe('sam@example.com')
        ->and($lead->message)->toBe("Hello\n\nname: {$name}");
})->with(['see https://example.com/offer', 'www.example.com']);

test('a dot inside a name gets a space behind it', function (string $name, string $stored) {
    $source = LeadSource::factory()->create(['field_map' => ['name' => 'contact.first_name']]);

    expect(app(MapFormFields::class)->handle($source, ['name' => $name])->contact->firstName)->toBe($stored);
})->with([
    ['example.com', 'example. com'],
    ['Md.Rahman', 'Md. Rahman'],
    ['J. R.', 'J. R.'],
    ['Zoë', 'Zoë'],
]);
