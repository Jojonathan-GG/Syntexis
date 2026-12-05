@component('mail::message')
# New enquiry

**{{ $lead->name }}**@if ($lead->company) — {{ $lead->company }}@endif

{{ $lead->message }}

@if ($needLabel)
They said they are looking for: **{{ $needLabel }}**
@endif

@component('mail::button', ['url' => 'mailto:'.$lead->email])
Reply to {{ $lead->email }}
@endcomponent

Received {{ $lead->created_at->toDayDateTimeString() }}.
@endcomponent
