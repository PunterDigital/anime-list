<x-mail::message>
# Your account will be deleted on {{ $erasedOn }}

{{-- Inside an HTML block, so a name can't put a link or other markup in here. --}}
<div>We have closed your AniTrack account ({{ $username }}). Your profile, list and playlists are no longer on the site, and the account can't be opened again.</div>

On {{ $erasedOn }} we erase the account and everything in it: your list, scores, notes, playlists, passkeys and API tokens. Nobody can undo that.

**Until then you can download your data.** Sign in with your usual password or passkey, and you'll get the download page.

<x-mail::button :url="$loginUrl">
Sign in to download your data
</x-mail::button>

Thanks,<br>
AniTrack
</x-mail::message>
