<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookletPriceUnit;
use App\Enums\BookletStatus;
use App\Models\Booklet;
use App\Models\BookletDay;
use App\Models\BookletTemplate;
use App\Models\Destination;
use App\Models\Inquiry;
use App\Models\Tour;
use App\Models\TourPrice;
use App\Support\Validation\BookletRules;
use App\Support\Validation\TourRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates journey booklets as SNAPSHOTS: days, places, activities, prices and photos are copied, so a booklet
 * never changes when its tour is edited later. House defaults (letter, good to know, terms, sections) come from
 * BookletTemplate; guest details (name, travellers, dates) from the inquiry when there is one.
 *
 * Used by the admin "Create booklet" page; any future entry point (API, artisan) must use it too.
 */
final class BookletBuilder
{
    /** Entry point for the admin "start from" step. @param array{start: string, tour_id?: ?int, inquiry_id?: ?int} $data */
    public function create(array $data): Booklet
    {
        $inquiry = filled($data['inquiry_id'] ?? null) ? Inquiry::with(['guest', 'destinations.city', 'activities'])->findOrFail($data['inquiry_id']) : null;

        return match ($data['start']) {
            BookletRules::START_TOUR => $this->fromTour(Tour::findOrFail($data['tour_id']), $inquiry),
            BookletRules::START_REQUEST => $this->fromRequest($inquiry ?? throw new \InvalidArgumentException('An inquiry is required.')),
            default => $this->blank($inquiry),
        };
    }

    /** Copy a tour package: every day (places + activities in order, hotel, meals, driving, photo), prices, inclusions. */
    public function fromTour(Tour $tour, ?Inquiry $inquiry = null): Booklet
    {
        $tour->loadMissing(['days.destinations', 'days.activities', 'days.media', 'prices', 'media']);

        return DB::transaction(function () use ($tour, $inquiry): Booklet {
            $booklet = $this->newBooklet($inquiry, [
                'tour_id' => $tour->id,
                'title' => $tour->title,
                'subtitle' => $tour->summary,
                'highlights' => $tour->highlights,
                'inclusions' => $tour->inclusions,
                'exclusions' => $tour->exclusions,
            ]);

            foreach ($tour->days as $tourDay) {
                $day = $booklet->days()->create($tourDay->only(['day_number', 'title', 'description', 'overnight_city_id', 'hotel', 'meals', 'distance_km', 'drive_hours']));
                $this->syncOrdered($day, $tourDay->destinations->pluck('id'), $tourDay->activities->pluck('id'));
                $tourDay->getFirstMedia('image')?->copy($day, 'image');
            }

            foreach ($this->priceLines($tour->prices, $booklet->pax) as $i => $line) {
                $booklet->prices()->create([...$line, 'sort_order' => $i + 1]);
            }

            $tour->getFirstMedia('cover')?->copy($booklet, 'cover');

            return $this->finish($booklet, $inquiry, "from the tour “{$tour->title}”");
        });
    }

    /**
     * Draft plan from a "Build your own journey" request: one day per night (+ departure day), the places and
     * activities the guest picked spread over the days in their order. The consultant then refines it.
     */
    public function fromRequest(Inquiry $inquiry): Booklet
    {
        $inquiry->loadMissing(['guest', 'destinations.city', 'activities']);

        return DB::transaction(function () use ($inquiry): Booklet {
            $booklet = $this->newBooklet($inquiry, ['title' => 'Your Sri Lanka Journey']);

            $points = $inquiry->destinations;
            $dayCount = $inquiry->nights() !== null
                ? $inquiry->nights() + 1
                : max(1, (int) ceil($points->count() / 2));
            $dayCount = min(max($dayCount, 1), TourRules::MAX_DAYS);

            // Arrival day … sightseeing days; keep the last day free for departure when the trip is long enough
            $planDays = $dayCount >= 3 ? $dayCount - 1 : $dayCount;
            $pointsByDay = $this->spread($points, $planDays);
            $activitiesByDay = $this->spread($inquiry->activities, $planDays);

            for ($n = 1; $n <= $dayCount; $n++) {
                /** @var Collection<int, Destination> $dayPoints */
                $dayPoints = $pointsByDay[$n - 1] ?? collect();
                $day = $booklet->days()->create(['day_number' => $n, 'title' => $this->dayTitle($n, $dayCount, $dayPoints)]);
                $this->syncOrdered($day, $dayPoints->pluck('id'), collect($activitiesByDay[$n - 1] ?? [])->pluck('id'));
            }

            return $this->finish($booklet, $inquiry, 'from the guest’s request');
        });
    }

