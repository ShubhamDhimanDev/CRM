<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\UpdateNumberSequence;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Enums\ResetPeriod;
use App\Modules\Platform\Http\Requests\Admin\UpdateNumberSequenceRequest;
use App\Modules\Platform\Queries\NumberSequences;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The numbering section of the commerce settings (DES-0002 P6): one form for
 * each kind of document number.
 */
class NumberingController extends Controller
{
    public const string SECTION = 'platform.numbering';

    public function index(NumberSequences $sequences, SettingsSectionRegistry $sections): Response
    {
        return Inertia::render('platform/admin/numbering', [
            'section' => $sections->get(self::SECTION)?->toPageProps(),
            'sequences' => $sequences->handle(),
            'resetPeriods' => array_map(fn (ResetPeriod $period): array => ['value' => $period->value, 'label' => $period->label()], ResetPeriod::cases()),
        ]);
    }

    public function update(
        UpdateNumberSequenceRequest $request,
        NumberSequences $available,
        NumberSequenceRegistry $sequences,
        UpdateNumberSequence $updateNumberSequence,
        string $sequence,
    ): RedirectResponse {
        abort_unless($available->isAvailable($sequence), 404);

        $user = $request->user();

        $updateNumberSequence->handle($user instanceof User ? $user : null, $sequence, $request->pattern(), $request->resetPeriod(), $request->nextNumber());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Numbering of :documents saved.', ['documents' => lcfirst($sequences->get($sequence)->label)])]);

        return to_route('platform.numbering.index');
    }
}
