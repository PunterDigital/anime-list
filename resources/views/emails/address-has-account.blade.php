<x-mail::message>
# You already have an account

Someone just tried to use this email address on AniTrack, but it already has an account. If that was you, sign in with it. You can choose a new password there if you forgot it.

<x-mail::button :url="$loginUrl">
Sign in
</x-mail::button>

If you can't get in, [write to us]({{ $contactUrl }}).

If it wasn't you, you don't have to do anything. Nothing about your account changed.

Thanks,<br>
AniTrack
</x-mail::message>
