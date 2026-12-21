<?php

namespace Tests\Feature\Modules\Integrations\Fixtures;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use Closure;
use RuntimeException;
use Throwable;

/**
 * The fake provider's adapter and health checker, registered by
 * `FakeProvider::register()`. It records the connections it checked and
 * returns the result (or throws the exception) a test gives it; bound as a
 * container instance, so the registry and `app()->tagged()` resolve this
 * same object.
 */
final class FakeAdapter implements ConnectionChecker, FakeCapability
{
    /**
     * Ids of the connections checked, in order.
     *
     * @var list<int>
     */
    public array $checked = [];

    private ConnectionCheckResult|Throwable|null $nextResult = null;

    private ?Closure $duringCheck = null;

    public function __construct(private readonly ActiveConnection $activeConnection) {}

    public function key(): string
    {
        return FakeProvider::KEY;
    }

    public function label(): string
    {
        return 'Fake provider';
    }

    public function isAvailable(): bool
    {
        return $this->activeConnection->exists(FakeProvider::KEY);
    }

    public function ping(): string
    {
        $connection = $this->activeConnection->for(FakeProvider::KEY)
            ?? throw new RuntimeException('The fake provider is not connected.');

        return 'pong:'.strlen((string) $connection->secrets()->get('api_key'));
    }

    /**
     * Makes the next checks return this result or throw this exception.
     */
    public function willReturn(ConnectionCheckResult|Throwable $result): self
    {
        $this->nextResult = $result;

        return $this;
    }

    /**
     * Runs the callback once, while the next check is waiting for its answer.
     *
     * @param  Closure(): void  $callback
     */
    public function whileChecking(Closure $callback): self
    {
        $this->duringCheck = $callback;

        return $this;
    }

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        $this->checked[] = $connection->id;

        $duringCheck = $this->duringCheck;
        $this->duringCheck = null;

        if ($duringCheck !== null) {
            $duringCheck();
        }

        if ($this->nextResult instanceof Throwable) {
            throw $this->nextResult;
        }

        return $this->nextResult ?? ConnectionCheckResult::passed();
    }
}
