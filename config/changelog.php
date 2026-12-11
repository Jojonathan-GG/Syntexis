<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Changelog
    |--------------------------------------------------------------------------
    |
    | Ship dates only — an entry appears when the thing ships, dated the day it
    | landed. Never backfill a timeline to make the product look older.
    |
    | Every entry: date (Y-m-d), title, tag, summary, and optional items.
    |
    */

    'entries' => [
        [
            'date' => '2026-12-11',
            'title' => 'The copilot remembers the conversation',
            'tag' => 'AI',
            'summary' => 'Chat turns are stored per workspace, so a thread survives a reload instead of starting over.',
            'items' => [
                'Chat history is scoped to your workspace and restored when you return.',
                'Empty replies from the provider are reported instead of rendering as a blank message.',
            ],
        ],
        [
            'date' => '2026-12-11',
            'title' => 'Directives: what changed, and what to do about it',
            'tag' => 'Insights',
            'summary' => 'Trend, stock, margin and concentration checks run after ingest and arrive as cards you can dismiss.',
            'items' => [
                'Directive cards show the evidence they were built from.',
                'The weekly digest includes the top directives.',
            ],
        ],
        [
            'date' => '2026-12-11',
            'title' => 'A dashboard that proposes its own layout',
            'tag' => 'Dashboard',
            'summary' => 'Widgets and arrangement are proposed from the shape of your data, and you accept or dismiss them.',
            'items' => [],
        ],
    ],

];
