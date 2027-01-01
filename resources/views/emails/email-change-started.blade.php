<x-mail::message>
# Your email address is about to change

{{-- Inside an HTML block, so an address can't put a link or a heading in here. --}}
<div>Someone who knows the password of your AniTrack account ({{ $username }}) wants to change its email address to {{ $newAddress }}. It changes once the link we sent there is opened.</div>

If that was you, you don't have to do anything here.

**If it wasn't you**, change your password in Settings now. That also stops the new address.

<x-mail::button :url="$settingsUrl">
Open Settings
</x-mail::button>

Thanks,<br>
AniTrack
</x-mail::message>