    /** One empty day, house defaults and (if any) the guest's details. */
    public function blank(?Inquiry $inquiry = null): Booklet
    {
        return DB::transaction(function () use ($inquiry): Booklet {
            $booklet = $this->newBooklet($inquiry, ['title' => 'Your Sri Lanka Journey']);
            $booklet->days()->create(['day_number' => 1, 'title' => 'Arrival']);

            return $this->finish($booklet, $inquiry, 'blank');
        });
    }

    // ---- helpers ----

    /** @param array<string, mixed> $attributes */
    private function newBooklet(?Inquiry $inquiry, array $attributes): Booklet
    {
        $template = BookletTemplate::current();
        $pax = $inquiry?->guestCount() ?: null;

        return Booklet::create([
            'welcome_note' => $template->welcome_note,
            'good_to_know' => $template->good_to_know,
            'terms' => $template->terms,
            'sections' => $template->sections,
            'valid_until' => now()->addDays($template->valid_days ?: 14)->toDateString(),
            'status' => BookletStatus::Draft,
            'consultant_id' => $inquiry?->assigned_to ?? auth()->id(),
            'inquiry_id' => $inquiry?->id,
            'guest_id' => $inquiry?->guest_id,
            'prepared_for' => $inquiry?->guest?->name,
            'travellers' => $inquiry && $inquiry->travellersLabel() !== '—' ? $inquiry->travellersLabel() : null,
            'pax' => $pax !== null ? min($pax, TourRules::MAX_PAX) : null,
            'start_date' => $inquiry?->arrival_date,
            ...$attributes,
        ]);
    }

    private function finish(Booklet $booklet, ?Inquiry $inquiry, string $source): Booklet
    {
        $inquiry?->timeline()->create([
            'user_id' => auth()->id(),
            'body' => "Booklet {$booklet->fresh()->reference} created ({$source}).",
        ]);

        return $booklet->fresh();
    }

    /** Save places and activities with their order kept in the pivot. */
    private function syncOrdered(BookletDay $day, Collection $destinationIds, Collection $activityIds): void
    {
        $ordered = fn (Collection $ids): array => $ids->values()->mapWithKeys(fn ($id, int $i) => [(int) $id => ['sort_order' => $i + 1]])->all();

        $day->destinations()->sync($ordered($destinationIds->take(TourRules::MAX_POINTS_PER_DAY)));
        $day->activities()->sync($ordered($activityIds->take(TourRules::MAX_ACTIVITIES_PER_DAY)));
    }

    /**
     * Tour price rows → booklet lines. Known group size: only the matching row ("Per person · 2 travellers · Car").
     * Unknown (or no row matches): the whole table, one line per group size.
     *
     * @param  Collection<int, TourPrice>  $prices
     * @return list<array{label: string, unit: BookletPriceUnit, amount: mixed}>
     */
    private function priceLines(Collection $prices, ?int $pax): array
    {
        $line = fn (TourPrice $row, string $who): array => [
            'label' => collect(['Per person', $who, $row->vehicle])->filter()->implode(' · '),
            'unit' => BookletPriceUnit::PerPerson,
            'amount' => $row->price_per_person,
        ];

        if ($pax !== null) {
            $match = $prices->first(fn (TourPrice $row) => $row->pax_from <= $pax && ($row->pax_to === null || $row->pax_to >= $pax));
            if ($match) {
                return [$line($match, $pax.' '.($pax === 1 ? 'traveller' : 'travellers'))];
            }
        }

        return $prices->map(fn (TourPrice $row) => $line($row, $row->paxLabel().' travellers'))->values()->all();
    }

    /** Split items over $days days, in order, as evenly as possible. @return list<Collection> */
    private function spread(Collection $items, int $days): array
    {
        $out = array_map(fn () => collect(), range(1, $days)); // a separate collection per day
        $count = $items->count();
        foreach ($items->values() as $i => $item) {
            $out[intdiv($i * $days, max($count, 1))]->push($item);
        }

        return $out;
    }

    /** "Arrival · Negombo", "Kandy & Peradeniya", "Departure", "Day 4". @param Collection<int, Destination> $points */
    private function dayTitle(int $n, int $total, Collection $points): string
    {
        $places = $points->map(fn (Destination $point) => $point->city?->name ?? $point->name)->unique()->take(3)->implode(' & ');

        $title = match (true) {
            $n === 1 => 'Arrival'.($places !== '' ? " · {$places}" : ''),
            $n === $total && $total > 1 && $places === '' => 'Departure',
            $places !== '' => $places,
            default => "Day {$n}",
        };

        return mb_substr($title, 0, 150);
    }
}
