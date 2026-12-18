<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SanitizesInput;
use Illuminate\Database\Eloquent\Model;

/** House defaults for new booklets (one row). Edited on Settings → Booklet template; copied into each new booklet. */
final class BookletTemplate extends Model
{
    use SanitizesInput;

    protected $fillable = ['welcome_note', 'good_to_know', 'terms', 'sign_off', 'valid_days', 'sections'];

    /** @var list<string> */
    protected array $plainText = ['sign_off'];

    /** @var list<string> */
    protected array $richText = ['welcome_note', 'good_to_know', 'terms'];

    protected function casts(): array
    {
        return ['valid_days' => 'integer', 'sections' => 'array'];
    }

    /** The single template row, created from config('booklets.defaults') the first time. */
    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? self::create(config('booklets.defaults'));
    }
}
