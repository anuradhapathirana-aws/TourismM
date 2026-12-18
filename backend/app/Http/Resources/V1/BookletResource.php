<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\BookletSection;
use App\Enums\Meal;
use App\Models\Activity;
use App\Models\Booklet;
use App\Models\BookletDay;
use App\Models\BookletPrice;
use App\Models\BookletTemplate;
use App\Models\Destination;
use App\Models\Tour;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A guest's journey booklet for the website page /booklet/:token (camelCase, see CLAUDE.md → API contract).
 * Never exposes the token, the guest's contact details, internal notes or ids of staff.
 * Itinerary days use the same shape as GET /tours/{slug} (+ the day's date), so the route map is reused as is.
 *
 * @mixin Booklet
 */
final class BookletResource extends JsonResource
{
    private bool $preview = false;

    private ?string $pdfUrl = null;

    public function preview(bool $preview): self
    {
        $this->preview = $preview;

        return $this;
    }

    /** Download link of the server PDF, only when it is up to date (BookletPdf::isFresh). */
    public function pdfUrl(?string $url): self
    {
        $this->pdfUrl = $url;

        return $this;
    }

    public function toArray(Request $request): array
    {
        /** @var Collection<int, BookletDay> $days */
        $days = $this->days;
        $sections = collect(BookletSection::cases())
            ->filter(fn (BookletSection $section) => $this->hasSection($section))
            ->map(fn (BookletSection $section) => $section->value)
            ->values();

        return [
            'reference' => $this->reference,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'preparedFor' => $this->prepared_for,
            'travellers' => $this->travellers,
            'pax' => $this->pax,
            'startDate' => $this->start_date?->toDateString(),
            'endDate' => $days->isNotEmpty() ? $this->dateOfDay($days->count())?->toDateString() : null,
            'duration' => Tour::durationLabel($days->count()),
            'days' => $days->count(),
            'image' => $this->imageUrl('cover', 'card'),
            'imageLarge' => $this->imageUrl('cover', 'large'),
            'sections' => $sections,
            'welcomeNote' => $this->welcome_note,
            'signOff' => BookletTemplate::current()->sign_off,
            'consultant' => $this->consultant ? ['name' => $this->consultant->name] : null,
            'highlights' => $this->highlights ?? [],
            'stats' => [
                'places' => $days->flatMap(fn (BookletDay $day) => $day->destinations->pluck('id'))->unique()->count(),
                'km' => (int) $days->sum('distance_km'),
                'nights' => max($days->count() - 1, 0),
            ],
            'itinerary' => $days->map(fn (BookletDay $day) => [
                'day' => $day->day_number,
                'date' => $this->dateOfDay($day->day_number)?->toDateString(),
                'title' => $day->title,
                'details' => $day->description,
                'overnight' => $day->overnightCity ? ['name' => $day->overnightCity->name, 'slug' => $day->overnightCity->slug] : null,
                'hotel' => $day->hotel,
                'meals' => collect($day->meals ?? [])->map(fn (string $m) => Meal::tryFrom($m)?->value)->filter()->values(),
                'activities' => $day->activities->map(fn (Activity $activity) => TourResource::activityData($activity))->values(),
                'distanceKm' => $day->distance_km,
                'driveHours' => $day->drive_hours,
                'image' => $day->imageUrl('image', 'card'),
                'destinations' => $day->destinations->map(fn (Destination $point) => TourResource::pointData($point))->values(),
            ])->values(),
            'stays' => $this->stays($days),
            'currency' => config('tours.currency'),
            'prices' => $this->prices->map(fn (BookletPrice $line) => [
                'label' => $line->label,
                'unit' => $line->unit->value,
                'amount' => (float) $line->amount,
            ])->values(),
            'priceNote' => $this->price_note,
            'validUntil' => $this->valid_until?->toDateString(),
            'inclusions' => $this->inclusions ?? [],
            'exclusions' => $this->exclusions ?? [],
            'goodToKnow' => $this->good_to_know,
            'terms' => $this->terms,
            'pdfUrl' => $this->pdfUrl,
            'preview' => $this->preview,
        ];
    }

    /**
     * Where the guests sleep: consecutive nights in the same hotel (and city) merged into one stay.
     *
     * @param  Collection<int, BookletDay>  $days
     * @return list<array{hotel: ?string, city: ?string, nights: int, fromDay: int, checkIn: ?string, image: ?string}>
     */
    private function stays(Collection $days): array
    {
        $stays = [];
        foreach ($days as $day) {
            if (blank($day->hotel) && $day->overnightCity === null) {
                continue; // no night here (e.g. departure day)
            }
            $city = $day->overnightCity?->name;
            $last = array_key_last($stays);
            if ($last !== null && $stays[$last]['hotel'] === $day->hotel && $stays[$last]['city'] === $city
                && $stays[$last]['fromDay'] + $stays[$last]['nights'] === $day->day_number) {
                $stays[$last]['nights']++;

                continue;
            }
            $stays[] = [
                'hotel' => $day->hotel,
                'city' => $city,
                'nights' => 1,
                'fromDay' => $day->day_number,
                'checkIn' => $this->dateOfDay($day->day_number)?->toDateString(),
                'image' => $day->imageUrl('image', 'thumb'),
            ];
        }

        return $stays;
    }
}
