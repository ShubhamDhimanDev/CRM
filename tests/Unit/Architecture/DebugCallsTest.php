<?php

use Symfony\Component\Finder\Finder;
use Tests\Unit\Architecture\ModuleBoundaries;

/*
|--------------------------------------------------------------------------
| No debug calls (DES-0001 architecture-test rule 5)
|--------------------------------------------------------------------------
|
| A token scan rather than Pest's toUse(): it also catches ray(), which Pest
| cannot see while spatie/ray is not installed, and the method forms
| ->dd() / ->dump() that collections, query builders and requests offer.
|
*/

/**
 * Debug calls in the given PHP source, as line numbers.
 *
 * @return list<int>
 */
function debugCallLines(string $source): array
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($source),
        fn (PhpToken $token): bool => ! $token->isIgnorable(),
    ));

    $lines = [];

    foreach ($tokens as $index => $token) {
        if (! $token->is([T_STRING, T_NAME_FULLY_QUALIFIED])) {
            continue;
        }

        if (! in_array(mb_strtolower(ltrim($token->text, '\\')), ModuleBoundaries::DEBUG_FUNCTIONS, true)) {
            continue;
        }

        $isCall = ($tokens[$index + 1] ?? null)?->text === '(';
        $isDeclaration = ($tokens[$index - 1] ?? null)?->is([T_FUNCTION, T_CONST, T_NEW]) ?? false;

        if ($isCall && ! $isDeclaration) {
            $lines[] = $token->line;
        }
    }

    return $lines;
}

arch('rule 5: dd, dump and ray are not called in app/', function () {
    $violations = [];

    foreach (Finder::create()->files()->in(ModuleBoundaries::basePath('app'))->name('*.php') as $file) {
        foreach (debugCallLines($file->getContents()) as $line) {
            $violations[] = 'app/'.str_replace('\\', '/', $file->getRelativePathname()).':'.$line;
        }
    }

    expect($violations)->toBe([]);
});

test('the debug call scan finds every form of debug call', function (string $source) {
    expect(debugCallLines($source))->toBe([2]);
})->with([
    'dd()' => "<?php\ndd(\$value);",
    'fully qualified \\dump()' => "<?php\n\\dump(\$value);",
    'ray()' => "<?php\nray(\$value);",
    'upper-case DD()' => "<?php\nDD(\$value);",
    'method ->dd()' => "<?php\n\$query->dd();",
    'nullsafe ?->dump()' => "<?php\n\$collection?->dump();",
]);

test('the debug call scan ignores declarations, imports and similar names', function () {
    $source = <<<'PHP'
        <?php
        use function dump;
        class Dumper { public function dump(): void {} }
        $this->dumpSql();
        $value = 'dd()';
        PHP;

    expect(debugCallLines($source))->toBe([]);
});
