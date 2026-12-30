<?php

namespace App\Modules\Leads\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leads\Actions\KeepUnfinishedForm;
use App\Modules\Leads\Actions\ReceiveFormSubmission;
use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\EmbeddedForm;
use App\Modules\Leads\Queries\FormFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * The public address websites post their forms to (DES-0007 "Lead capture",
 * K8, K18): no session, no CSRF token and no data in the answer. An unknown,
 * switched-off or archived form is "not found", so nobody can tell which
 * keys exist.
 */
class FormCaptureController extends Controller
{
    /**
     * The largest post accepted, in bytes.
     */
    private const int MAX_BYTES = 64 * 1024;

    private const string EMBED_SCRIPT = 'js/embed/lead-form.js';

    /**
     * How long a browser may keep the script: a changed form shows within
     * this time.
     */
    private const int EMBED_CACHE_SECONDS = 300;

    public function store(Request $request, string $publicKey, ReceiveFormSubmission $receiveFormSubmission): JsonResponse|RedirectResponse
    {
        $source = $this->source($publicKey);

        if ($source === null) {
            return $this->allowWebsite($request, null, $this->message(__('Form not found.'), 404));
        }

        if ($this->isTooLarge($request)) {
            return $this->allowWebsite($request, $source, $this->message(__('The form is too large.'), 413));
        }

        $submission = $receiveFormSubmission->handle(
            $source,
            $this->input($request),
            $request->header('Origin'),
            $request->ip(),
            $request->userAgent(),
        );

        // A bot that filled in the hidden field is not told it was noticed.
        $response = match ($submission->status->isRejected() ? RejectionReason::from((string) $submission->rejection) : null) {
            RejectionReason::WebsiteNotAllowed => $this->message(__('This website may not use this form.'), 403),
            RejectionReason::NoContactDetails => $this->message(__('Enter a name, a valid email or a phone number.'), 422),
            RejectionReason::CaptchaMissing, RejectionReason::CaptchaFailed => $this->message(__('We could not confirm that you are not a robot. Please try again.'), 422),
            RejectionReason::SourceInactive => $this->message(__('Form not found.'), 404),
            RejectionReason::Honeypot, null => $this->accepted($request, $source),
        };

        return $this->allowWebsite($request, $source, $response);
    }

    /**
     * What a visitor typed in a form they have not sent (DES-0021 "Unfinished
     * forms", #4). The page is closing, so nobody reads the answer: it is the
     * same whether anything was kept or not.
     */
    public function unfinished(Request $request, string $publicKey, KeepUnfinishedForm $keepUnfinishedForm): Response
    {
        $source = $this->source($publicKey);

        if ($source !== null && ! $this->isTooLarge($request)) {
            $keepUnfinishedForm->handle($source, $this->input($request), $request->header('Origin'), $request->ip(), $request->userAgent());
        }

        return $this->allowWebsite($request, $source, response()->noContent());
    }

    /**
     * The products that fit what a visitor chose in the product finder, and
     * what can still be chosen (DES-0032). Public, like the form.
     */
    public function products(Request $request, string $publicKey, FormFinder $formFinder): JsonResponse
    {
        $source = $this->source($publicKey);

        if ($source === null || ! FormOptions::of($source)->hasFinder || ! $formFinder->isAvailable()) {
            return $this->allowWebsite($request, $source, $this->message(__('Form not found.'), 404));
        }

        $options = FormOptions::of($source);

        if (! $options->allowsOrigin($request->header('Origin'))) {
            return $this->allowWebsite($request, $source, $this->message(__('This website may not use this form.'), 403));
        }

        return $this->allowWebsite($request, $source, response()->json($formFinder->find($options, FormFields::clean($request->query->all()))));
    }

    /**
     * The question a browser asks before a script on another website may post.
     */
    public function preflight(Request $request, string $publicKey): Response
    {
        $source = $this->source($publicKey);
        $response = response()->noContent($source === null ? 404 : 204);

        $response->headers->add([
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'Content-Type, Accept, X-Requested-With',
            'Access-Control-Max-Age' => '3600',
        ]);

        return $this->allowWebsite($request, $source, $response);
    }

    /**
     * The script that shows the form on a website. For a form that takes no
     * posts it is empty, so the website shows nothing and logs no error.
     */
    public function embed(string $publicKey, EmbeddedForm $embeddedForm): Response
    {
        $source = $this->source($publicKey);
        $script = '/* '.__('Form not found.').' */';

        if ($source !== null) {
            $form = json_encode($embeddedForm->handle($source), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
            $script = "(function () {\n".File::get(resource_path(self::EMBED_SCRIPT))."\ncrmLeadForm({$form}, document.currentScript);\n})();\n";
        }

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age='.self::EMBED_CACHE_SECONDS,
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function isTooLarge(Request $request): bool
    {
        return (int) $request->header('Content-Length') > self::MAX_BYTES || strlen($request->getContent()) > self::MAX_BYTES;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function input(Request $request): array
    {
        return $request->isJson() ? $request->json()->all() : $request->request->all();
    }

    private function source(string $publicKey): ?LeadSource
    {
        $source = LeadSource::query()->where('public_key', $publicKey)->where('type', SourceType::Form)->first();

        return $source?->acceptsSubmissions() === true ? $source : null;
    }

    /**
     * A form without a script leaves the website, so it is sent on to the
     * success page; a script gets the answer.
     */
    private function accepted(Request $request, LeadSource $source): JsonResponse|RedirectResponse
    {
        $successUrl = FormOptions::of($source)->successUrl;
        $isPageVisit = ! $request->isJson() && ! $request->expectsJson() && in_array($request->header('Sec-Fetch-Mode'), [null, 'navigate'], true);

        return $successUrl !== null && $isPageVisit
            ? redirect()->away($successUrl, 303)
            : $this->message(__('Thank you. We received your message.'), 202);
    }

    private function message(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }

    /**
     * Lets scripts on the form's websites read the answer (CORS).
     *
     * @template TResponse of BaseResponse
     *
     * @param  TResponse  $response
     * @return TResponse
     */
    private function allowWebsite(Request $request, ?LeadSource $source, BaseResponse $response): BaseResponse
    {
        $options = $source === null ? null : FormOptions::of($source);
        $origin = $request->header('Origin');
        $response->headers->set('Cache-Control', 'no-store');

        if ($options === null || $options->allowedOrigins === []) {
            $response->headers->set('Access-Control-Allow-Origin', '*');

            return $response;
        }

        $response->headers->set('Vary', 'Origin');

        if ($origin !== null && $options->allowsOrigin($origin)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
        }

        return $response;
    }
}
