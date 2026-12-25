<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Models\InstalledPack;
use Illuminate\Contracts\View\View;
use Illuminate\View\Factory;
use InvalidArgumentException;

/**
 * Finds the view of a document or of the shared layout (ADR-0006
 * "Overridable views", DES-0009 "PDF documents"). The first that exists is
 * used:
 *
 * 1. `ext::documents.<name>`, from a client extension that loads its views
 *    under the namespace `ext`;
 * 2. `views/documents/<name>` in the folder of the installed pack;
 * 3. `documents.<name>`, the core's own in `resources/views`.
 */
class DocumentViews
{
    public const string LAYOUT = 'layout';

    private const string EXTENSION_NAMESPACE = 'ext';

    private const string PACK_NAMESPACE = 'pack';

    public function __construct(
        private readonly Factory $views,
        private readonly PackRegistry $packs,
    ) {}

    /**
     * @param  string  $name  A document key such as `billing.invoice`, or `LAYOUT`
     *
     * @throws InvalidArgumentException when there is none
     */
    public function find(string $name): View
    {
        $candidates = [self::EXTENSION_NAMESPACE."::documents.{$name}", "documents.{$name}"];
        $pack = InstalledPack::query()->value('key');

        if (is_string($pack) && $this->packs->has($pack)) {
            $this->views->replaceNamespace(self::PACK_NAMESPACE, $this->packs->manifest($pack)->directory.DIRECTORY_SEPARATOR.'views');
            array_splice($candidates, 1, 0, self::PACK_NAMESPACE."::documents.{$name}");
        }

        return $this->views->first($candidates);
    }
}
