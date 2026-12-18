<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookletStatus;
use App\Http\Resources\V1\BookletResource;
use App\Jobs\GenerateBookletPdf;
use App\Models\Booklet;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The server-made PDF of a booklet: the website page printed by headless Chrome, so web and PDF share one design.
 *
 *  - Stored on a private disk (booklets/{id}/BK-…-r{revision}.pdf) and served only via GET /booklets/{token}/pdf.
 *  - Fresh while its fingerprint (sha1 of the exact data the guest page shows) matches the booklet's current
 *    data; any change (text, days, prices, places, photos, the template sign-off) makes it stale and a new
 *    revision is made on the queue. A stale file is never served (old prices).
 *  - Chrome errors can contain the page URL, so the token and signature are stripped before they are stored or logged.
 */
final class BookletPdf
{
    /** After a failure, automatic rebuilds pause this long (the admin "Make PDF" button still works). */
    private const FAILURE_PAUSE_MINUTES = 10;

    public function __construct(private readonly BookletPdfRenderer $renderer) {}

    public static function enabled(): bool
    {
        return (bool) config('booklets.pdf.enabled');
    }

    /**
     * Queues a rebuild. Automatic calls (after a save, on sharing, when the guest opens a stale booklet) only
     * act on shared booklets; $force (admin button) builds any booklet, even when the PDF looks fresh.
     */
    public static function queue(Booklet $booklet, bool $force = false, ?int $delaySeconds = null): void
    {
        if (! self::enabled() || $booklet->trashed()) {
            return;
        }
        if (! $force && ($booklet->status !== BookletStatus::Shared || Cache::has(self::failureKey($booklet)))) {
            return;
        }

        GenerateBookletPdf::dispatch($booklet->id, $force)
            ->delay($delaySeconds ?? (int) config('booklets.pdf.delay_seconds', 10))
            ->afterCommit();
    }

    /** The relations the guest page (and so the fingerprint) needs; shared with the API controller. */
    public static function loadForGuest(Booklet $booklet): Booklet
    {
        return $booklet->loadMissing([
            'media',
            'consultant:id,name',
            'prices',
            'days.overnightCity:id,name,slug',
            'days.media',
            'days.activities' => fn ($query) => $query->active()->with('media'),
            'days.destinations' => fn ($query) => $query->public()->with(['media', 'placeType:id,name', 'city:id,name']),
        ]);
    }

    public function fingerprint(Booklet $booklet): string
    {
        $data = (new BookletResource(self::loadForGuest($booklet)))->resolve();
        unset($data['pdfUrl'], $data['preview']);

        return sha1((string) json_encode($data));
    }

    public function isFresh(Booklet $booklet): bool
    {
        return $booklet->pdf_path !== null
            && $booklet->pdf_hash === $this->fingerprint($booklet)
            && $this->disk()->exists($booklet->pdf_path);
    }

    /**
     * Makes a new revision. Returns false when the current PDF is already up to date (and not forced).
     *
     * @throws RuntimeException when Chrome fails (message without the token)
     */
    public function generate(Booklet $booklet, bool $force = false): bool
    {
        $booklet = self::loadForGuest($booklet);
        $hash = $this->fingerprint($booklet);

        if (! $force && $booklet->pdf_hash === $hash && $booklet->pdf_path && $this->disk()->exists($booklet->pdf_path)) {
            return false;
        }

        try {
            $bytes = $this->renderer->render($this->renderUrl($booklet));
            if (! str_starts_with($bytes, '%PDF')) {
                throw new RuntimeException('Chrome did not return a PDF.');
            }
        } catch (Throwable $e) {
            $message = $this->clean($e->getMessage(), $booklet);
            $this->store($booklet, ['pdf_error' => $message]);
            Cache::put(self::failureKey($booklet), true, now()->addMinutes(self::FAILURE_PAUSE_MINUTES));

            throw new RuntimeException("Booklet {$booklet->reference} PDF failed: {$message}", 0);
        }

        $revision = $booklet->pdf_revision + 1;
        $path = "booklets/{$booklet->id}/{$booklet->reference}-r{$revision}.pdf";
        $this->disk()->put($path, $bytes);
        if ($booklet->pdf_path && $booklet->pdf_path !== $path) {
            $this->disk()->delete($booklet->pdf_path);
        }

        Cache::forget(self::failureKey($booklet));
        $this->store($booklet, [
            'pdf_path' => $path,
            'pdf_hash' => $hash,
            'pdf_revision' => $revision,
            'pdf_generated_at' => now(),
            'pdf_error' => null,
        ]);

        return true;
    }

    public function deleteFile(Booklet $booklet): void
    {
        $this->disk()->deleteDirectory("booklets/{$booklet->id}");
    }

    /** Download name, e.g. BK-2612-00001-cultural-triangle-heritage-r2.pdf */
    public function fileName(Booklet $booklet): string
    {
        return $booklet->reference.'-'.Str::limit(Str::slug($booklet->title), 60, '')."-r{$booklet->pdf_revision}.pdf";
    }

    /** Link for the website's "Download PDF" button; staff previews get a signed one (works for drafts). */
    public function downloadUrl(Booklet $booklet, bool $preview = false): string
    {
        if (! $preview) {
            return route('booklets.pdf', ['token' => $booklet->token]);
        }

        return url(URL::temporarySignedRoute('booklets.pdf', now()->addMinutes((int) config('booklets.preview_minutes', 60)), ['token' => $booklet->token], absolute: false));
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('booklets.pdf.disk', 'local'));
    }

    /** The website page Chrome prints: a 15-minute signed preview (drafts and expired links print too) + ?pdf=1. */
    private function renderUrl(Booklet $booklet): string
    {
        $base = config('booklets.pdf.render_url') ?: config('booklets.public_url');

        return rtrim((string) $base, '/').'/'.$booklet->token.'?'.$booklet->previewQuery(15).'&pdf=1';
    }

    /** Saves PDF bookkeeping without touching updated_at or firing model events. */
    private function store(Booklet $booklet, array $values): void
    {
        $booklet->forceFill($values);
        $booklet->timestamps = false;
        $booklet->saveQuietly();
        $booklet->timestamps = true;
    }

    private function clean(string $message, Booklet $booklet): string
    {
        $message = str_replace($booklet->token, '[token]', $message);
        $message = (string) preg_replace('/(signature|expires)=[^&\s"\'\\\\]+/i', '$1=[hidden]', $message);

        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $message)), 480);
    }

    private static function failureKey(Booklet $booklet): string
    {
        return "booklet-pdf-failed:{$booklet->id}";
    }
}
