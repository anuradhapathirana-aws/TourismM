<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Pages of a booklet that can be turned on or off (the cover is always shown). Order = page order. */
enum BookletSection: string implements HasLabel
{
    case Welcome = 'welcome';
    case Overview = 'overview';
    case Itinerary = 'itinerary';
    case Hotels = 'hotels';
    case Pricing = 'pricing';
    case GoodToKnow = 'good_to_know';
    case Terms = 'terms';
    case Contact = 'contact';

    public function getLabel(): string
    {
        return match ($this) {
            self::Welcome => 'Welcome letter',
            self::Overview => 'Journey at a glance (map)',
            self::Itinerary => 'Day by day',
            self::Hotels => 'Where you’ll stay',
            self::Pricing => 'Your investment (prices)',
            self::GoodToKnow => 'Good to know',
            self::Terms => 'Terms & payment',
            self::Contact => 'Next step & contact',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
