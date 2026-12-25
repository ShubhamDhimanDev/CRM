<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Contracts\PublicLinkHandler;
use App\Modules\Platform\Models\PublicLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;

/**
 * A public link that works, with the document it opens. The middleware
 * `public_link` puts it on the request.
 */
final readonly class OpenedPublicLink
{
    private const string ATTRIBUTE = 'platform.public_link';

    public function __construct(
        public PublicLink $link,
        public Model $subject,
        public PublicLinkHandler $handler,
    ) {}

    /**
     * @throws LogicException when the route lacks the middleware `public_link`
     */
    public static function of(Request $request): self
    {
        $opened = $request->attributes->get(self::ATTRIBUTE);

        return $opened instanceof self ? $opened : throw new LogicException('The route needs the middleware `public_link`.');
    }

    public function putOn(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, $this);
    }
}
