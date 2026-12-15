@component('mail::message')
Hi {{ $name }},

Your Syntexis verification code is:

# {{ $code }}

It expires in 10 minutes. If you did not try to register, you can ignore this email — no account will be created.
@endcomponent
