<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a booklet price line is charged. */
enum BookletPriceUnit: string implements HasLabel
{
    case PerPerson = 'per_person';
    case Total = 'total';

    public function getLabel(): string
    {
        return match ($this) {
            self::PerPerson => 'Per person',
            self::Total => 'Total',
        };
    }
}
