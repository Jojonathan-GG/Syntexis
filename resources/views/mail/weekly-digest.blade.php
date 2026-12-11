@component('mail::message')
# Your week in {{ $organizationName }}

- **{{ $summary['runs'] }}** pipeline runs
- **{{ number_format($summary['records']) }}** records added
- **{{ $summary['alerts'] }}** open alerts

@if (! empty($directives))
## What to do next

@foreach ($directives as $directive)
{{ $loop->iteration }}. **{{ $directive['title'] }}** — {{ $directive['summary'] }}
@endforeach
@endif

You can turn these emails off in your profile settings.

@endcomponent
