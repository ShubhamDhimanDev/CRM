<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\Tag;
use App\Modules\Platform\Queries\TagSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tag names that start with the typed text, for the tag input and the tag
 * filter (DES-0005 "Tags", TASK-0030). The vocabulary is shared by the whole
 * install, so every signed-in user may read it; tagging a record needs that
 * record's own permission.
 */
class TagSuggestionController extends Controller
{
    public function __invoke(Request $request, TagSearch $tags): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:'.Tag::MAX_LENGTH]]);

        return response()->json([
            'tags' => $tags->search($request->string('search')->toString())
                ->map(fn (Tag $tag): array => ['id' => $tag->id, 'name' => $tag->name, 'colour' => $tag->colour])
                ->values(),
        ]);
    }
}
