<?php

$frontend = trim(explode(',', (string) env('FRONTEND_URLS', 'http://localhost:5173'))[0]);

return [
    // Guest link = {public_url}/{token}. The website page that shows it is /booklet/:token.
    'public_url' => rtrim((string) env('BOOKLET_URL', rtrim($frontend, '/').'/booklet'), '/'),

    // Length of the private link token (letters + digits). 48 ≈ 285 bits: cannot be guessed.
    'token_length' => 48,

    // GET /api/v1/booklets/{token}: requests per minute per IP.
    'rate_limit_per_minute' => 20,

    // Admin "Preview" links (work for drafts too) expire after this many minutes.
    'preview_minutes' => 60,

    // Server PDF (Phase 3): headless Chrome (spatie/browsershot + puppeteer in backend/node_modules) opens the
    // website page /booklet/{token}?pdf=1 with a short signed link and prints it to A4. Made on the queue.
    'pdf' => [
        'enabled' => (bool) env('BOOKLET_PDF', true),
        'disk' => env('BOOKLET_PDF_DISK', 'local'),           // private disk: files are only served through the API
        'render_url' => rtrim((string) env('BOOKLET_RENDER_URL', ''), '/'), // website as Chrome reaches it; empty = public_url
        'delay_seconds' => 10,                                  // wait after a save, so several edits make one PDF
        'timeout_seconds' => 90,
        'chrome_path' => env('BROWSERSHOT_CHROME_PATH'),       // empty = Chrome downloaded by puppeteer
        'node_binary' => env('BROWSERSHOT_NODE_BINARY'),
        'npm_binary' => env('BROWSERSHOT_NPM_BINARY'),
        'no_sandbox' => (bool) env('BROWSERSHOT_NO_SANDBOX', false), // Linux servers running as root need this
    ],

    // First-time defaults of the "Booklet template" settings page (Settings → Booklet template).
    'defaults' => [
        'valid_days' => 14,
        'sign_off' => 'Warm regards, the Lean Global team',
        'welcome_note' => '<p>Thank you for choosing Lean Global Travel &amp; Tourism. We have prepared this journey around what you told us you love, and your private chauffeur-guide will be with you from the moment you land.</p><p>Every day can still be changed: tell us what you would like more (or less) of, and we will adjust the plan for you.</p>',
        'good_to_know' => '<h3>Before you travel</h3><ul><li>Apply for your Sri Lanka ETA (visa) online before departure.</li><li>Pack light cotton clothes, a light jacket for the hill country, and clothes that cover shoulders and knees for temples.</li><li>The local currency is the Sri Lankan rupee (LKR). Cards are accepted in hotels; carry cash for markets and tips.</li></ul>',
        'terms' => '<p>A 25% deposit confirms your booking; the balance is due 30 days before arrival. Prices are per person in the currency shown and valid until the date on the pricing page. Hotels are subject to availability at the time of booking.</p>',
        'sections' => ['welcome', 'overview', 'itinerary', 'hotels', 'pricing', 'good_to_know', 'terms', 'contact'],
    ],
];
