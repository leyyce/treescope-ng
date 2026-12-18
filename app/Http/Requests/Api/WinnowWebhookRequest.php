<?php

namespace App\Http\Requests\Api;

use App\Enums\ValidationStatus;
use App\Services\Winnow\DTOs\WebhookPayload;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Throwable;

class WinnowWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $expectedSlug = (string) config('winnow.project_slug', 'tree-app');

        return [
            'event_id' => ['required', 'uuid'],
            'event_type' => ['required', 'string', 'min:1', 'max:100'],
            'occurred_at' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value)) {
                        $fail("The {$attribute} field must be a timezone-aware ISO-8601 datetime.");

                        return;
                    }

                    try {
                        CarbonImmutable::parse($value);
                    } catch (Throwable) {
                        $fail("The {$attribute} field must be a valid ISO-8601 datetime.");
                    }
                },
            ],
            'project_slug' => ['required', 'string', Rule::in([$expectedSlug])],
            'submission_id' => ['required', 'uuid'],
            'entity_type' => ['required', 'string', 'min:1', 'max:100'],
            'entity_id' => ['required', 'uuid'],
            'measurement_id' => ['required', 'uuid'],
            'user_id' => ['required', 'uuid'],
            'new_status' => [
                'required',
                'string',
                Rule::in([
                    ValidationStatus::PendingReview->value,
                    ValidationStatus::Approved->value,
                    ValidationStatus::Rejected->value,
                    ValidationStatus::Voided->value,
                ]),
            ],
            'supersedes' => ['nullable', 'uuid'],
            'supersede_reason' => ['nullable', 'string', 'max:100'],
            'trust_delta' => ['required', 'integer'],
            'confidence_score' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function toPayload(): WebhookPayload
    {
        return WebhookPayload::fromArray($this->validated());
    }
}
