<?php

use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Data\Settings\JobSheetSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingChecklistItem;
use App\Modules\Scheduling\Models\BookingPhoto;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    storeSettings(RegionalSettings::class, ['timezone' => 'UTC']);
    $this->travelTo(CarbonImmutable::parse('2027-02-01T08:00:00Z'));
    $this->office = salesOffice();
    $deal = Deal::factory()->for(Pipeline::factory()->default()->withStages()->create())->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->booking = Booking::factory()->forDeal($deal)->create([
        'technician_id' => $this->office['technician']->id,
        'starts_at' => '2027-02-01 09:00:00',
        'address_line1' => '1 Main St & Co',
        'locality' => 'Bondi',
    ]);
    $this->photo = fn (): UploadedFile => UploadedFile::fake()->image('photo.jpg', 2000, 1000);
    $this->sign = fn () => $this->post(route('scheduling.bookings.signature.store', $this->booking), ['name' => 'Ann Smith', 'file' => UploadedFile::fake()->image('signature.png', 900, 360)]);
});

test('a technician ticks the checklist, and it is kept when the job is done', function () {
    storeSettings(JobSheetSettings::class, ['checklist' => ['Parts checked', 'Work tested']]);
    $this->actingAs($this->office['technician']);
    $tick = fn (string $label, bool $isDone) => $this->put(route('scheduling.bookings.checklist.update', $this->booking), ['label' => $label, 'is_done' => $isDone]);

    $tick('Parts checked', true)->assertSessionHasNoErrors()->assertRedirect(route('scheduling.bookings.show', $this->booking));
    $tick('Work tested', true);
    $tick('Work tested', false);
    $tick('Something else', true)->assertSessionHasErrors('label');

    $this->get(route('scheduling.bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
        ->has('booking.sheet.checklist', 2)
        ->where('booking.sheet.checklist.0.label', 'Parts checked')
        ->where('booking.sheet.checklist.0.doneBy', $this->office['technician']->name)
        ->where('booking.sheet.checklist.1.doneAt', null));

    $this->post(route('scheduling.bookings.complete', $this->booking))->assertSessionHasNoErrors();
    app(UpdateSettings::class)->handle($this->office['admin'], JobSheetSettings::class, ['checklist' => ['Something new']]);

    $this->get(route('scheduling.bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
        ->where('booking.status', 'completed')
        ->has('booking.sheet.checklist', 2)
        ->where('booking.sheet.checklist.0.label', 'Parts checked')
        ->where('booking.sheet.checklist.1.label', 'Work tested')
        ->where('booking.sheet.checklist.1.doneAt', null));
    $tick('Work tested', true)->assertSessionHasErrors('booking');
});

test('a changed checklist reaches jobs that are booked already and keeps their ticks', function () {
    storeSettings(JobSheetSettings::class, ['checklist' => ['Old', 'Both']]);
    $this->actingAs($this->office['technician']);
    $this->put(route('scheduling.bookings.checklist.update', $this->booking), ['label' => 'Old', 'is_done' => true]);

    app(UpdateSettings::class)->handle($this->office['admin'], JobSheetSettings::class, ['checklist' => ['New', 'Both']]);

    expect(collect($this->get(route('scheduling.bookings.show', $this->booking))->inertiaProps('booking.sheet.checklist'))->pluck('label')->all())->toBe(['New', 'Both', 'Old']);
});

test('a photo is made smaller, kept off the public disk and shown to who sees the job', function () {
    Storage::fake('public');
    $this->actingAs($this->office['technician'])->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => ($this->photo)()])->assertSessionHasNoErrors();

    $photo = BookingPhoto::query()->sole();
    expect([$photo->width, $photo->height])->toBe([1600, 800])
        ->and(getimagesizefromstring((string) Storage::disk('local')->get($photo->thumbnail_path))[0])->toBe(400)
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $address = route('scheduling.bookings.photos.show', [$this->booking, $photo]);
    $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($this->office['agent'])->get($address)->assertOk();
    $this->actingAs($this->office['colleague'])->get($address)->assertForbidden();
    auth()->logout();
    $this->get($address)->assertRedirect(route('login'));
});

