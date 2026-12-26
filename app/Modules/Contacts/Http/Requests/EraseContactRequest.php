<?php

namespace App\Modules\Contacts\Http\Requests;

use App\Modules\Contacts\Models\Contact;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The name typed to confirm that the personal data of this contact goes for
 * good (DES-0013 E3). Capitals and spaces around it do not matter.
 */
class EraseContactRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $contact = $this->route('contact');

                if (! $contact instanceof Contact || $this->normalized($value) !== $this->normalized($contact->display_name)) {
                    $fail(__('This is not the name of the contact.'));
                }
            }],
        ];
    }

    private function normalized(mixed $name): string
    {
        return is_string($name) ? mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name))) : '';
    }
}
