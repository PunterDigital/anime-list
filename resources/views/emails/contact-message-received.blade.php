<x-mail::message>
# New contact form message

{{-- People's own words stay inside these HTML blocks: links and headings typed there are plain text. --}}
<div><strong>From:</strong> {{ $asTyped($contactMessage->name) }} &lt;{{ $asTyped($contactMessage->email) }}&gt;</div>

@if ($contactMessage->user)
<div><strong>Account:</strong> {{ $asTyped($contactMessage->user->username) }} (user #{{ $contactMessage->user->id }})</div>
@else
<div><strong>Account:</strong> not signed in</div>
@endif

<div><strong>Subject:</strong> {{ $asTyped($contactMessage->subject) }}</div>

---

<div>{{ $asTyped($contactMessage->message) }}</div>

---

Sent {{ $contactMessage->created_at?->toDayDateTimeString() }} UTC from {{ $contactMessage->ip_address ?? 'unknown IP' }}.
Reply to this email to answer the sender directly.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
