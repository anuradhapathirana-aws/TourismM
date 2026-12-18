<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookletResource\Pages;

use App\Filament\Resources\BookletResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

final class ListBooklets extends ListRecords
{
    protected static string $resource = BookletResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Create booklet')];
    }
}
