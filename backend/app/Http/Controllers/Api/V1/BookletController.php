<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\BookletStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BookletResource;
use App\Models\Booklet;
use App\Services\BookletPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /booklets/{token}: a guest's private journey booklet (website page /booklet/:token).
 * GET /booklets/{token}/pdf: its server-made PDF (download), same access rules.
 *
 * The token is the only key (48 random characters), so:
 *  - shared booklets only; drafts are 404 unless the request carries a valid signed preview (admin "Preview")
 *  - an expired link is 410 Gone, so the page can say "ask us for a new link" instead of "not found"
 *  - answers are noindex + no-store (route middleware), and the routes have their own tight rate limit
 */
final class BookletController extends Controller
{
    public function show(Request $request, string $token, BookletPdf $pdf): BookletResource
    {
        $preview = $request->hasValidRelativeSignature();
        $booklet = BookletPdf::loadForGuest($this->find($token, $preview));

        // pdfUrl only when the stored PDF matches what the page shows; otherwise "Download PDF" prints the page
        // and a fresh PDF is queued (e.g. after a template change), ready for the next visit.
        $fresh = $pdf->isFresh($booklet);
        if (! $fresh && ! $preview) {
            BookletPdf::queue($booklet, delaySeconds: 0);
        }

        return (new BookletResource($booklet))
            ->preview($preview)
            ->pdfUrl($fresh ? $pdf->downloadUrl($booklet, $preview) : null);
    }

    public function pdf(Request $request, string $token, BookletPdf $pdf): StreamedResponse
    {
        $booklet = $this->find($token, $request->hasValidRelativeSignature());

        abort_unless($pdf->isFresh($booklet), 404, 'The PDF of this booklet is being updated. Please try again in a minute.');

        return $pdf->disk()->download($booklet->pdf_path, $pdf->fileName($booklet), ['Content-Type' => 'application/pdf']);
    }

    private function find(string $token, bool $preview): Booklet
    {
        $booklet = Booklet::query()
            ->where('token', $token)
            ->when(! $preview, fn ($query) => $query->where('status', BookletStatus::Shared))
            ->first() ?? abort(404, 'Booklet not found.');

        if (! $preview && $booklet->isExpired()) {
            abort(410, 'This booklet link has expired.');
        }

        return $booklet;
    }
}