test('a photo taken with the phone upright stands upright and loses its hidden details', function () {
    // A wide JPEG with an EXIF note that says "turn it a quarter to the right".
    $plain = UploadedFile::fake()->image('p.jpg', 200, 100);
    $jpeg = $plain->getContent();
    $tiff = "MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
    $exif = "Exif\x00\x00{$tiff}";
    $file = UploadedFile::fake()->createWithContent('p.jpg', "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));

    $this->actingAs($this->office['technician'])->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => $file])->assertSessionHasNoErrors();

    $photo = BookingPhoto::query()->sole();
    expect([$photo->width, $photo->height])->toBe([100, 200])
        ->and((string) Storage::disk('local')->get($photo->path))->not->toContain('Exif');
})->skip(! function_exists('exif_read_data'), 'Needs the exif extension.');

test('only images are taken as photos', function (UploadedFile $file) {
    $this->actingAs($this->office['technician'])->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => $file])->assertSessionHasErrors('file');

    expect(BookingPhoto::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'a page named as a photo' => fn () => UploadedFile::fake()->createWithContent('photo.jpg', '<html><script>alert(1)</script></html>'),
    'an SVG' => fn () => UploadedFile::fake()->createWithContent('photo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'more pixels than fit in memory' => fn () => UploadedFile::fake()->image('photo.png', 4097, 1),
]);

test('a deleted photo takes its files with it, and a photo is only reached through its own job', function () {
    $this->actingAs($this->office['technician'])->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => ($this->photo)()]);
    $photo = BookingPhoto::query()->sole();
    $other = Booking::factory()->create(['technician_id' => $this->office['technician']->id]);

    $this->get(route('scheduling.bookings.photos.show', [$other, $photo]))->assertNotFound();
    $this->delete(route('scheduling.bookings.photos.destroy', [$other, $photo]))->assertNotFound();
    $this->delete(route('scheduling.bookings.photos.destroy', [$this->booking, $photo]))->assertSessionHasNoErrors();

    expect(BookingPhoto::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('the customer signs from the day of the job on, and signing again replaces it', function () {
    storeSettings(JobSheetSettings::class, ['signature_statement' => 'The tyres were fitted.']);
    $this->actingAs($this->office['technician']);

    $this->travelTo(CarbonImmutable::parse('2027-01-31T08:00:00Z'));
    ($this->sign)()->assertSessionHasErrors('booking');
    expect(Storage::disk('local')->allFiles())->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2027-02-01T10:00:00Z'));
    ($this->sign)()->assertSessionHasNoErrors();
    $first = $this->booking->refresh()->signature_path;
    ($this->sign)()->assertSessionHasNoErrors();

    expect($this->booking->refresh()->signed_by_name)->toBe('Ann Smith')
        ->and($this->booking->signature_statement)->toBe('The tyres were fitted.')
        ->and($this->booking->signature_path)->not->toBe($first)
        ->and(Storage::disk('local')->allFiles())->toBe([$this->booking->signature_path]);
    $this->get(route('scheduling.bookings.signature.show', $this->booking))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($this->office['colleague'])->get(route('scheduling.bookings.signature.show', $this->booking))->assertForbidden();
});

test('what the settings ask for is recorded, or the note says why not', function () {
    storeSettings(JobSheetSettings::class, ['checklist' => ['Work tested'], 'asks_checklist' => true, 'asks_photo' => true, 'asks_signature' => true]);
    $this->actingAs($this->office['technician']);
    $complete = fn (array $fields = []) => $this->post(route('scheduling.bookings.complete', $this->booking), $fields);

    $complete()->assertSessionHasErrors(['note' => 'Still missing: the whole checklist, a photo, the signature of the customer. Add it, or write here why it is missing.']);
    $this->put(route('scheduling.bookings.checklist.update', $this->booking), ['label' => 'Work tested', 'is_done' => true]);
    $this->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => ($this->photo)()]);
    $complete()->assertSessionHasErrors(['note' => 'Still missing: the signature of the customer. Add it, or write here why it is missing.']);
    expect($this->booking->refresh()->status)->toBe(BookingStatus::Scheduled);

    $complete(['note' => 'Nobody was at home.'])->assertSessionHasNoErrors();
    expect($this->booking->refresh()->status)->toBe(BookingStatus::Completed);
});

