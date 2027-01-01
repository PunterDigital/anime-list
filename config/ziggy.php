<?php

use App\Support\ZiggyScript;

/*
 * Card 5710: the route list printed by @routes (and given to the SSR server)
 * leaves the admin and Horizon routes out for everyone but admins. See
 * App\Support\ZiggyGroup. The public list also leaves out names our JavaScript never passes to
 * route() (card 6406; LighterPagesTest checks both ways). Account pages stay in: a guest who
 * signs in keeps the list of the page they arrived on.
 */
return [
    // resources/js/app.ts puts the bundled route() on window, so @routes prints only the list
    // and not a second copy of the function (19 KB before compression, on every page).
    'skip-route-function' => true,

    'output' => ['script' => ZiggyScript::class],

    'groups' => [
        'public' => [
            '!admin.*', '!horizon.*',
            '!api.v1.*', '!api.list.*', '!api.playlists.*', '!api.discover.*', '!api.anime.*',
            '!storage.*', '!sanctum.*', '!version', '!blog.feed', '!blog.image', '!api.search', '!account.restore', '!passport.*', '!mcp', '!mcp.*', '!extension.*', '!password.reset', '!verification.verify', '!verification.notice',
        ],
    ],
];
