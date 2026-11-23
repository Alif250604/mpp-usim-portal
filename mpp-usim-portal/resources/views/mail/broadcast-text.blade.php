Hello {{ $name }},

{{ $kind }}: {{ $title }}

@if ($summary !== '')
{{ $summary }}

@endif
@foreach ($facts as $label => $value)
{{ $label }}: {{ $value }}
@endforeach

{{ $button }}: {{ $url }}
(You will be asked to sign in first.)

--
You receive these e-mails because MPP e-mails are turned on for your account.
Stop these e-mails: {{ $unsubscribeUrl }}
Or change it in Settings: {{ $settingsUrl }}
E-mails about your own proposals, letterheads and E-Aduan reports still come.

Majlis Perwakilan Pelajar, Universiti Sains Islam Malaysia
This is an automatic message; please do not reply.
