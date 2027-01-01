<x-mail::message>
# Confirm your email address

Someone used this address for the AniTrack account **{{ $username }}**. If that was you, open the link and sign in to that account.

<x-mail::button :url="$url">
Confirm my email address
</x-mail::button>

The link works for {{ \App\Support\EmailProof::LINK_HOURS }} hours.

If it wasn't you, don't open the link. Without it, that account can't add passkeys, API tokens or connected apps, and its scores don't count.

Thanks,<br>
AniTrack
</x-mail::message>
