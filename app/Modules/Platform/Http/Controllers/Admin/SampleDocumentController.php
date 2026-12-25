<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Actions\RespondWithPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * The sample PDF of the document settings section, made with the saved
 * settings. Its route needs the permission of the section.
 */
class SampleDocumentController extends Controller
{
    public function __invoke(RenderDocument $renderDocument, RespondWithPdf $respond): Response
    {
        return $respond->made($renderDocument->sample());
    }
}
