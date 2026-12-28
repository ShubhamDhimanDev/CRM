<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Scheduling\Actions\AddJobPhoto;
use App\Modules\Scheduling\Actions\DeleteJobPhoto;
use App\Modules\Scheduling\Actions\SignJob;
use App\Modules\Scheduling\Actions\TickChecklistItem;
use App\Modules\Scheduling\Http\Requests\JobImageRequest;
use App\Modules\Scheduling\Http\Requests\SignJobRequest;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the technician records on a job (DES-0022): checklist, photos and the
 * customer's signature. Who sees the job sees the images; who completes it
 * changes them.
 */
class JobSheetController extends Controller
{
    /**
     * Personal data, so only the browser of the reader keeps a copy.
     */
    private const array IMAGE_HEADERS = [
        'Cache-Control' => 'private, max-age=3600',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'",
    ];

    public function tick(Request $request, Booking $booking, TickChecklistItem $tickChecklistItem): RedirectResponse
    {
        Gate::authorize('complete', $booking);
        $request->validate(['label' => ['required', 'string'], 'is_done' => ['required', 'boolean']]);

        $tickChecklistItem->handle($this->actor($request), $booking, $request->string('label')->toString(), $request->boolean('is_done'));

        return $this->back($booking);
    }

    public function storePhoto(JobImageRequest $request, Booking $booking, AddJobPhoto $addJobPhoto): RedirectResponse
    {
        Gate::authorize('complete', $booking);

        $addJobPhoto->handle($this->actor($request), $booking, $request->upload());

        return $this->back($booking);
    }

    public function photo(Request $request, Booking $booking, BookingPhoto $photo): Response
    {
        Gate::authorize('view', $booking);
        abort_unless($photo->booking_id === $booking->id, 404);

        return $this->image($request->query('size') === 'small' ? $photo->thumbnail_path : $photo->path, "job-{$booking->id}-{$photo->id}.jpg");
    }

    public function destroyPhoto(Booking $booking, BookingPhoto $photo, DeleteJobPhoto $deleteJobPhoto): RedirectResponse
    {
        Gate::authorize('complete', $booking);
        abort_unless($photo->booking_id === $booking->id, 404);

        $deleteJobPhoto->handle($photo);

        return $this->back($booking, __('Photo deleted.'));
    }

    public function sign(SignJobRequest $request, Booking $booking, SignJob $signJob): RedirectResponse
    {
        Gate::authorize('complete', $booking);

        $signJob->handle($booking, $request->string('name')->trim()->toString(), $request->upload());

        return $this->back($booking, __('Signature saved.'));
    }

    public function signature(Booking $booking): Response
    {
        Gate::authorize('view', $booking);
        abort_if($booking->signature_path === null, 404);

        return $this->image($booking->signature_path, "job-{$booking->id}-signature.png");
    }

    private function image(string $path, string $name): Response
    {
        $disk = Storage::disk(StoreDocument::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $name, self::IMAGE_HEADERS);
    }

    private function back(Booking $booking, ?string $message = null): RedirectResponse
    {
        if ($message !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        }

        return Gate::allows('view', $booking) ? to_route('scheduling.bookings.show', $booking) : to_route('scheduling.my-jobs');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
