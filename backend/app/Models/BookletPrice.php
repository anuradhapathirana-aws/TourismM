<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookletPriceUnit;
use App\Models\Concerns\SanitizesInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a booklet's price table: "Per person · 2 travellers · Car — USD 900 per person". */
final class BookletPrice extends Model
{
    use SanitizesInput;

    protected $fillable = ['booklet_id', 'label', 'unit', 'amount', 'sort_order'];

    /** @var list<string> */
    protected array $plainText = ['label'];

    protected $touches = ['booklet'];

    protected function casts(): array
    {
        return ['unit' => BookletPriceUnit::class, 'amount' => 'decimal:2', 'sort_order' => 'integer'];
    }

    public function booklet(): BelongsTo
    {
        return $this->belongsTo(Booklet::class);
    }
}
