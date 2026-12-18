<?php

namespace App\Http\Requests;

use App\Models\TreeMeasurement;
use App\Services\Winnow\Enums\OverrideDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OverrideTreeMeasurementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $measurement = $this->route('treeMeasurement');

        if (! $measurement instanceof TreeMeasurement) {
            return false;
        }

        return $this->user()?->can('override', $measurement) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vote' => [
                'required',
                'string',
                Rule::in([
                    OverrideDecision::Approve->value,
                    OverrideDecision::Reject->value,
                    OverrideDecision::Voided->value,
                ]),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
