<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\CreateSavedView;
use App\Modules\Platform\Actions\DeleteSavedView;
use App\Modules\Platform\Actions\UpdateSavedView;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Enums\SavedViewVisibility;
use App\Modules\Platform\Http\Requests\StoreSavedViewRequest;
use App\Modules\Platform\Http\Requests\UpdateSavedViewRequest;
use App\Modules\Platform\Models\SavedView;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Saved views of any list (DES-0005 "Saved views"). Every change needs the
 * list: its module enabled and its view permission. A personal view is its
 * owner's alone, so another user's is "not found"; a shared view is
 * created, changed and deleted only with `platform.saved_view.share`.
 * After a save the page gets the view's id as the `savedView` flash.
 */
class SavedViewController extends Controller
{
    public const string SHARE_PERMISSION = SavedView::SHARE_PERMISSION;

    public function __construct(
        private readonly ListRegistry $lists,
        private readonly ListQuery $listQuery,
    ) {}

    public function store(StoreSavedViewRequest $request, string $list, CreateSavedView $createSavedView): RedirectResponse
    {
        $user = $this->actor($request);
        abort_unless($this->lists->has($list), 404);
        abort_unless($this->lists->canView($user, $list), 403);

        $visibility = $request->visibility();
        abort_if($visibility === SavedViewVisibility::Shared && ! $user->can(self::SHARE_PERMISSION), 403);

        $state = $this->listQuery->resolve($this->lists->schemaFor($list, $user), $request->listInput())->state;
        $view = $createSavedView->handle($user, $list, $request->string('name')->toString(), $visibility, $state);

        Inertia::flash('savedView', ['id' => $view->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':view saved.', ['view' => $view->name])]);

        return back();
    }

    public function update(UpdateSavedViewRequest $request, SavedView $savedView, UpdateSavedView $updateSavedView): RedirectResponse
    {
        $user = $this->actor($request);
        $this->authorizeChange($user, $savedView);

        $state = $request->changesState()
            ? $this->listQuery->resolve($this->lists->schemaFor($savedView->list_key, $user), $request->listInput(), $savedView)->state
            : null;

        $view = $updateSavedView->handle($user, $savedView, $request->newName(), $state);

        Inertia::flash('savedView', ['id' => $view->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':view saved.', ['view' => $view->name])]);

        return back();
    }

    public function destroy(Request $request, SavedView $savedView, DeleteSavedView $deleteSavedView): RedirectResponse
    {
        $user = $this->actor($request);
        $this->authorizeChange($user, $savedView);

        $deleteSavedView->handle($user, $savedView);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':view deleted.', ['view' => $savedView->name])]);

        return $this->backWithout($savedView);
    }

    /**
     * Back to the page the user came from; to the plain list when that page
     * showed the deleted view, whose address no longer exists.
     */
    private function backWithout(SavedView $deleted): RedirectResponse
    {
        $previous = url()->previous();
        parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);

        return ($query['view'] ?? null) === (string) $deleted->id
            ? redirect()->to(Str::before($previous, '?'))
            : back();
    }

    /**
     * Another user's personal view does not exist for this user; a shared
     * view needs the share permission; either needs the list.
     */
    private function authorizeChange(User $user, SavedView $view): void
    {
        abort_unless($view->isVisibleTo($user), 404);
        abort_unless($this->lists->canView($user, $view->list_key), 403);
        abort_if($view->isShared() && ! $user->can(self::SHARE_PERMISSION), 403);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
