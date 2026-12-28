<?php

use App\Modules\Platform\Data\BrandTheme;
use App\Modules\Platform\Data\Settings\BrandSettings;

/*
| Brand colours as theme tokens and the contrast warning (DES-0002 S7,
| TASK-0022).
*/

/**
 * @param  array<string, mixed>  $values
 */
function brandTheme(array $values = []): BrandTheme
{
    return new BrandTheme(BrandSettings::fromArray($values));
}

it('computes WCAG contrast ratios', function (string $first, string $second, float $ratio) {
    expect(round(BrandTheme::contrastRatio($first, $second), 2))->toBe($ratio);
})->with([
    'black on white' => ['#000000', '#FFFFFF', 21.0],
    'same colour' => ['#0F766E', '#0F766E', 1.0],
    'blue on white' => ['#2563EB', '#FFFFFF', 5.17],
    'yellow on white' => ['#FDE047', '#FFFFFF', 1.32],
]);

it('picks the foreground with the higher contrast, which always reaches 4.5:1', function (string $colour, string $foreground) {
    expect(BrandTheme::foregroundFor($colour))->toBe($foreground)
        ->and(BrandTheme::contrastRatio($colour, $foreground))->toBeGreaterThanOrEqual(BrandTheme::MIN_TEXT_CONTRAST);
})->with([
    'dark teal' => ['#0F766E', '#FFFFFF'],
    'light yellow' => ['#FDE047', '#000000'],
    'mid grey, the worst case' => ['#777777', '#000000'],
]);

it('keeps the starter primary tokens while the primary colours are the defaults', function () {
    expect(brandTheme()->variables())->toBe([
        'light' => ['--brand-accent' => '#C5F56B', '--brand-accent-foreground' => '#000000'],
        'dark' => [],
    ]);
});

it('sets only the dark tokens when only a dark-mode colour is set', function () {
    $variables = brandTheme(['primary_colour_dark' => '#5eead4'])->variables();

    expect($variables['light'])->not->toHaveKey('--primary')
        ->and($variables['dark']['--primary'])->toBe('#5EEAD4');
});

it('warns about a primary colour that is hard to read on the page background', function () {
    expect(brandTheme(['primary_colour' => '#FDE047'])->contrastWarnings())->toBe([
        ['key' => 'primary_colour', 'theme' => 'light', 'colour' => '#FDE047', 'ratio' => 1.21],
    ]);
});

it('does not warn about the accent, which is only a fill under a readable foreground', function () {
    expect(brandTheme(['accent_colour' => '#FDE047'])->contrastWarnings())->toBe([]);
});

it('warns when the dark theme falls back to a dark primary colour', function () {
    expect(brandTheme(['primary_colour' => '#0F766E'])->contrastWarnings())->toBe([
        ['key' => 'primary_colour_dark', 'theme' => 'dark', 'colour' => '#0F766E', 'ratio' => 3.3],
    ])->and(brandTheme(['primary_colour' => '#0F766E', 'primary_colour_dark' => '#5EEAD4'])->contrastWarnings())->toBe([]);
});

it('never reports a failing ratio as 4.5', function () {
    expect(brandTheme(['primary_colour' => '#007D88', 'primary_colour_dark' => '#5EEAD4'])->contrastWarnings())->toBe([
        ['key' => 'primary_colour', 'theme' => 'light', 'colour' => '#007D88', 'ratio' => 4.49],
    ]);
});

it('gives no warning for the default colours', function () {
    expect(brandTheme()->contrastWarnings())->toBe([]);
});
