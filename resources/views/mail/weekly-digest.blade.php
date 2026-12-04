@component('mail::message')
# Your week in {{ $organizationName }}

- **{{ $summary['runs'] }}** pipeline runs
- **{{ number_format($summary['records']) }}** records added
- **{{ $summary['alerts'] }}** open alerts

You can turn these emails off in your profile settings.

@endcomponent
