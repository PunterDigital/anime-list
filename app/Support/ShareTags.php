<?php

namespace App\Support;

/**
 * The preview tags (og:*, twitter:*) that Discord, WhatsApp, X and others read from a
 * shared link (card 6716). The root view prints them for every page, so pages don't
 * write their own.
 *
 * A controller calls {@see set()} when the page has a picture or a better text of its
 * own. Every other page uses the title, description and canonical link that its Vue
 * `<Head>` gave the server renderer, and the site's picture.
 *
 * Scoped: one per request.
 */
class ShareTags
{
    /** 1200x630, made by scripts/share-picture.mjs. New picture: new name, or services keep the old one. */
    public const PICTURE = '/share/anitrack-2.jpg';

    private const TITLE = 'AniTrack';

    private const DESCRIPTION = 'Discover, track and manage your anime, all in one place.';

    /** @var array<string, mixed> */
    private array $page = [];

    /**
     * @param  string|null  $image  a picture of the page itself; without one the site's picture is used
     * @param  bool  $wide  the picture is wide enough for a large preview; a cover or an avatar isn't
     * @param  array{0: int, 1: int}|null  $size
     */
    public function set(
        string $title,
        ?string $description = null,
        ?string $image = null,
        bool $wide = false,
        ?array $size = null,
        string $type = 'website',
    ): void {
        $this->page = compact('title', 'description', 'image', 'wide', 'size', 'type');
    }

    /**
     * @param  string|null  $head  what the server renderer put in `<head>`; null when it didn't answer
     * @return list<array{0: 'property'|'name', 1: string, 2: string}>
     */
    public function tags(?string $head = null): array
    {
        $fromHead = $head === null ? [] : $this->read($head);

        $title = $this->page['title'] ?? $fromHead['title'] ?? self::TITLE;
        $description = ($this->page['description'] ?? null) ?: ($fromHead['description'] ?? self::DESCRIPTION);
        $image = $this->page['image'] ?? null;
        $size = $image ? $this->page['size'] : [1200, 630];
        $wide = ! $image || $this->page['wide'];

        $tags = [
            ['property', 'og:site_name', 'AniTrack'],
            ['property', 'og:title', $title],
            ['property', 'og:description', $description],
            ['property', 'og:type', $this->page['type'] ?? 'website'],
            ['property', 'og:url', $fromHead['url'] ?? url()->current()],
            ['property', 'og:image', url($image ?? self::PICTURE)],
        ];
        if ($size) {
            $tags[] = ['property', 'og:image:width', (string) $size[0]];
            $tags[] = ['property', 'og:image:height', (string) $size[1]];
        }
        $tags[] = ['property', 'og:image:alt', $image ? $title : 'AniTrack: discover, track and manage your anime'];
        // X takes the title, text and picture from the og: tags.
        $tags[] = ['name', 'twitter:card', $wide ? 'summary_large_image' : 'summary'];

        return $tags;
    }

    /** @return array{title?: string, description?: string, url?: string} */
    private function read(string $head): array
    {
        $found = [];
        if (preg_match('#<title[^>]*>([^<]*)</title>#', $head, $m)) {
            $found['title'] = $m[1];
        }

        preg_match_all('#<(?:meta|link)((?:\s+[\w:-]+(?:="[^"]*")?)*)\s*/?>#', $head, $elements);
        foreach ($elements[1] as $attributes) {
            preg_match_all('#([\w:-]+)="([^"]*)"#', $attributes, $m);
            $a = array_combine($m[1], $m[2]);
            if (($a['name'] ?? '') === 'description') {
                $found['description'] = $a['content'] ?? '';
            } elseif (($a['rel'] ?? '') === 'canonical') {
                $found['url'] = $a['href'] ?? '';
            }
        }

        return array_filter(array_map(
            fn (string $text) => trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5)),
            $found,
        ));
    }
}
