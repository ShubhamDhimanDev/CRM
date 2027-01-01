<?php

namespace Tests\Feature\Modules\Integrations\Fixtures;

use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;

/**
 * Answers Amazon's library from memory, so nothing goes over the network.
 */
class FakeS3
{
    /** @var array<string, string> */
    public array $objects = [];

    /** @var list<array{command: string, host: string, path: string, values: array<string, mixed>}> */
    public array $calls = [];

    /** @var array{string, int}|null The code and status every call is refused with */
    public ?array $refusal = null;

    public bool $isUnreachable = false;

    public static function start(): self
    {
        $fake = new self;

        Storage::extend('s3', fn ($app, array $config): AwsS3V3Adapter => (new FilesystemManager($app))->createS3Driver([...$config, 'handler' => $fake(...), 'retries' => 0]));

        return $fake;
    }

    public function __invoke(CommandInterface $command, RequestInterface $request): PromiseInterface
    {
        $this->calls[] = ['command' => $command->getName(), 'host' => $request->getUri()->getHost(), 'path' => $request->getUri()->getPath(), 'values' => $command->toArray()];

        if ($this->isUnreachable) {
            return Create::rejectionFor(new S3Exception('Could not resolve host for key AKIAEXAMPLE', $command, ['connection_error' => true]));
        }

        if ($this->refusal !== null) {
            return $this->refuse($command, ...$this->refusal);
        }

        $key = (string) $command['Key'];

        if (in_array($command->getName(), ['HeadObject', 'GetObject'], true) && ! isset($this->objects[$key])) {
            return $this->refuse($command, 'NoSuchKey', 404);
        }

        return Create::promiseFor(new Result(match ($command->getName()) {
            'ListObjectsV2' => ['Contents' => $this->listing((string) $command['Prefix'])],
            'HeadObject' => ['ContentLength' => strlen($this->objects[$key]), 'LastModified' => now()],
            'GetObject' => ['Body' => Utils::streamFor($this->objects[$key]), 'ContentLength' => strlen($this->objects[$key])],
            'PutObject' => $this->put($key, (string) Utils::streamFor($command['Body'])),
            'DeleteObject' => $this->delete($key),
        }));
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return array_values(array_unique(array_column($this->calls, 'command')));
    }

    /**
     * @return list<array{Key: string, Size: int}>
     */
    private function listing(string $prefix): array
    {
        $listed = [];

        foreach ($this->objects as $key => $content) {
            if (str_starts_with($key, $prefix)) {
                $listed[] = ['Key' => $key, 'Size' => strlen($content)];
            }
        }

        return $listed;
    }

    /**
     * @return array<string, mixed>
     */
    private function put(string $key, string $content): array
    {
        $this->objects[$key] = $content;

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function delete(string $key): array
    {
        unset($this->objects[$key]);

        return [];
    }

    private function refuse(CommandInterface $command, string $code, int $status): PromiseInterface
    {
        return Create::rejectionFor(new S3Exception("Refused AKIAEXAMPLE: {$code}", $command, ['code' => $code, 'response' => new Response($status)]));
    }
}
