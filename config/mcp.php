<?php

/*
 * The MCP server at /mcp (card 7046). Anyone can register an app with /oauth/register, so where
 * an app may send people back to after signing in is what keeps a made-up "Claude" out: only the
 * real addresses of Claude and ChatGPT, and apps on the person's own computer.
 */
return [
    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'https://chatgpt.com',
        // Any port of localhost, 127.0.0.1 and [::1]: Claude Code and other apps on a computer.
        'http://localhost',
    ],

    'custom_schemes' => [],

    'authorization_server' => null,

    'clients' => [],
];
