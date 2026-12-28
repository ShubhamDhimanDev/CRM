<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Data\RenderedDocument;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\DocumentSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\InstalledPack;
use App\Modules\Quotes\Models\QuoteLine;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as RenderedView;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake(StoreDocument::DISK);
    MoneyFixtures::business();
    $this->set = fn (string $group, array $values) => app(UpdateSettings::class)->handle(null, $group, [...$group::defaults(), ...$values]);
});

describe('views', function () {
    beforeEach(function () {
        $this->fixtures = __DIR__.'/Fixtures/Documents';
        $this->installPack = function (): void {
            app(PackRegistry::class)->addPath("{$this->fixtures}/packs");
            InstalledPack::factory()->create(['key' => 'print-shop']);
        };
        $this->used = function (): array {
            $names = [];
            View::composer('*', function (RenderedView $view) use (&$names): void {
                $names[] = $view->name();
            });
            app(RenderDocument::class)->sample();

            return array_values(array_filter($names, fn (string $name): bool => ! str_contains($name, 'partials')));
        };
    });

    it('come from the core on a plain install', function () {
        expect(($this->used)())->toBe(['documents.platform.sample', 'documents.layout']);
    });

    it('come from the pack where it has its own', function () {
        ($this->installPack)();

        expect(($this->used)())->toBe(['pack::documents.platform.sample', 'pack::documents.layout']);
    });

    it('come from the client extension before the pack, view by view', function () {
        ($this->installPack)();
        View::addNamespace('ext', "{$this->fixtures}/extension");

        expect(($this->used)())->toBe(['ext::documents.platform.sample', 'pack::documents.layout']);
    });

    it('come from the core when the pack is gone from the server', function () {
        InstalledPack::factory()->create(['key' => 'print-shop']);

        expect(($this->used)())->toBe(['documents.platform.sample', 'documents.layout']);
    });
});

it('prints on the paper of the country, unless a size is chosen', function (?string $chosen, string $locale, ?string $country, string $size) {
    ($this->set)(RegionalSettings::class, ['currency' => 'AUD', 'locale' => $locale]);
    ($this->set)(BusinessSettings::class, ['address' => [...BusinessSettings::defaults()['address'], 'country' => $country]]);
    ($this->set)(DocumentSettings::class, ['paper_size' => $chosen]);

    expect(app(RenderDocument::class)->sample()->contents)->toContain("/MediaBox [0.000 0.000 {$size}]");
})->with([
    'a locale of Australia' => [null, 'en-AU', 'US', '595.280 841.890'],
    'a locale of the United States' => [null, 'en-US', 'AU', '612.000 792.000'],
    'a locale without a country' => [null, 'en', 'CA', '612.000 792.000'],
    'nothing known' => [null, 'en', null, '595.280 841.890'],
    'chosen A4' => ['a4', 'en-US', 'US', '595.280 841.890'],
    'chosen Letter' => ['letter', 'en-AU', 'AU', '612.000 792.000'],
]);

it('prints what people typed as text', function () {
    $typed = '<img src="http://evil.example/x.png"><b>Bold</b>';
    ($this->set)(DocumentSettings::class, ['footer_text' => $typed]);
    ($this->set)(BusinessSettings::class, ['legal_name' => $typed]);
    $quote = MoneyFixtures::quote();
    $quote->update(['title' => $typed, 'intro' => $typed, 'terms' => $typed]);
    $quote->contact->update(['display_name' => $typed]);
    QuoteLine::query()->where('quote_id', $quote->id)->update(['description' => $typed, 'sku' => $typed]);

    $content = null;
    View::composer('documents.quotes.quote', function (RenderedView $view) use (&$content): void {
        $content ??= [$view->name(), $view->getData()];
    });
    app(RenderDocument::class)->handle('quotes.quote', $quote->refresh());
    $html = View::make(...$content)->render();

    expect($html)->toContain('&lt;b&gt;Bold&lt;/b&gt;')->not->toContain('<b>Bold')->not->toContain('<img')
        ->and(substr_count($html, '&lt;b&gt;'))->toBeGreaterThanOrEqual(7);
});

