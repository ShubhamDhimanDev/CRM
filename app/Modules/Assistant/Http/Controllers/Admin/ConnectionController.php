<?php

namespace App\Modules\Assistant\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assistant\Actions\DisconnectAssistant;
use App\Modules\Assistant\Queries\AssistantConnections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Claude page: how to connect, and the user's own connections.
 */
class ConnectionController extends Controller
{
    public function index(Request $request, AssistantConnections $connections): Response
    {
        return Inertia::render('assistant/admin/connections', [
            'serverUrl' => route('assistant.mcp'),
            'connections' => $connections->handle($this->actor($request)),
        ]);
    }

    public function destroy(Request $request, string $client, DisconnectAssistant $disconnectAssistant): RedirectResponse
    {
        $actor = $this->actor($request);

        if ($disconnectAssistant->handle($actor, $actor, $client)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Claude disconnected.')]);
        }

        return to_route('assistant.connections.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
