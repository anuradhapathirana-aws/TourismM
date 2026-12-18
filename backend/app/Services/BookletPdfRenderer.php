<?php

declare(strict_types=1);

namespace App\Services;

use Spatie\Browsershot\Browsershot;

/**
 * Prints a web page to an A4 PDF with headless Chrome (spatie/browsershot + puppeteer in backend/node_modules).
 * Kept apart from BookletPdf so tests can swap it for a fake.
 */
class BookletPdfRenderer
{
    /** @return string the PDF bytes */
    public function render(string $url): string
    {
        $config = config('booklets.pdf');
        $timeout = (int) $config['timeout_seconds'];

        $shot = Browsershot::url($url)
            ->setNodeModulePath(base_path('node_modules'))
            ->windowSize(1240, 1754)
            ->format('A4')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->emulateMedia('print')
            ->waitUntilNetworkIdle(false)
            // The website page raises this flag once photos, fonts and the route map are in (?pdf=1)
            ->waitForFunction('window.bookletReady === true', null, ($timeout - 15) * 1000)
            ->timeout($timeout);

        if ($config['chrome_path']) {
            $shot->setChromePath($config['chrome_path']);
        }
        if ($config['node_binary']) {
            $shot->setNodeBinary($config['node_binary']);
        }
        if ($config['npm_binary']) {
            $shot->setNpmBinary($config['npm_binary']);
        }
        if ($config['no_sandbox']) {
            $shot->noSandbox();
        }

        return $shot->pdf();
    }
}
