<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** ADU-02 Submit new E-Aduan: server-side validation. */
class EAduanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role middleware + policy in the controller
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'location' => trim((string) $this->input('location')) ?: null,
            'description' => trim((string) $this->input('description')),
        ]);
    }

    public function rules(): array
    {
        $upload = config('portal.uploads.e_aduan');

        return [
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(config('portal.e_aduan_categories'))],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:10000'],
            'attachments' => ['nullable', 'array', 'max:'.$upload['max_files']],
            'attachments.*' => ['file', 'max:'.$upload['max_kb'], 'mimetypes:'.implode(',', array_keys($upload['mimes']))],
        ];
    }

    public function messages(): array
    {
        $upload = config('portal.uploads.e_aduan');

        return [
            'title.required' => 'Give your report a short title.',
            'category.required' => 'Choose the category that fits your report best.',
            'category.in' => 'Choose a category from the list.',
            'description.required' => 'Describe the issue so the MPP can act on it.',
            'description.min' => 'Please describe the issue in a little more detail (at least 10 characters).',
            'attachments.max' => 'You can attach at most '.$upload['max_files'].' files.',
            'attachments.*.mimetypes' => 'Evidence files must be JPG, PNG or PDF.',
            'attachments.*.max' => 'Each file can be at most '.round($upload['max_kb'] / 1024).' MB.',
        ];
    }

    public function reportData(): array
    {
        return $this->safe()->only(['title', 'category', 'location', 'description']);
    }
}
