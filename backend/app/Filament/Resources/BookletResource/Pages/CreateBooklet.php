<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookletResource\Pages;

use App\Filament\Resources\BookletResource;
use App\Models\Inquiry;
use App\Services\BookletBuilder;
use App\Support\Validation\BookletRules;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * "Create booklet": pick what to copy (tour package / guest's request / blank), then the editor opens.
 * Pre-filled from the query string by the Inquiry and Tour "Create booklet" buttons: ?inquiry=ID&tour=ID.
 */
final class CreateBooklet extends CreateRecord
{
    protected static string $resource = BookletResource::class;

    protected static ?string $title = 'Create booklet';

    protected static bool $canCreateAnother = false;

    protected function fillForm(): void
    {
        $inquiryId = request()->integer('inquiry') ?: null;
        $tourId = request()->integer('tour') ?: ($inquiryId ? Inquiry::whereKey($inquiryId)->value('tour_id') : null);

        $this->form->fill([
            'start' => $tourId || ! $inquiryId ? BookletRules::START_TOUR : BookletRules::START_REQUEST,
            'tour_id' => $tourId,
            'inquiry_id' => $inquiryId,
        ]);
    }

    /** @param array{start: string, tour_id?: ?int, inquiry_id?: ?int} $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(BookletBuilder::class)->create($data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Booklet created. Edit it for the guest, then set it to Shared.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
