<?php

namespace App\Support;

use Tighten\Ziggy\Output\Script;

/**
 * The route list `@routes` prints, without what only `route().current()` and the TypeScript
 * generator read (card 6685): about 200 compressed bytes less on every page. Our code never calls
 * `route().current()`; LighterPagesTest keeps it that way.
 */
final class ZiggyScript extends Script
{
    public function __toString(): string
    {
        $ziggy = $this->ziggy->toArray();
        foreach ($ziggy['routes'] as &$route) {
            unset($route['methods'], $route['parameters']);
        }

        // Hex-escaped, because this sits inside a <script>.
        $json = json_encode($ziggy, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return "<script type=\"text/javascript\"{$this->nonce}>const Ziggy={$json};{$this->function}</script>";
    }
}
