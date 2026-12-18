<?php

declare(strict_types=1);

namespace App\Support\Validation;

use App\Enums\BookletPriceUnit;
use App\Enums\BookletSection;
use App\Enums\BookletStatus;
use Illuminate\Validation\Rule;

/**
 * Journey booklet rules: the "start from" step, the booklet editor (cover, letter, days, prices, notes)
 * and the house template. Days reuse the tour day rules, so a booklet day is checked exactly like a tour day.
 */
final class BookletRules
{
    public const MAX_PRICE_ROWS = 15;

    public const START_TOUR = 'tour';

    public const START_REQUEST = 'request';

    public const START_BLANK = 'blank';

    public const STARTS = [
        self::START_TOUR => 'A tour package',
        self::START_REQUEST => 'The guest’s request',
        self::START_BLANK => 'Blank',
    ];

    /** "Create booklet" step: what to copy from. @return array<string, list<mixed>> */
    public static function start(): array
    {
        return [
            'start' => ['required', Rule::in(array_keys(self::STARTS))],
            'tour_id' => ['nullable', 'required_if:start,'.self::START_TOUR, 'integer', Rule::exists('tours', 'id')->whereNull('deleted_at')],
            'inquiry_id' => ['nullable', 'required_if:start,'.self::START_REQUEST, 'integer', Rule::exists('inquiries', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'subtitle' => CommonRules::plainText(200),
            'prepared_for' => CommonRules::plainText(150),
            'travellers' => CommonRules::plainText(150),
            'pax' => ['nullable', 'integer', 'between:1,'.TourRules::MAX_PAX],
            'start_date' => ['nullable', 'date'],
            'inquiry_id' => ['nullable', 'integer', Rule::exists('inquiries', 'id')->whereNull('deleted_at')],
            'consultant_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'welcome_note' => CommonRules::richText(10000),
            'highlights' => ['nullable', 'array', 'max:12'],
            'highlights.*' => ['string', 'max:'.TourRules::LIST_ITEM_MAX],
            'inclusions' => ['nullable', 'array', 'max:20'],
            'inclusions.*' => ['string', 'max:'.TourRules::LIST_ITEM_MAX],
            'exclusions' => ['nullable', 'array', 'max:20'],
            'exclusions.*' => ['string', 'max:'.TourRules::LIST_ITEM_MAX],
            'price_note' => CommonRules::plainText(300),
            'valid_until' => ['nullable', 'date'],
            'good_to_know' => CommonRules::richText(),
            'terms' => CommonRules::richText(),
            'sections' => ['nullable', 'array'],
            'sections.*' => [Rule::enum(BookletSection::class)],
            'status' => ['required', Rule::enum(BookletStatus::class)],
            'expires_at' => ['nullable', 'date'],
            'days' => ['required', 'array', 'min:1', 'max:'.TourRules::MAX_DAYS],
            'prices' => ['nullable', 'array', 'max:'.self::MAX_PRICE_ROWS],
        ];
    }

    /** One itinerary day: identical to a tour day. @return array<string, list<mixed>> */
    public static function dayRules(): array
    {
        return TourRules::dayRules();
    }

    /** One price line. @return array<string, list<mixed>> */
    public static function priceRules(): array
    {
        return [
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'unit' => ['required', Rule::enum(BookletPriceUnit::class)],
            'amount' => ['required', 'numeric', 'between:0,1000000'],
        ];
    }

    /** Settings → Booklet template. @return array<string, list<mixed>> */
    public static function template(): array
    {
        return [
            'welcome_note' => CommonRules::richText(10000),
            'good_to_know' => CommonRules::richText(),
            'terms' => CommonRules::richText(),
            'sign_off' => CommonRules::plainText(150),
            'valid_days' => ['required', 'integer', 'between:1,365'],
            'sections' => ['nullable', 'array'],
            'sections.*' => [Rule::enum(BookletSection::class)],
        ];
    }
}