test('only who completes a job records on it, and nobody once it is done', function (string $user, string $status) {
    storeSettings(JobSheetSettings::class, ['checklist' => ['Work tested']]);
    $this->booking->update(['status' => $status]);
    $this->actingAs($this->office[$user]);
    $refused = fn ($response) => $user === 'technician' ? $response->assertSessionHasErrors('booking') : $response->assertForbidden();

    $refused($this->put(route('scheduling.bookings.checklist.update', $this->booking), ['label' => 'Work tested', 'is_done' => true]));
    $refused($this->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => ($this->photo)()]));
    $refused(($this->sign)());

    expect(BookingChecklistItem::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([['agent', 'scheduled'], ['accounts', 'scheduled'], ['colleague', 'scheduled'], ['technician', 'completed'], ['technician', 'cancelled']]);

test('my jobs lead to the address and show what is done today', function () {
    $done = Booking::factory()->completed()->create(['technician_id' => $this->office['technician']->id, 'starts_at' => '2027-02-01 06:00:00']);
    Booking::factory()->completed()->create(['technician_id' => $this->office['technician']->id, 'starts_at' => '2027-01-31 06:00:00']);

    $this->actingAs($this->office['technician'])->get(route('scheduling.my-jobs'))->assertInertia(fn (Assert $page) => $page
        ->where('jobs.0.directionsUrl', 'https://www.google.com/maps/dir/?api=1&destination=1%20Main%20St%20%26%20Co%2C%20Bondi')
        ->where('done', fn ($jobs): bool => collect($jobs)->pluck('id')->all() === [$done->id]));
});

test('erasing a customer erases the photos and signatures of their jobs', function () {
    $this->actingAs($this->office['technician'])->post(route('scheduling.bookings.photos.store', $this->booking), ['file' => ($this->photo)()]);
    ($this->sign)();
    $this->post(route('scheduling.bookings.complete', $this->booking));
    expect(Storage::disk('local')->allFiles())->toHaveCount(3);
    $this->travel(1)->days();
    $this->booking->deal->update(['status' => DealStatus::Won]);

    app(EraseContact::class)->handle($this->office['admin'], $this->booking->contact);

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(BookingPhoto::query()->count())->toBe(0)
        ->and($this->booking->refresh()->only(['signature_path', 'signed_by_name']))->toBe(['signature_path' => null, 'signed_by_name' => null]);
});

test('Claude ticks the checklist and adds a photo', function () {
    storeSettings(JobSheetSettings::class, ['checklist' => ['Work tested']]);
    $file = UploadedFile::fake()->image('p.png', 50, 50);
    $image = base64_encode($file->getContent());
    $technician = $this->office['technician'];
    grantPermissions($technician->roles->sole(), ['assistant.connection.use']);

    $ticked = callTool($technician, 'change-admin', ['action' => 'scheduling.bookings.checklist.update', 'parameters' => ['booking' => $this->booking->id], 'fields' => ['label' => 'Work tested', 'is_done' => true]]);
    $added = callTool($technician, 'upload-to-admin', ['action' => 'scheduling.bookings.photos.store', 'parameters' => ['booking' => $this->booking->id], 'file_name' => 'p.png', 'content' => $image]);

    toolData($ticked);
    toolData($added);
    expect(BookingChecklistItem::query()->sole()->done_by)->toBe($technician->id)->and(BookingPhoto::query()->count())->toBe(1);
});
