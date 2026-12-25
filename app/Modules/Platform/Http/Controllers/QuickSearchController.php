<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The top-bar search (DES-0007 "Quick search", #20): the first results of
 * every provider the user may use, as they type. Providers without results
 * are left out. A form that looks for one record type names it in `only`.
 */
class QuickSearchController extends Controller
{
    /**
     * Shorter terms match too much to help.
     */
    public const int MIN_LENGTH = 2;

    public function __invoke(Request $request, SearchProviderRegistry $providers): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate([
            'term' => ['nullable', 'string', 'max:'.FullTextSearch::MAX_LENGTH],
            'only' => ['nullable', 'string', 'max:100'],
        ]);

        $term = FullTextSearch::clean($request->string('term')->toString());
        $only = $request->filled('only') ? $request->string('only')->toString() : null;
        $groups = [];

        foreach (mb_strlen($term) < self::MIN_LENGTH ? [] : $providers->forUser($user) as $provider) {
            if ($only !== null && $provider->key() !== $only) {
                continue;
            }

            $results = $provider->results($user, $term, SearchProviderRegistry::RESULTS);

            if ($results !== []) {
                $groups[] = [
                    'key' => $provider->key(),
                    'label' => $provider->label(),
                    'results' => array_map(fn (SearchResult $result): array => $result->toArray(), $results),
                ];
            }
        }

        return response()->json(['groups' => $groups]);
    }
}
