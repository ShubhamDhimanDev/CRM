<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\DocumentRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\BrandTheme;
use App\Modules\Platform\Data\DocumentData;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\RenderedDocument;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\DocumentSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Queries\BrandAssets;
use App\Modules\Platform\Queries\DocumentViews;
use App\Modules\Platform\Queries\SampleDocument;
use Barryvdh\DomPDF\PDF;
use GdImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Makes the PDF of a record with the brand's layout (DES-0009 T9, "PDF
 * documents"). It writes nothing; `StoreDocument` keeps the file.
 *
 * Do not call it inside a transaction: it can take a second or more. The
 * caller authorises reading the record.
 */
class RenderDocument
{
    /**
     * The box the logo is printed in, in the pixels of the layout.
     */
    private const int LOGO_WIDTH = 220;

    private const int LOGO_HEIGHT = 64;

    /**
     * Decoding a larger logo could use up the memory; the name is printed instead.
     */
    private const int LOGO_PIXELS_MAX = 16_000_000;

    public function __construct(
        private readonly DocumentRegistry $documents,
        private readonly DocumentViews $documentViews,
        private readonly Settings $settings,
        private readonly BrandAssets $brandAssets,
        private readonly SampleDocument $sample,
    ) {}

    /**
     * @param  string  $key  A registered document, for example `billing.invoice`
     *
     * @throws InvalidArgumentException when no module registered the key or it has no view
     */
    public function handle(string $key, Model $record): RenderedDocument
    {
        $id = $record->getKey();

        return $this->render($key, $this->documents->builder($key)->data($record), is_int($id) ? $id : 0);
    }

    /**
     * A document that is of no record, such as a report.
     *
     * @param  string  $key  Names its view, for example `reporting.report`
     *
     * @throws InvalidArgumentException when it has no view
     */
    public function withData(string $key, DocumentData $data): RenderedDocument
    {
        return $this->render($key, $data, 0);
    }

    /**
     * An example of the layout, for the settings page of documents. It is of
     * no record, so no module registers it.
     */
    public function sample(): RenderedDocument
    {
        return $this->render(SampleDocument::KEY, $this->sample->data(), 0);
    }

    private function render(string $key, DocumentData $data, int $recordId): RenderedDocument
    {
        $brand = $this->settings->get(BrandSettings::class);
        $business = $this->settings->get(BusinessSettings::class);
        $regional = $this->settings->get(RegionalSettings::class);
        $documents = $this->settings->get(DocumentSettings::class);
        $primary = (new BrandTheme($brand))->colours()['primary'];

        $html = $this->documentViews->find($key)->with([
            ...$data->view,
            'layout' => $this->documentViews->find(DocumentViews::LAYOUT)->name(),
            'title' => $data->title,
            'number' => $data->number,
            'seller' => $data->seller ?? DocumentSeller::fromSettings($business, $brand),
            'locale' => $regional->locale,
            'logo' => $this->logo($brand->logo_path),
            'primaryColour' => $primary,
            'primaryForeground' => BrandTheme::foregroundFor($primary),
            'footerText' => $documents->footer_text,
        ])->render();

        File::ensureDirectoryExists(config()->string('dompdf.options.font_cache'));

        $pdf = app(PDF::class);
        $pdf->setPaper($documents->paperSize($regional, $business)->value);
        $pdf->loadHTML($html);
        $pdf->addInfo(['Title' => trim("{$data->title} {$data->number}")]);
        $pdf->render();
        $this->numberPages($pdf);

        return new RenderedDocument($key, $recordId, $data->title, $data->number, $pdf->output());
    }

    /**
     * Writes "1 / 3" at the bottom right when there is more than one page;
     * the number of pages is known only after the layout.
     */
    private function numberPages(PDF $pdf): void
    {
        $canvas = $pdf->getCanvas();

        if ($canvas->get_page_count() < 2) {
            return;
        }

        $canvas->page_text(
            $canvas->get_width() - 62,
            $canvas->get_height() - 34,
            '{PAGE_NUM} / {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans'),
            7.5,
            [0.45, 0.45, 0.45],
        );
    }

    /**
     * The logo as an embedded PNG at twice its printed size, or null when
     * there is none or it cannot be read.
     *
     * @return array{src: string, width: int, height: int}|null
     */
    private function logo(?string $path): ?array
    {
        $contents = $path === null ? null : $this->brandAssets->disk()->get($path);
        $size = $contents === null ? false : @getimagesizefromstring($contents);

        if ($contents === null || $size === false || $size[0] * $size[1] > self::LOGO_PIXELS_MAX) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if (! $source instanceof GdImage) {
            return null;
        }

        $scale = min(self::LOGO_WIDTH / $size[0], self::LOGO_HEIGHT / $size[1]);
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));

        $canvas = imagecreatetruecolor($width * 2, $height * 2);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width * 2, $height * 2, $size[0], $size[1]);

        ob_start();
        imagepng($canvas);

        return ['src' => 'data:image/png;base64,'.base64_encode((string) ob_get_clean()), 'width' => $width, 'height' => $height];
    }
}
