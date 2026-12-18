<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookletSection;
use App\Enums\BookletStatus;
use App\Models\Concerns\InteractsWithImages;
use App\Models\Concerns\SanitizesInput;
use App\Services\BookletPdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

/**
 * A personalised journey plan for one guest, opened through a private link (Phase 2) and downloadable as PDF (Phase 3).
 * Content is copied from a Tour or an Inquiry when created (App\Services\BookletBuilder), then edited freely.
 *
 * Side effects:
 *  - creating: random private token; created: reference BK-YYMM-#####
 *  - inquiry_id set/changed: guest_id follows the inquiry's guest
 *  - status → shared sets shared_at (first time), writes a line on the linked inquiry's timeline and queues the PDF
 *  - force-deleted: its PDF file is deleted
 */
final class Booklet extends Model implements HasMedia
{
    use HasFactory, InteractsWithImages, SanitizesInput, SoftDeletes;

    protected $fillable = [
        'tour_id', 'inquiry_id', 'guest_id', 'consultant_id', 'created_by',
        'title', 'subtitle', 'prepared_for', 'travellers', 'pax', 'start_date',
        'welcome_note', 'highlights', 'inclusions', 'exclusions', 'price_note', 'valid_until',
        'good_to_know', 'terms', 'sections', 'status', 'expires_at',
    ];

    /** @var list<string> */
    protected array $plainText = ['title', 'subtitle', 'prepared_for', 'travellers', 'price_note'];

    /** @var list<string> */
    protected array $plainTextLists = ['highlights', 'inclusions', 'exclusions'];

    /** @var list<string> */
    protected array $richText = ['welcome_note', 'good_to_know', 'terms'];

    protected $attributes = ['status' => 'draft'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'status' => BookletStatus::class,
            'pax' => 'integer',
            'start_date' => 'date',
            'valid_until' => 'date',
            'highlights' => 'array',
            'inclusions' => 'array',
            'exclusions' => 'array',
            'sections' => 'array',
            'shared_at' => 'datetime',
            'expires_at' => 'datetime',
            'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
            'view_count' => 'integer',
            'pdf_revision' => 'integer',
            'pdf_generated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (Booklet $booklet): void {
            $booklet->token ??= self::newToken();
            $booklet->created_by ??= auth()->id();
        });

        self::created(function (Booklet $booklet): void {
            $booklet->forceFill(['reference' => sprintf('BK-%s-%05d', $booklet->created_at->format('ym'), $booklet->id)])->saveQuietly();
        });

        self::saving(function (Booklet $booklet): void {
            // The guest always follows the linked inquiry (set or changed in the editor)
            if ($booklet->isDirty('inquiry_id') && $booklet->inquiry_id !== null) {
                $booklet->guest_id = Inquiry::withTrashed()->whereKey($booklet->inquiry_id)->value('guest_id');
            }
            if ($booklet->status === BookletStatus::Shared && $booklet->shared_at === null) {
                $booklet->shared_at = now();
            }
        });

        self::updated(function (Booklet $booklet): void {
            if ($booklet->wasChanged('status') && $booklet->status === BookletStatus::Shared) {
                $booklet->inquiry?->timeline()->create([
                    'user_id' => auth()->id(),
                    'body' => "Booklet {$booklet->reference} shared with the guest.",
                ]);
                BookletPdf::queue($booklet);
            }
        });

        self::forceDeleted(function (Booklet $booklet): void {
            app(BookletPdf::class)->deleteFile($booklet);
        });
    }

    public static function newToken(): string
    {
        return Str::random((int) config('booklets.token_length', 48));
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(self::IMAGE_MIMES);
    }

    // ---- relations ----

    public function days(): HasMany
    {
        return $this->hasMany(BookletDay::class)->orderBy('day_number');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(BookletPrice::class)->orderBy('sort_order');
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class)->withTrashed();
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class)->withTrashed();
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class)->withTrashed();
    }

    public function consultant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consultant_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ---- derived values ----

    public function publicUrl(): string
    {
        return config('booklets.public_url').'/'.$this->token;
    }

    /**
     * Staff preview of the website page, also for drafts: the guest link plus a short-lived signature that the
     * website forwards to GET /api/v1/booklets/{token} (checked with hasValidRelativeSignature(): host-independent, works behind proxies).
     */
    public function previewUrl(?int $minutes = null): string
    {
        return $this->publicUrl().'?'.$this->previewQuery($minutes);
    }

    /** "expires=…&signature=…" of a signed preview of GET /api/v1/booklets/{token}. */
    public function previewQuery(?int $minutes = null): string
    {
        $minutes ??= (int) config('booklets.preview_minutes', 60);
        $signed = URL::temporarySignedRoute('booklets.show', now()->addMinutes($minutes), ['token' => $this->token], absolute: false);

        return (string) parse_url($signed, PHP_URL_QUERY);
    }

    public function hasSection(BookletSection $section): bool
    {
        return in_array($section->value, $this->sections ?? [], true);
    }

    /** Date of day N (1-based), when the start date is known. */
    public function dateOfDay(int $dayNumber): ?CarbonInterface
    {
        return $this->start_date?->copy()->addDays($dayNumber - 1);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
