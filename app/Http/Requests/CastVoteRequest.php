<?php

namespace App\Http\Requests;

use App\Services\Winnow\Enums\VoteDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CastVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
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
                    VoteDecision::Approve->value,
                    VoteDecision::Reject->value,
                ]),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