describe('the logo', function () {
    beforeEach(function () {
        $this->logo = function (?string $contents): ?array {
            if ($contents !== null) {
                Storage::disk('public')->put('brand/logo.png', $contents);
            }
            ($this->set)(BrandSettings::class, ['display_name' => 'Acme Tyres', 'logo_path' => 'brand/logo.png']);
            $logo = null;
            View::composer('documents.layout', function (RenderedView $view) use (&$logo): void {
                $logo = $view->getData()['logo'];
            });
            expect(app(RenderDocument::class)->sample()->contents)->toStartWith('%PDF-');

            return $logo;
        };
        $this->picture = function (int $width, int $height, string $write = 'imagepng'): string {
            ob_start();
            $write(imagecreatetruecolor($width, $height));

            return (string) ob_get_clean();
        };
    });

    it('is embedded and fits its place', function (int $width, int $height, string $write, array $size) {
        $logo = ($this->logo)(($this->picture)($width, $height, $write));

        expect([$logo['width'], $logo['height']])->toBe($size)
            ->and($logo['src'])->toStartWith('data:image/png;base64,');
    })->with([
        'wide' => [2200, 320, 'imagepng', [220, 32]],
        'high' => [100, 640, 'imagejpeg', [10, 64]],
        'small, WebP' => [22, 6, 'imagewebp', [220, 60]],
        'a line' => [5000, 1, 'imagepng', [220, 1]],
    ]);

    it('gives way to the name when it cannot be printed', function (Closure $contents) {
        expect(($this->logo)($contents->call($this)))->toBeNull();
    })->with([
        'missing' => [fn () => null],
        'no picture' => [fn () => 'not a picture'],
        'cut off' => [fn () => substr(($this->picture)(300, 100), 0, 40)],
        'too many pixels' => [fn () => ($this->picture)(4001, 4000)],
    ]);
});

it('numbers the pages of a document that needs more than one', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $short = app(RenderDocument::class)->handle(Invoice::ALIAS, $invoice);
    $invoice->update(['notes' => str_repeat("A long note.\n", 200)]);

    $long = app(RenderDocument::class)->handle(Invoice::ALIAS, $invoice->refresh());

    expect(substr_count($short->contents, '/MediaBox'))->toBeLessThan(substr_count($long->contents, '/MediaBox'))
        ->and($long->number)->toBe($invoice->number);
});

it('keeps a file by its record, so that none replaces that of another', function () {
    $this->travelTo('2026-12-31 23:30:00');
    ($this->set)(RegionalSettings::class, ['currency' => 'AUD', 'timezone' => 'Australia/Sydney']);
    $store = fn (int $id, ?string $number, string $contents): string => app(StoreDocument::class)->handle(new RenderedDocument('billing.invoice', $id, 'Tax invoice', $number, $contents));

    expect($store(7, 'INV/2027/0001', 'first'))->toBe('documents/billing/2027/invoice-7-INV-2027-0001.pdf')
        ->and($store(8, 'INV-2027-0001', 'second'))->toBe('documents/billing/2027/invoice-8-INV-2027-0001.pdf')
        ->and($store(9, '../../..', 'third'))->toBe('documents/billing/2027/invoice-9-document.pdf')
        ->and($store(10, null, 'fourth'))->toBe('documents/billing/2027/invoice-10-Tax-invoice.pdf')
        ->and($store(7, 'INV/2027/0001', 'again'))->toBe('documents/billing/2027/invoice-7-INV-2027-0001.pdf');
    Storage::disk(StoreDocument::DISK)->assertExists('documents/billing/2027/invoice-7-INV-2027-0001.pdf', 'again');
});
