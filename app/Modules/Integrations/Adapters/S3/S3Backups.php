<?php

namespace App\Modules\Integrations\Adapters\S3;

use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Platform\Contracts\BackupStorage;
use App\Modules\Platform\Data\BackupNotPossible;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\Middleware;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * Keeps copies of the backups in Amazon S3, or in storage that speaks the same
 * language, such as Cloudflare R2 and Backblaze B2 (TASK-0201).
 *
 * The one adapter that does not go through `CallProvider`: Amazon's own
 * library signs the calls and sends large files in parts.
 */
class S3Backups implements BackupStorage
{
    public const string KEY = 'amazon_s3';

    public const string LABEL = 'Amazon S3';

    private const int CONNECT_TIMEOUT = 5;

    /**
     * Seconds without any data after which a transfer is given up. There is no
     * limit on the whole, because a backup can be large.
     */
    private const int STALLED_AFTER = 60;

    public function __construct(private readonly ActiveConnection $connections) {}

    public function isConnected(): bool
    {
        return $this->connection() !== null;
    }

    public function disk(): Filesystem
    {
        $connection = $this->connection() ?? throw new BackupNotPossible('No storage for backups is connected.');

        if ($connection->hasUnreadableCredentials()) {
            throw new BackupNotPossible('The keys of Amazon S3 can no longer be read. Enter them again under Admin, Connections.');
        }

        try {
            return $this->diskOf($connection);
        } catch (InvalidArgumentException $exception) {
            throw new BackupNotPossible($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * Never the text of the answer, which can repeat parts of the request.
     */
    public function describe(Throwable $exception): string
    {
        while (! $exception instanceof AwsException && $exception->getPrevious() !== null) {
            $exception = $exception->getPrevious();
        }

        if (! $exception instanceof AwsException) {
            return __('The storage could not be used.');
        }

        return match ($exception->getAwsErrorCode()) {
            'InvalidAccessKeyId', 'SignatureDoesNotMatch' => __('The access key was not accepted.'),
            'AccessDenied' => __('The access key is not allowed to list, read, write and delete files in this bucket.'),
            'NoSuchBucket' => __('There is no bucket with this name.'),
            'PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException' => __('The bucket is in another region.'),
            'RequestTimeTooSkewed' => __('The clock of the server is wrong.'),
            default => $exception->getStatusCode() === null
                ? __('The storage did not answer.')
                : __('The storage refused with status :status.', ['status' => $exception->getStatusCode()]),
        };
    }

    /**
     * @throws InvalidArgumentException when a value of the connection cannot be right
     */
    public function diskOf(IntegrationConnection $connection): AwsS3V3Adapter
    {
        $endpoint = $connection->setting('endpoint');
        $this->assertValid($connection);

        $disk = Storage::build([
            'driver' => 's3',
            'key' => (string) $connection->secrets()->get('access_key_id'),
            'secret' => (string) $connection->secrets()->get('secret_access_key'),
            'region' => $connection->setting('region'),
            'bucket' => $connection->setting('bucket'),
            'root' => trim((string) $connection->setting('folder'), '/'),
            'throw' => true,
            // A backup is never held in memory whole.
            'stream_reads' => true,
            'retries' => 2,
            'http' => [
                'connect_timeout' => self::CONNECT_TIMEOUT,
                'read_timeout' => self::STALLED_AFTER,
                'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => self::STALLED_AFTER],
            ],
            // Not every other storage knows Amazon's newer checksums.
            ...($endpoint === null ? [] : [
                'endpoint' => $endpoint,
                'use_path_style_endpoint' => true,
                'request_checksum_calculation' => 'when_required',
                'response_checksum_validation' => 'when_required',
            ]),
        ]);

        if (! $disk instanceof AwsS3V3Adapter) {
            throw new LogicException('The s3 driver gives another disk than expected.');
        }

        $disk->getClient()->getHandlerList()->appendInit(Middleware::mapCommand(function (CommandInterface $command): CommandInterface {
            // Buckets are private as a whole. Many refuse rules for single files.
            unset($command['ACL']);

            // A streamed download goes without cURL and refuses its options.
            $http = (array) $command['@http'];

            if (($http['stream'] ?? false) === true) {
                unset($http['curl']);
                $command['@http'] = $http;
            }

            return $command;
        }), 'crm.adjust');

        return $disk;
    }

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('bucket', 'Bucket', help: 'The name of the bucket. Use it for nothing else.'),
            new ProviderField('region', 'Region', help: 'The code of the region of the bucket, such as ap-southeast-2 for Sydney. The backups hold customer data, so choose the country the data has to stay in.'),
            new ProviderField('access_key_id', 'Access key ID', secret: true, help: 'Of a user that can reach this bucket and nothing else.'),
            new ProviderField('secret_access_key', 'Secret access key', secret: true, help: 'Amazon shows it once, when the access key is made.'),
            new ProviderField('folder', 'Folder', required: false, help: 'Needed only when several CRMs share the bucket: each one needs a folder of its own, or they delete each other\'s backups.'),
            new ProviderField('endpoint', 'Endpoint', required: false, help: 'Leave empty for Amazon. For Cloudflare R2 or Backblaze B2, the address of their S3 API, starting with https://.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Set BACKUP_PASSWORD on the server and keep it somewhere else too. Only encrypted backups are copied, and without the password nobody can open them.',
            'Open an account at Amazon Web Services and add a payment method. Amazon charges for the space the copies take and for getting them back.',
            'Create a bucket in the region the data has to stay in, for example Sydney (ap-southeast-2). Leave "Block all public access" on.',
            'Turn on versioning of the bucket, and add a lifecycle rule that deletes noncurrent versions after 30 days and incomplete multipart uploads after 7 days. Copies then survive for a month even if somebody deletes them from the CRM server.',
            'Create a user for the CRM under IAM, without access to the console. Allow it s3:ListBucket on the bucket, and s3:GetObject, s3:PutObject and s3:DeleteObject on what is in it. Nothing else.',
            'Create an access key for that user and enter it here.',
            'After connecting, choose "Back up now" under Admin, Backups. Every backup then shows whether it was copied.',
        ];
    }

    /**
     * Also while its last check failed. A new server that is about to get a
     * backup back has no tables yet.
     */
    private function connection(): ?IntegrationConnection
    {
        if (! Schema::hasTable((new IntegrationConnection)->getTable()) || ! $this->connections->isSwitchedOn(self::KEY)) {
            return null;
        }

        return IntegrationConnection::query()
            ->where('provider', self::KEY)
            ->whereNull('user_id')
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->latest('id')
            ->first();
    }

    /**
     * Bucket and region become part of the address the keys are used with.
     *
     * @throws InvalidArgumentException
     */
    private function assertValid(IntegrationConnection $connection): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D', (string) $connection->setting('bucket')) !== 1) {
            throw new InvalidArgumentException(__('This is not the name of a bucket. It has 3 to 63 lowercase letters, digits, dots and hyphens.'));
        }

        if (preg_match('/^[a-z0-9-]{2,40}$/D', (string) $connection->setting('region')) !== 1) {
            throw new InvalidArgumentException(__('This is not the code of a region. Sydney is ap-southeast-2.'));
        }

        $folder = $connection->setting('folder');

        if ($folder !== null && preg_match('#^/?[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*/?$#D', $folder) !== 1) {
            throw new InvalidArgumentException(__('The folder can have letters, digits, hyphens and underscores.'));
        }

        $endpoint = $connection->setting('endpoint');

        if ($endpoint !== null && preg_match('#^https://[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}/?$#Di', $endpoint) !== 1) {
            throw new InvalidArgumentException(__('The endpoint has to be an address that starts with https:// and has no path.'));
        }
    }
}
