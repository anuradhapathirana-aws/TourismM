<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Booklet;
use App\Services\BookletPdf;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Makes a booklet's PDF (BookletPdf::generate). One pending job per booklet: saves made while it waits are
 * picked up when it runs (it reads the latest data); a save made while it runs queues the next revision.
 */
final class GenerateBookletPdf implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 150;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $bookletId, public readonly bool $force = false) {}

    public function uniqueId(): string
    {
        return (string) $this->bookletId;
    }

    public function handle(BookletPdf $pdf): void
    {
        $booklet = Booklet::query()->find($this->bookletId);

        if ($booklet !== null) {
            $pdf->generate($booklet, $this->force);
        }
    }

    public function failed(?Throwable $exception): void
    {
        // The message never contains the private token (BookletPdf::clean)
        Log::warning('Booklet PDF could not be made.', ['booklet_id' => $this->bookletId, 'error' => $exception?->getMessage()]);
    }
}
