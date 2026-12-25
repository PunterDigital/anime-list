<?php

namespace App\Http\Controllers;

use App\Models\Anime;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\FeatureFlagService;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap:xml', 21600, function () {
            return $this->generate();
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
        ]);
    }

    private function generate(): string
    {
        $urls = [];

        // Static pages
        $urls[] = $this->url(route('home'), 'daily', '1.0');
        $urls[] = $this->url(route('seasonal'), 'daily', '0.8');
        $urls[] = $this->url(route('schedule'), 'daily', '0.7');
        $urls[] = $this->url(route('anime.index'), 'daily', '0.8');
        $urls[] = $this->url(route('search'), 'weekly', '0.5');
        $urls[] = $this->url(route('top.rated'), 'daily', '0.8');
        $urls[] = $this->url(route('top.popular'), 'daily', '0.8');
        $urls[] = $this->url(route('terms'), 'monthly', '0.3');
        $urls[] = $this->url(route('privacy'), 'monthly', '0.3');

        if (app(FeatureFlagService::class)->active('site-stats', null)) {
            $urls[] = $this->url(route('stats'), 'daily', '0.5');
        }

        // Company pages are only reachable by crawlers once the flag is on
        // for everyone (guests), so list them under the same condition.
        if (app(FeatureFlagService::class)->active('company-pages', null)) {
            $urls[] = $this->url(route('about'), 'monthly', '0.4');
            $urls[] = $this->url(route('how-it-works'), 'monthly', '0.4');
            $urls[] = $this->url(route('contact'), 'monthly', '0.3');
        }

        // Blog (card 4481): like the company pages, only once guests can see it.
        if (app(FeatureFlagService::class)->active('blog', null)) {
            $latest = BlogPost::query()->published()->max('updated_at');
            $urls[] = $this->url(route('blog.index'), 'daily', '0.6', $latest ? Carbon::parse($latest)->toDateString() : null);

            BlogPost::query()
                ->published()
                ->select(['id', 'slug', 'updated_at', 'published_at'])
                ->orderBy('id')
                ->chunk(500, function ($posts) use (&$urls) {
                    foreach ($posts as $post) {
                        $urls[] = $this->url(
                            route('blog.show', $post->slug),
                            'monthly',
                            '0.6',
                            ($post->updated_at ?? $post->published_at)?->toDateString(),
                        );
                    }
                });
        }

        // Anime pages. Thin title pages (see Anime::isIndexable) carry a
        // robots noindex, so they are left out of the sitemap as well.
        Anime::query()
            ->whereNotNull('slug')
            ->safeForWork()->visible()
            ->whereNotNull('average_score')
            ->select(['id', 'slug', 'updated_at', 'synopsis', 'episodes', 'average_score', 'is_adult', 'nsfw_at', 'hidden_at'])
            ->withExists('episodeList')
            ->orderBy('id')
            ->chunk(1000, function ($animes) use (&$urls) {
                foreach ($animes as $anime) {
                    if (! $anime->isIndexable()) {
                        continue;
                    }

                    $urls[] = $this->url(
                        route('anime.show', $anime->slug),
                        'weekly',
                        '0.6',
                        $anime->updated_at?->toDateString(),
                    );
                }
            });

        // Public profiles
        User::query()
            ->where('list_is_public', true)
            ->whereNull('deleted_at')
            ->select(['username', 'updated_at'])
            ->orderBy('id')
            ->chunk(500, function ($users) use (&$urls) {
                foreach ($users as $user) {
                    $urls[] = $this->url(
                        route('profile.show', $user->username),
                        'weekly',
                        '0.4',
                        $user->updated_at?->toDateString(),
                    );
                }
            });

        $urlsXml = implode("\n", $urls);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
{$urlsXml}
</urlset>
XML;
    }

    private function url(string $loc, string $changefreq, string $priority, ?string $lastmod = null): string
    {
        $lastmodTag = $lastmod ? "\n    <lastmod>{$lastmod}</lastmod>" : '';

        return <<<XML
  <url>
    <loc>{$loc}</loc>{$lastmodTag}
    <changefreq>{$changefreq}</changefreq>
    <priority>{$priority}</priority>
  </url>
XML;
    }
}
