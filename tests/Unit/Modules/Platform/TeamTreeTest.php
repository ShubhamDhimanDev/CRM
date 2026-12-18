<?php

use App\Modules\Platform\Queries\TeamTree;

/**
 * region (1) -> branch (2) -> team (3) -> squad (4); a sibling branch (5)
 * under the region, and a second root (6).
 *
 * @return array<int, int|null>
 */
function sampleTree(): array
{
    return [1 => null, 2 => 1, 3 => 2, 4 => 3, 5 => 1, 6 => null];
}

it('finds the given teams and all their descendants, sorted', function (array $teamIds, array $expected) {
    expect(TeamTree::withDescendants(sampleTree(), $teamIds))->toBe($expected);
})->with([
    'a root' => [[1], [1, 2, 3, 4, 5]],
    'a middle team' => [[2], [2, 3, 4]],
    'a leaf' => [[4], [4]],
    'overlapping teams' => [[3, 2, 6], [2, 3, 4, 6]],
    'no teams' => [[], []],
]);

it('measures the depth of a team from the root', function (int $teamId, int $depth) {
    expect(TeamTree::depthOf(sampleTree(), $teamId))->toBe($depth);
})->with([
    'a root' => [1, 1],
    'a branch' => [2, 2],
    'a squad' => [4, 4],
]);

it('measures how many levels a team and its sub-teams span', function (int $teamId, int $height) {
    expect(TeamTree::heightOf(sampleTree(), $teamId))->toBe($height);
})->with([
    'a leaf' => [4, 1],
    'a team with one level below' => [3, 2],
    'a region with three levels below' => [1, 4],
]);
