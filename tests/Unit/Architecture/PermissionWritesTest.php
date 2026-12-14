<?php

use Symfony\Component\Finder\Finder;
use Tests\Unit\Architecture\ModuleBoundaries;

/*
|--------------------------------------------------------------------------
| Role and permission writes stay in Platform (ADR-0009 section 6, DES-0003)
|--------------------------------------------------------------------------
|
| Every authorization change goes through an audited Platform Action, so
| spatie's classes are used only by Platform and by the User model (for the
| HasRoles trait), and spatie's write methods are called only in Platform.
|
*/

/**
 * Spatie's role and permission write methods.
 *
 * @var list<string>
 */
const SPATIE_WRITE_METHODS = ['assignRole', 'removeRole', 'syncRoles', 'givePermissionTo', 'revokePermissionTo', 'syncPermissions'];

/**
 * Calls of spatie write methods in the given PHP source, as line numbers.
 *
 * @return list<int>
 */
function spatieWriteCallLines(string $source): array
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($source),
        fn (PhpToken $token): bool => ! $token->isIgnorable(),
    ));

    $lines = [];

    foreach ($tokens as $index => $token) {
        $isMethodName = $token->is(T_STRING) && in_array($token->text, SPATIE_WRITE_METHODS, true);
        $isCalled = ($tokens[$index + 1] ?? null)?->text === '(';
        $isAccessed = ($tokens[$index - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) ?? false;

        if ($isMethodName && $isCalled && $isAccessed) {
            $lines[] = $token->line;
        }
    }

    return $lines;
}

arch('spatie permission classes are used only in Platform and the User model')
    ->expect('Spatie\Permission')
    ->toOnlyBeUsedIn(['App\Modules\Platform', 'App\Models\User']);

arch('spatie role and permission write methods are called only in Platform', function () {
    $violations = [];
    $files = Finder::create()
        ->files()
        ->in(ModuleBoundaries::basePath('app'))
        ->exclude('Modules/Platform')
        ->name('*.php');

    foreach ($files as $file) {
        foreach (spatieWriteCallLines($file->getContents()) as $line) {
            $violations[] = 'app/'.str_replace('\\', '/', $file->getRelativePathname()).':'.$line;
        }
    }

    expect($violations)->toBe([]);
});

test('the write scan finds method and static calls and ignores other names', function () {
    $source = <<<'PHP'
        <?php
        $user->assignRole('agent');
        $role?->givePermissionTo('x');
        Role::syncPermissions([]);
        function assignRole(): void {}
        $this->assignRoles();
        $text = 'syncRoles()';
        PHP;

    expect(spatieWriteCallLines($source))->toBe([2, 3, 4]);
});
