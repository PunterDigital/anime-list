<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Shiori, made by scripts/icons.mjs (card 6722). --}}
        <link rel="icon" sizes="16x16 32x32 48x48" href="/favicon.ico">
        <link rel="icon" type="image/png" sizes="192x192" href="/icons/shiori-192.png">
        <link rel="apple-touch-icon" href="/icons/shiori-180.png">
        <link rel="manifest" href="/manifest.json">
        <meta name="theme-color" content="#030712">
        {{-- Cover art is hot-linked from AniList's CDN (card 5710): open that
             connection while the HTML and JS load. --}}
        <link rel="preconnect" href="https://s4.anilist.co">
        {{-- The meta tag keeps the site verifiable in AdSense. The loader script only comes
             when AdBanner would show an ad: the `ads` flag is on for this viewer and a slot is
             set (card 5715). It reads the props this page already resolved, so switching the
             flag on in Admin brings it back without a deploy. --}}
        {{-- None on pages with passwords, tokens or other people's details (card 7164). app.ts reads
             the meta tag: a visit to or from such a page is a full page load. --}}
        @php($outsideScripts = \App\Support\OutsideScripts::allowedOn($page['component'] ?? ''))
        @if ($outsideScripts && \App\Support\OutsideScripts::inUse())
            <meta name="outside-scripts" content="1">
        @endif
        @if (config('adsense.client'))
            <meta name="google-adsense-account" content="{{ config('adsense.client') }}">
            @if (($page['props']['features']['ads'] ?? false) && config('adsense.slot') && $outsideScripts)
                <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ config('adsense.client') }}" crossorigin="anonymous" nonce="{{ app('csp-nonce') }}"></script>
            @endif
        @endif
        @php($gtagIds = $outsideScripts ? array_values(array_filter([config('analytics.ga_id'), config('analytics.ads_id')])) : [])
        @if ($gtagIds)
            {{-- Only the address: lib/googleTag.ts downloads the script once the page can be
                 used (card 6403). The queue below waits for it. --}}
            <meta name="google-tag-src" content="https://www.googletagmanager.com/gtag/js?id={{ $gtagIds[0] }}">
            {{-- The consent default comes before gtag('config'), so EEA/UK visitors get no
                 Google cookies until the consent message answers (card 5529). --}}
            <script nonce="{{ app('csp-nonce') }}">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('consent','default',{!! json_encode(['ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied', 'analytics_storage' => 'denied', 'region' => array_values(config('analytics.consent_denied_regions')), 'wait_for_update' => (int) config('analytics.consent_wait_for_update')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) !!});gtag('js',new Date());@foreach ($gtagIds as $gtagId)gtag('config',@js($gtagId));@endforeach</script>
        @endif
        {{-- "@@context" is Blade's escape for a literal "@context": unescaped, Laravel's
             @context directive compiles the JSON-LD key into PHP (card 4456). --}}
        <script type="application/ld+json" nonce="{{ app('csp-nonce') }}">{!! json_encode(['@@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'AniTrack', 'url' => config('app.url')], JSON_UNESCAPED_SLASHES) !!}</script>
        {{-- A page's own structured data (card 4481: BlogPosting), from its `json_ld` prop.
             JSON_HEX_TAG keeps a "</script>" in a post title from closing the tag. --}}
        @if (! empty($page['props']['json_ld']) && is_array($page['props']['json_ld']))
            <script type="application/ld+json" nonce="{{ app('csp-nonce') }}">{!! json_encode($page['props']['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endif
        {{-- Card 5710: no admin.* / horizon.* route names for non-admins. --}}
        @routes(\App\Support\ZiggyGroup::for(request()), nonce: app('csp-nonce'))
        {{-- The page's own code too (card 6404): otherwise the browser only finds it once app.ts
             has arrived and run, a whole round trip later on a slow connection. --}}
        @php($pageEntry = 'resources/js/Pages/'.($page['component'] ?? '').'.vue')
        {{-- On a first visit the CSS is printed here instead of linked (card 6510). --}}
        {!! \App\Support\PageStyles::firstVisitInline(
            app(\Illuminate\Foundation\Vite::class)(is_file(base_path($pageEntry)) ? ['resources/js/app.ts', $pageEntry] : ['resources/js/app.ts']),
            request(),
        ) !!}
        {{-- The SSR head carries the page's own title; the fallback is only for pages
             rendered without SSR, so a page never has two titles (card 4242). --}}
        <x-inertia::head>
            <title data-inertia>{{ config('app.name', 'AniTrack') }}</title>
        </x-inertia::head>
        {{-- After the SSR head, which it reads (card 6716). --}}
        @foreach (app(\App\Support\ShareTags::class)->tags(app(\Inertia\Ssr\SsrState::class)->response?->head) as [$attribute, $name, $content])
            <meta {{ $attribute }}="{{ $name }}" content="{{ $content }}">
        @endforeach
    </head>
    <body class="antialiased bg-gray-950 text-gray-100">
        {{-- Without the server renderer the page data is printed here, minus the route list that
             @@routes already printed (ssr.ts does the same with it) (card 6406). --}}
        @if (app(\Inertia\Ssr\SsrState::class)->response)
            @inertia
        @else
            <script data-page="app" type="application/json">{!! json_encode(['props' => \Illuminate\Support\Arr::except($page['props'], 'ziggy')] + $page, JSON_HEX_TAG) !!}</script><div id="app"></div>
        @endif
    </body>
</html>
