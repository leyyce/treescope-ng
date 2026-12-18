<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTreeMeasurementRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [
            'user_id' => auth()->id(),
            'tree_id' => $this->route('tree')->id,
        ];

        if ($this->has('step_length_measured') && is_string($this->input('step_length_measured'))) {
            $parsed = filter_var($this->input('step_length_measured'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $merged['step_length_measured'] = $parsed;
            }
        }

        $this->merge($merged);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxPhotoSizeKb = (int) config('treescope.uploads.max_photo_size_mb', 20) * 1024;
        $maxPhotos = (int) config('treescope.uploads.max_photos_per_measurement', 10);

        return [
            'tree_id' => ['required', 'exists:trees,id'],
            'user_id' => ['required', 'exists:users,id'],
            'trunk_diameter' => ['required', 'integer', 'min:1'],
            'height' => ['required', 'numeric', 'min:0.01', 'max:999.99'],
            'inclination' => ['required', 'integer', 'min:0', 'max:90'],
            'step_length_measured' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['required', 'array', "between:2,{$maxPhotos}"],
            'photos.*.file' => ['required', 'file', 'image', "max:{$maxPhotoSizeKb}"],
            'photos.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $this->validateNoDuplicatePhotos($validator);
        });
    }

    /**
     * Validate that there are no duplicate photos.
     *
     * @param  Validator  $validator
     */
    protected function validateNoDuplicatePhotos($validator): void
    {
        if (! $this->has('photos') || ! is_array($this->photos)) {
            return;
        }

        $fileHashes = [];
        $hasDuplicates = false;

        foreach ($this->photos as $photoData) {
            if (! isset($photoData['file']) || ! $photoData['file']->isValid()) {
                continue;
            }

            $file = $photoData['file'];
            $fileHash = md5_file($file->getRealPath());

            if (in_array($fileHash, $fileHashes)) {
                $hasDuplicates = true;
                break;
            }

            $fileHashes[] = $fileHash;
        }

        if ($hasDuplicates) {
            $validator->errors()->add('photos', 'Duplicate photos are not allowed. Please ensure all uploaded photos are unique.');
        }
    }
}
