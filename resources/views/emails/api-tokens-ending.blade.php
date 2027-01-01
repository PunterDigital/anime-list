<x-mail::message>
# {{ count($tokens) === 1 ? 'An API token of yours ends soon' : 'API tokens of yours end soon' }}

{{-- People name their tokens, so the names stay inside these HTML blocks: links typed there are plain text. --}}
@foreach ($tokens as $token)
<div><strong>{{ $token['name'] }}</strong>{{ $token['extension'] ? ' (the AniTrack Chrome extension)' : '' }} stops working on {{ $token['ends_on'] }}.</div>

@endforeach
@if ($forOthers)
Whatever uses a token can't reach your list after that day. To keep it working, make a new token in Settings and put it in place of the old one.

@endif
@if ($forExtension)
In the Chrome extension, sign out and sign in again. That gives it a new token.

@endif
<x-mail::button :url="$settingsUrl">
Open Settings
</x-mail::button>

If you don't use {{ count($tokens) === 1 ? 'it' : 'them' }} any more, you don't have to do anything.

Thanks,<br>
AniTrack
</x-mail::message>
