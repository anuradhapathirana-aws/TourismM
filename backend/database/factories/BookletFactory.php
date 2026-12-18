<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BookletSection;
use App\Enums\BookletStatus;
use App\Models\Booklet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booklet> */
final class BookletFactory extends Factory
{
    protected $model = Booklet::class;

    public function definition(): array
    {
        return [
            'title' => 'Your Sri Lanka Journey',
            'prepared_for' => fake()->name(),
            'travellers' => '2 adults',
            'pax' => 2,
            'start_date' => now()->addDays(60)->toDateString(),
            'sections' => BookletSection::values(),
            'status' => BookletStatus::Draft,
        ];
    }

    /** @param  list<string>  $titles */
    public function withDays(array $titles = ['Arrival', 'Kandy']): self
    {
        return $this->afterCreating(function (Booklet $booklet) use ($titles): void {
            foreach ($titles as $i => $title) {
                $booklet->days()->create(['day_number' => $i + 1, 'title' => $title]);
            }
        });
    }
}
