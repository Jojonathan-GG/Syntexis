@component('mail::message')
# A pipeline run failed

**{{ $pipelineName }}** did not complete.

> {{ $reason }}

You can turn these emails off in your profile settings.

@endcomponent
