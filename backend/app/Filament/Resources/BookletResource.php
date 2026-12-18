<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Enums\BookletStatus;
use App\Filament\Resources\BookletResource\BookletForm;
use App\Filament\Resources\BookletResource\Pages;
use App\Models\Booklet;
use App\Models\Tour;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Journey booklets: personalised tour plans for one guest (copied from a tour or an inquiry, then edited).
 * Create = "start from" step (BookletBuilder) → edit page with the full editor.
 */
final class BookletResource extends Resource
{
    protected static ?string $model = Booklet::class;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationGroup = 'Inquiries';

    protected static ?string $navigationLabel = 'Journey booklets';

    protected static ?string $modelLabel = 'booklet';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function form(Form $form): Form
    {
        return $form->getOperation() === 'create'
            ? $form->schema(BookletForm::start())
            : $form->columns(['lg' => 4])->schema(BookletForm::schema());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['inquiry:id,reference', 'media'])
                ->withCount('days'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\SpatieMediaLibraryImageColumn::make('cover')->collection('cover')->conversion('thumb')->square()->label(''),
                Tables\Columns\TextColumn::make('reference')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('title')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('prepared_for')->label('Prepared for')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('inquiry.reference')->label('Inquiry')->placeholder('—')->toggleable()
                    ->url(fn (Booklet $record) => $record->inquiry_id ? InquiryResource::getUrl('view', ['record' => $record->inquiry_id]) : null),
                Tables\Columns\TextColumn::make('start_date')->label('Starts')->date('d M Y')->sortable()->placeholder('—'),
                Tables\Columns\TextColumn::make('days_count')->label('Duration')->sortable()
                    ->formatStateUsing(fn (int $state) => Tour::durationLabel($state) ?: '—'),
                Tables\Columns\TextColumn::make('status')->badge()->sortable(),
                Tables\Columns\TextColumn::make('view_count')->label('Views')->sortable()
                    ->tooltip(fn (Booklet $record) => $record->last_viewed_at ? 'Last opened '.$record->last_viewed_at->format('d M Y, H:i') : null),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->since()->sortable()->dateTimeTooltip('d M Y, H:i'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(BookletStatus::class),
                Tables\Filters\SelectFilter::make('inquiry')->relationship('inquiry', 'reference')->searchable(),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
                Tables\Actions\ForceDeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                    Tables\Actions\ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title', 'prepared_for'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBooklets::route('/'),
            'create' => Pages\CreateBooklet::route('/create'),
            'edit' => Pages\EditBooklet::route('/{record}/edit'),
        ];
    }
}
