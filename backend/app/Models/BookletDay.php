<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\InteractsWithImages;
use App\Models\Concerns\SanitizesInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;

/** One day of a booklet's itinerary: same shape as TourDay, but owned by (and edited in) the booklet. */
final class BookletDay extends Model implements HasMedia
{
    use InteractsWithImages, SanitizesInput;

    protected $fillable = [
        'booklet_id', 'day_number', 'title', 'description', 'overnight_city_id', 'hotel',
        'meals', 'distance_km', 'drive_hours',
    ];

    /** @var list<string> */
    protected array $plainText = ['title', 'description', 'hotel'];

    protected $touches = ['booklet'];

    protected function casts(): array
    {
        return [
            'day_number' => 'integer',
            'meals' => 'array',
            'distance_km' => 'integer',
            'drive_hours' => 'float',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile()->acceptsMimeTypes(self::IMAGE_MIMES);
    }

    public function booklet(): BelongsTo
    {
        return $this->belongsTo(Booklet::class);
    }

    public function overnightCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'overnight_city_id');
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function destinations(): BelongsToMany
    {
        return $this->belongsToMany(Destination::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }
}
