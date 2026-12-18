<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Models\User;
use App\Modules\Platform\Actions\RemoveBrandImage;
use App\Modules\Platform\Actions\StoreBrandImage;
use App\Modules\Platform\Enums\BrandImage;
use App\Modules\Platform\Http\Requests\StoreBrandImageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Brand logo and icon uploads for the admin brand section (DES-0002
 * "Images", TASK-0022). Both actions need `platform.settings.update`.
 */
class BrandImageController
{
    /**
     * Upload a logo or the icon and point the brand settings at it.
     */
    public function store(StoreBrandImageRequest $request, BrandImage $image, StoreBrandImage $storeBrandImage): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $storeBrandImage->handle($user, $image, $file);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':image uploaded.', ['image' => $image->label()])]);

        return back();
    }

    /**
     * Remove a logo or the icon (with the icons generated from it).
     */
    public function destroy(Request $request, BrandImage $image, RemoveBrandImage $removeBrandImage): RedirectResponse
    {
        Gate::authorize('platform.settings.update');

        /** @var User $user */
        $user = $request->user();

        $removeBrandImage->handle($user, $image);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':image removed.', ['image' => $image->label()])]);

        return back();
    }
}
