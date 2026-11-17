<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** VOL-01 Create volunteer program: server-side validation. */
class VolunteerProgramRequest extends FormRequest
{
    /**
     * WhatsApp group invite links only (decided by the researcher, 17 Nov 2026): https on
     * chat.whatsapp.com, an invite code, and an optional plain query string such as ?mode=ac_t.
     */
    public const GROUP_LINK_PATTERN = '#^https://chat\.whatsapp\.com/(invite/)?[A-Za-z0-9_-]{8,64}/?(\?[A-Za-z0-9_=&-]{0,64})?$#';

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
        ] + self::trimmedDetails($this));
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
        ] + self::detailRules();
    }

    /** Poster, message and group link: used when creating a program and when changing them later. */
    public static function detailRules(): array
    {
        return [
            // Type and size are checked from the file contents by AttachmentService::stage().
            'poster' => ['nullable', 'file'],
            'registered_message' => ['nullable', 'string', 'max:2000'],
            'group_link' => ['nullable', 'string', 'max:255', 'regex:'.self::GROUP_LINK_PATTERN],
        ];
    }

    public static function detailMessages(): array
    {
        return [
            'group_link.regex' => 'Enter a WhatsApp group invite link, for example https://chat.whatsapp.com/AbCdEf123456.',
            'registered_message.max' => 'The message for registered volunteers can be at most 2,000 characters.',
        ];
    }

    /** @return array{registered_message:?string,group_link:?string} empty input becomes null */
    public static function trimmedDetails(\Illuminate\Http\Request $request): array
    {
        $message = trim((string) $request->input('registered_message'));
        $link = trim((string) $request->input('group_link'));

        return ['registered_message' => $message === '' ? null : $message, 'group_link' => $link === '' ? null : $link];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Describe the program and the volunteers\' duties.',
            'event_date.after_or_equal' => 'The event date cannot be in the past.',
            'deadline.after_or_equal' => 'The registration deadline cannot be in the past.',
            'deadline.before_or_equal' => 'The registration deadline must be on or before the event date.',
            'slots.min' => 'At least 1 volunteer slot is needed.',
        ] + self::detailMessages();
    }

    public function attributes(): array
    {
        return ['event_date' => 'event date', 'deadline' => 'registration deadline', 'slots' => 'number of slots'];
    }

    /** Program fields only (the poster file is handled separately). */
    public function programData(): array
    {
        return collect($this->validated())->except('poster')->all();
    }
}
