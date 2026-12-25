<?php

namespace App\Modules\Leads\Http\Requests;

use App\Modules\Leads\Actions\ServiceAreaRules;
use App\Modules\Leads\Http\Requests\Concerns\ReadsTextLists;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The service area form: a name, and postcodes and localities as pasted
 * text. `ServiceAreaRules` checks each entry; the route authorises
 * `leads.service_area.update`.
 */
class ServiceAreaRequest extends FormRequest
{
    use ReadsTextLists;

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
            'name' => ['required', 'string', 'max:'.ServiceAreaRules::NAME_MAX],
            'postcodes' => ['nullable', 'string', 'max:250000'],
            'localities' => ['nullable', 'string', 'max:1100000'],
        ];
    }

    /**
     * @return list<string>
     */
    public function postcodes(): array
    {
        return $this->textList('postcodes');
    }

    /**
     * @return list<string>
     */
    public function localities(): array
    {
        return $this->textList('localities');
    }
}
