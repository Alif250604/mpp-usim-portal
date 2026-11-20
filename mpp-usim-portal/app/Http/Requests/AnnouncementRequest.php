<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** ANN-02 / ANN-05 editor validation. Content is plain text (rendered escaped). */
class AnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role middleware + policy in the controller
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'content' => trim((string) $this->input('content')),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:20000'],
            // <input type="datetime-local">, entered in campus time.
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            // Optional day of the event, shown on the calendar (20 Nov 2026).
            'event_date' => ['nullable', 'date_format:Y-m-d'],
            'action' => ['required', Rule::in(['draft', 'publish', 'save'])],
            // Optional poster image; type and size are checked from the file contents by AttachmentService::stage().
            'poster' => ['nullable', 'file'],
            'remove_poster' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Enter a title for the announcement.',
            'content.required' => 'Enter the announcement content.',
            'expires_at.date_format' => 'Enter a valid expiry date and time.',
            'event_date.date_format' => 'Enter a valid event date.',
        ];
    }

    /** @return array{title:string,content:string,expires_at:?Carbon} */
    public function announcementData(): array
    {
        $expires = $this->validated('expires_at');

        return [
            'title' => $this->validated('title'),
            'content' => $this->validated('content'),
            // Interpret in Asia/Kuala_Lumpur, store as UTC.
            'expires_at' => $expires ? Carbon::createFromFormat('Y-m-d\TH:i', $expires, config('app.display_timezone'))->utc() : null,
            'event_date' => $this->validated('event_date'),
        ];
    }

    public function wantsPublish(): bool
    {
        return $this->validated('action') === 'publish';
    }
}
