<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** LTR-02 Request MPP letterhead: server-side validation. */
class LetterheadRequestForm extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role middleware + policy in the controller
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['purpose' => trim((string) $this->input('purpose'))]);
    }

    public function rules(): array
    {
        $upload = config('portal.uploads.letterhead_request');
        $todayCampus = now()->setTimezone(config('app.display_timezone'))->toDateString();

        return [
            'template_type' => ['required', Rule::in(array_keys(config('portal.letterhead_templates')))],
            'date_needed' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$todayCampus],
            'purpose' => ['required', 'string', 'min:10', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.$upload['max_files']],
            'attachments.*' => ['file', 'max:'.$upload['max_kb'], 'mimetypes:'.implode(',', array_keys($upload['mimes']))],
        ];
    }

    public function messages(): array
    {
        $upload = config('portal.uploads.letterhead_request');

        return [
            'template_type.required' => 'Choose the type of letter you need.',
            'template_type.in' => 'Choose a letter type from the list.',
            'date_needed.after_or_equal' => 'The date needed cannot be in the past.',
            'purpose.required' => 'Describe the purpose of the letter and who it is addressed to.',
            'purpose.min' => 'Give a little more detail: the purpose and the recipient (at least 10 characters).',
            'attachments.max' => 'You can attach at most '.$upload['max_files'].' supporting files.',
            'attachments.*.mimetypes' => 'Supporting files must be PDF, DOCX, JPG or PNG.',
            'attachments.*.max' => 'Each supporting file can be at most '.round($upload['max_kb'] / 1024).' MB.',
        ];
    }

    public function requestData(): array
    {
        return $this->safe()->only(['template_type', 'date_needed', 'purpose']);
    }
}
