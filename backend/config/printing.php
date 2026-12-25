<?php

/** On a developer's machine, the headless browser that Playwright installed is good enough. */
$fromPlaywright = fn (): ?string => collect([
    '/Library/Caches/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-*/chrome-headless-shell',
    '/.cache/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-*/chrome-headless-shell',
])->flatMap(fn ($path) => glob(getenv('HOME').$path) ?: [])->sort(SORT_NATURAL)->last();

return [
    // The headless Chromium that makes PDFs. A server must name it.
    'chromium' => env('CHROMIUM_PATH') ?: (in_array(env('APP_ENV'), ['local', 'testing'], true) ? $fromPlaywright() : null),

    // Seconds before a PDF is given up.
    'timeout' => (int) env('CHROMIUM_TIMEOUT', 20),
];
