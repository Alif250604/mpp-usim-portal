Hello {{ $name }},

{{ $heading }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
{{-- Plain text: the link must not be HTML-escaped (& would become &amp; and break the signature). --}}
{{ $buttonLabel }}: {!! $url !!}

{{ $note }}

--
Majlis Perwakilan Pelajar, Universiti Sains Islam Malaysia
This is an automatic message; please do not reply.
