<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PROP-02 / PROP-05 server-side validation. The file is checked again from its
 * contents by AttachmentService; these rules give early, field-level messages.
 */
class ProposalFormRequest extends FormRequest
{
    /** Authorisation is done by the controller policy call (needs the route model). */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'venue' => trim((string) $this->input('venue')),
            'description' => trim((string) $this->input('description')),
            'budget' => str_replace([',', 'RM', ' '], '', (string) $this->input('budget')),
        ]);
    }

    public function rules(): array
    {
        $upload = config('portal.uploads.proposal');
        $earliest = self::earliestEventDate();
        $isResubmission = $this->routeIs('proposals.resubmit');

        return [
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(config('portal.proposal_categories'))],
            'budget' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'event_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$earliest],
            'venue' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'document' => [
                $isResubmission ? 'nullable' : 'required',
                'file',
                'max:'.$upload['max_kb'],
                'mimetypes:'.implode(',', array_keys($upload['mimes'])),
            ],
        ];
    }

    public function messages(): array
    {
        $max = round(config('portal.uploads.proposal.max_kb') / 1024);

        return [
            'document.required' => 'Attach your Kertas Kerja (PDF or DOCX).',
            'document.mimetypes' => 'Invalid file type. Upload a PDF or DOCX file.',
            'document.max' => "File too large. The maximum is {$max} MB.",
            'event_date.after_or_equal' => 'The event must be at least '.config('portal.proposal_min_notice_days').' days from today (on or after '
                .\Illuminate\Support\Carbon::parse(self::earliestEventDate())->format('j M Y').').',
            'budget.decimal' => 'Enter the budget in RM with at most 2 decimal places, e.g. 1500.50.',
            'category.in' => 'Choose a category from the list.',
        ];
    }

    public function attributes(): array
    {
        return ['event_date' => 'event date', 'document' => 'Kertas Kerja'];
    }

    /** Earliest allowed event date: today (campus time) + minimum notice, as Y-m-d. */
    public static function earliestEventDate(): string
    {
        return now()->setTimezone(config('app.display_timezone'))
            ->startOfDay()
            ->addDays((int) config('portal.proposal_min_notice_days'))
            ->toDateString();
    }

    /** Proposal fields only (the file is handled separately). */
    public function proposalData(): array
    {
        return $this->safe()->only(['title', 'category', 'budget', 'event_date', 'venue', 'description']);
    }
}
