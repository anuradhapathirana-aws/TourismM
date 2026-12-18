<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookletResource\Pages;

use App\Filament\Resources\BookletResource;
use App\Filament\Resources\InquiryResource;
use App\Models\Booklet;
use App\Services\BookletPdf;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

final class EditBooklet extends EditRecord
{
    protected static string $resource = BookletResource::class;

    public function getTitle(): string
    {
        /** @var Booklet $record */
        $record = $this->getRecord();

        return trim("{$record->reference} · ".($record->prepared_for ?: $record->title));
    }

    /** A shared booklet gets a new PDF after every save (several quick saves make one). */
    protected function afterSave(): void
    {
        /** @var Booklet $record */
        $record = $this->getRecord();
        BookletPdf::queue($record->refresh());
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('preview')
                ->label('Preview')
                ->icon('heroicon-o-eye')
                ->color('primary')
                ->tooltip('Open the booklet as the guest sees it (works for drafts; the preview link expires after an hour).')
                ->url(fn (Booklet $record) => $record->previewUrl(), shouldOpenInNewTab: true),
            Actions\Action::make('downloadPdf')
                ->label(fn (Booklet $record) => "PDF r{$record->pdf_revision}")
                ->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->tooltip('Download the PDF the guest gets (up to date with the last save).')
                ->visible(fn (Booklet $record) => BookletPdf::enabled() && app(BookletPdf::class)->isFresh($record))
                ->action(function (Booklet $record) {
                    $pdf = app(BookletPdf::class);

                    return $pdf->disk()->download($record->pdf_path, $pdf->fileName($record));
                }),
            Actions\Action::make('makePdf')
                ->label('Make PDF')
                ->icon('heroicon-o-document-arrow-down')->color('gray')
                ->tooltip('Make a new PDF now. Shared booklets get one automatically after every save.')
                ->visible(fn () => BookletPdf::enabled())
                ->action(function (Booklet $record): void {
                    BookletPdf::queue($record, force: true, delaySeconds: 0);
                    Notification::make()->success()->title('Making the PDF')
                        ->body('It takes about a minute. Refresh this page to download it.')->send();
                }),
            Actions\Action::make('inquiry')
                ->label(fn (Booklet $record) => "Inquiry {$record->inquiry?->reference}")
                ->icon('heroicon-o-inbox-arrow-down')->color('gray')
                ->visible(fn (Booklet $record) => $record->inquiry_id !== null)
                ->url(fn (Booklet $record) => InquiryResource::getUrl('view', ['record' => $record->inquiry_id])),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
            Actions\ForceDeleteAction::make(),
        ];
    }
}
