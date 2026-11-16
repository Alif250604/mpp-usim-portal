<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** VOL-01 Create volunteer program: server-side validation. */
class VolunteerProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role middleware + policy in the controller
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'venue' => trim((string) $this->input('venue')),
            'description' => trim((string) $this->input('description')),
        ]);
    }

    public function rules(): array
    {
        $today = now()->setTimezone(config('app.display_timezone'))->toDateString();

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'venue' => ['required', 'string', 'max:255'],
            'event_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            // Inclusive campus date; must not be after the event (also ck_programs_deadline).
            'deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:event_date'],
            'slots' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Describe the program and the volunteers\' duties.',
            'event_date.after_or_equal' => 'The event date cannot be in the past.',
            'deadline.after_or_equal' => 'The registration deadline cannot be in the past.',
            'deadline.before_or_equal' => 'The registration deadline must be on or before the event date.',
            'slots.min' => 'At least 1 volunteer slot is needed.',
        ];
    }

    public function attributes(): array
    {
        return ['event_date' => 'event date', 'deadline' => 'registration deadline', 'slots' => 'number of slots'];
    }
}
