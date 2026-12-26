<?php

namespace App\Modules\Communications\Http\Requests;

use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Data\WrittenEmail;
use App\Modules\Communications\Models\EmailThread;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * An email a user wrote (DES-0012 "Writing"). The controller authorises it.
 */
class WriteEmailRequest extends FormRequest
{
    public const int MAX_FILES = 10;

    /**
     * Of all files together.
     */
    public const int MAX_MEGABYTES = 20;

    public const int MAX_TEXT = 100_000;

    private const int MAX_ADDRESSES = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'],
            'to' => ['required', 'string', 'max:3000', $this->addressRule(...)],
            'cc' => ['nullable', 'string', 'max:3000', $this->addressRule(...)],
            'subject' => [$this->route('thread') === null ? 'required' : 'nullable', 'string', 'max:'.EmailThread::SUBJECT_MAX],
            'text' => ['required', 'string', 'max:'.self::MAX_TEXT],
            'files' => ['sometimes', 'array', 'max:'.self::MAX_FILES, $this->sizeRule(...)],
            'files.*' => ['file', 'max:'.self::MAX_MEGABYTES * 1024],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['to' => __('recipient'), 'cc' => __('copy'), 'files.*' => __('file')];
    }

    public function email(): WrittenEmail
    {
        /** @var list<UploadedFile> $files */
        $files = array_values(array_filter((array) $this->file('files', []), fn (mixed $file): bool => $file instanceof UploadedFile));
        $subject = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $this->string('subject')->toString()));

        return new WrittenEmail(
            key: strtolower($this->string('key')->toString()),
            to: $this->addresses($this->string('to')->toString()),
            cc: $this->addresses($this->string('cc')->toString()),
            subject: $subject === '' ? null : $subject,
            text: str_replace("\r\n", "\n", $this->string('text')->toString()),
            files: $files,
        );
    }

    /**
     * @param  Closure(string): mixed  $fail
     */
    private function addressRule(string $attribute, mixed $value, Closure $fail): void
    {
        $entries = $this->entries(is_string($value) ? $value : '');

        if (count($entries) > self::MAX_ADDRESSES) {
            $fail(__('Enter at most :count addresses.', ['count' => self::MAX_ADDRESSES]));

            return;
        }

        foreach ($entries as $entry) {
            if ($this->address($entry) === null) {
                $fail(__('":address" is not an email address.', ['address' => mb_substr($entry, 0, 100)]));

                return;
            }
        }
    }

    /**
     * @param  Closure(string): mixed  $fail
     */
    private function sizeRule(string $attribute, mixed $value, Closure $fail): void
    {
        $bytes = array_sum(array_map(fn (mixed $file): int => $file instanceof UploadedFile ? (int) $file->getSize() : 0, (array) $value));

        if ($bytes > self::MAX_MEGABYTES * 1024 * 1024) {
            $fail(__('The files are larger than :size MB together.', ['size' => self::MAX_MEGABYTES]));
        }
    }

    /**
     * @return list<EmailAddress>
     */
    private function addresses(string $list): array
    {
        $addresses = [];

        foreach ($this->entries($list) as $entry) {
            $address = $this->address($entry);

            if ($address !== null) {
                $addresses[$address->normalized()] ??= $address;
            }
        }

        return array_values($addresses);
    }

    /**
     * @return list<string>
     */
    private function entries(string $list): array
    {
        return preg_split('/\s*[,;\r\n]\s*/', trim($list), flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * An address, alone or as `Name <address>`.
     */
    private function address(string $entry): ?EmailAddress
    {
        $name = null;

        if (preg_match('/^([^<>]*)<([^<>]+)>$/', $entry, $match) === 1) {
            $name = trim($match[1], " \t\"");
            $entry = trim($match[2]);
        }

        return filter_var($entry, FILTER_VALIDATE_EMAIL) === false
            ? null
            : new EmailAddress($entry, $name === null || $name === '' ? null : mb_substr($name, 0, 150));
    }
}
