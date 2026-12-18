<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookletResource;

use App\Enums\BookletPriceUnit;
use App\Enums\BookletSection;
use App\Enums\BookletStatus;
use App\Enums\Meal;
use App\Filament\Resources\TourResource\TourForm;
use App\Filament\Support\AdminUi;
use App\Filament\Support\FormRules;
use App\Filament\Support\ImageFields;
use App\Models\Booklet;
use App\Models\Inquiry;
use App\Models\Tour;
use App\Models\User;
use App\Services\BookletPdf;
use App\Support\Validation\BookletRules;
use App\Support\Validation\TourRules;
use Carbon\Carbon;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Booklet forms.
 *  - start(): "Create booklet" step: copy from a tour package, the guest's request, or blank.
 *  - schema(): the editor. Tabs: Cover · Welcome letter · Itinerary · Pricing · Good to know & terms.
 *    Side panel: sharing (status, validity, guest link), pages shown, cover photo, at a glance.
 */
final class BookletForm
{
    private const RICH_TOOLBAR = ['bold', 'italic', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo'];

    /** @return list<Component> */
    public static function start(): array
    {
        $rules = BookletRules::start();

        return [
            Section::make('Start from')->schema([
                AdminUi::grid([
                    ToggleButtons::make('start')->hiddenLabel()
                        ->options(BookletRules::STARTS)
                        ->icons([BookletRules::START_TOUR => 'heroicon-m-map', BookletRules::START_REQUEST => 'heroicon-m-inbox-arrow-down', BookletRules::START_BLANK => 'heroicon-m-document'])
                        ->default(BookletRules::START_TOUR)
                        ->inline()->required()->live()
                        ->rules($rules['start'])->span('full'),
                    self::inquirySelect()
                        ->required(fn (Get $get) => $get('start') === BookletRules::START_REQUEST)
                        ->tip('The guest’s name, travellers and arrival date are filled in from this inquiry. Optional for a tour package or a blank booklet.')
                        ->rules($rules['inquiry_id'])
                        ->validationMessages(['required_if' => 'Pick the inquiry whose request this booklet is built from.'])
                        ->span('lg'),
                    Select::make('tour_id')->label('Tour package')
                        ->options(fn () => Tour::query()->ordered()->pluck('title', 'id')->all())
                        ->searchable()
                        ->visible(fn (Get $get) => $get('start') === BookletRules::START_TOUR)
                        ->required(fn (Get $get) => $get('start') === BookletRules::START_TOUR)
                        ->tip('Days, places, activities, prices and photos are copied. Later changes to the tour do not change this booklet.')
                        ->rules($rules['tour_id'])
                        ->validationMessages(['required_if' => 'Pick the tour package to copy.'])
                        ->span('lg'),
                ]),
            ]),
        ];
    }

    public static function schema(): array
    {
        $rules = fn (?Model $record, Get $get): array => BookletRules::rules();

        return [
            Group::make()->columnSpan(['lg' => 3])->schema([
                Tabs::make('Booklet')->persistTabInQueryString()->tabs([
                    Tabs\Tab::make('Cover')->icon('heroicon-m-book-open')->schema([self::cover($rules)]),
                    Tabs\Tab::make('Welcome letter')->icon('heroicon-m-envelope-open')->schema([
                        RichEditor::make('welcome_note')->hiddenLabel()->toolbarButtons(self::RICH_TOOLBAR)->maxLength(10000)
                            ->rules(FormRules::for($rules, 'welcome_note')),
                    ]),
                    Tabs\Tab::make('Itinerary')->icon('heroicon-m-map')
                        ->badge(fn (Get $get) => count($get('days') ?? []) ?: null)
                        ->schema([self::itinerary($rules)]),
                    Tabs\Tab::make('Pricing')->icon('heroicon-m-currency-dollar')->schema(self::pricing($rules)),
                    Tabs\Tab::make('Good to know & terms')->icon('heroicon-m-information-circle')->schema([
                        AdminUi::grid([
                            RichEditor::make('good_to_know')->label('Good to know')->toolbarButtons(self::RICH_TOOLBAR)->maxLength(20000)
                                ->tip('Visa, packing, money, weather. Filled from the booklet template; edit it for this guest if needed.')
                                ->rules(FormRules::for($rules, 'good_to_know'))->span('lg'),
                            RichEditor::make('terms')->label('Terms & payment')->toolbarButtons(self::RICH_TOOLBAR)->maxLength(20000)
                                ->rules(FormRules::for($rules, 'terms'))->span('lg'),
                        ]),
                    ]),
                ]),
            ]),

            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make('Sharing')->schema([
                    ToggleButtons::make('status')->options(BookletStatus::class)->default(BookletStatus::Draft)
                        ->inline()->required()
                        ->tip('Draft: only staff can see it. Shared: the guest link works.')
                        ->rules(FormRules::for($rules, 'status')),
                    Placeholder::make('guest_link')->label('Guest link')
                        ->content(fn (?Booklet $record) => $record
                            ? new HtmlString('<a href="'.e($record->publicUrl()).'" target="_blank" rel="noopener" class="lg-booklet-link">'.e($record->publicUrl()).'</a>')
                            : '—'),
                    Placeholder::make('views')->label('Opened by the guest')
                        ->content(fn (?Booklet $record) => $record?->view_count
                            ? $record->view_count.'× · last '.$record->last_viewed_at?->diffForHumans()
                            : 'Not yet'),
                    Placeholder::make('pdf_status')->label('PDF')
                        ->visible(fn (?Booklet $record) => $record !== null && BookletPdf::enabled())
                        ->content(fn (Booklet $record) => self::pdfStatus($record)),
                    DatePicker::make('valid_until')->label('Prices valid until')
                        ->rules(FormRules::for($rules, 'valid_until')),
                    DatePicker::make('expires_at')->label('Link expires')
                        ->tip('Optional. After this date the guest link stops working.')
                        ->rules(FormRules::for($rules, 'expires_at')),
                ]),
                Section::make('Pages in this booklet')->schema([
                    CheckboxList::make('sections')->hiddenLabel()->options(BookletSection::class)
                        ->tip('The cover is always shown. Defaults come from Settings → Booklet template.')
                        ->rules(FormRules::for($rules, 'sections'))
                        ->nestedRecursiveRules(BookletRules::rules()['sections.*']),
                ]),
                Section::make('At a glance')->schema([
                    Placeholder::make('glance_duration')->label('Duration')
                        ->content(fn (Get $get) => Tour::durationLabel(count($get('days') ?? [])) ?: 'Add itinerary days'),
                    Placeholder::make('glance_dates')->label('Dates')
                        ->content(fn (Get $get) => self::dateRange($get('start_date'), count($get('days') ?? []))),
                    Placeholder::make('glance_points')->label('Places')
                        ->content(fn (Get $get) => (string) TourForm::points($get('days') ?? [])->count()),
                ]),
                Section::make('Cover photo')->schema([
                    ImageFields::single('cover', 'Cover photo')->hiddenLabel(),
                ]),
            ]),
        ];
    }

    private static function pdfStatus(Booklet $record): string
    {
        if (app(BookletPdf::class)->isFresh($record)) {
            return "Ready · revision {$record->pdf_revision} · ".$record->pdf_generated_at?->diffForHumans();
        }
        if ($record->pdf_error) {
            return 'Could not be made: '.$record->pdf_error;
        }

        return $record->status === BookletStatus::Shared
            ? 'Updating… (about a minute after a save)'
            : 'Made automatically when the booklet is shared';
    }

    private static function cover(\Closure $rules): Grid
    {
        return AdminUi::grid([
            TextInput::make('title')->required()->minLength(3)->maxLength(150)
                ->placeholder('Your Sri Lanka Journey')
                ->rules(FormRules::for($rules, 'title'))->span('lg'),
            TextInput::make('prepared_for')->label('Prepared for')->maxLength(150)
                ->placeholder('Mr & Mrs Silva')
                ->rules(FormRules::for($rules, 'prepared_for'))->span('md'),
            TextInput::make('subtitle')->maxLength(200)
                ->placeholder('Ancient kingdoms, tea country and the south coast')
                ->rules(FormRules::for($rules, 'subtitle'))->span('xl'),
            DatePicker::make('start_date')->label('Day 1 date')->live(onBlur: true)
                ->tip('Each day’s date is worked out from this one.')
                ->rules(FormRules::for($rules, 'start_date'))->span('sm'),
            TextInput::make('travellers')->maxLength(150)
                ->placeholder('2 adults, 1 child (6)')
                ->rules(FormRules::for($rules, 'travellers'))->span('md'),
            TextInput::make('pax')->label('Guests')->integer()->minValue(1)->maxValue(TourRules::MAX_PAX)
                ->tip('Total number of travellers.')
                ->rules(FormRules::for($rules, 'pax'))->span('xs'),
            self::inquirySelect()
                ->tip('Links the booklet to the guest’s inquiry. Sharing it adds a line to the inquiry timeline.')
                ->rules(FormRules::for($rules, 'inquiry_id'))->span('md'),
            Select::make('consultant_id')->label('Consultant')
                ->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->tip('Signs the welcome letter and is shown as the guest’s contact.')
                ->rules(FormRules::for($rules, 'consultant_id'))->span('sm'),
            TagsInput::make('highlights')->placeholder('Type a highlight and press Enter')->reorderable()
                ->tip('Up to 12 short highlights shown on the “at a glance” page.')
                ->rules(FormRules::for($rules, 'highlights'))
                ->nestedRecursiveRules(BookletRules::rules()['highlights.*'])
                ->span('full'),
        ]);
    }

    private static function itinerary(\Closure $rules): Repeater
    {
        $day = BookletRules::dayRules();

        return Repeater::make('days')
            ->hiddenLabel()
            ->relationship('days')
            ->orderColumn('day_number')
            ->required()
            ->minItems(1)
            ->maxItems(TourRules::MAX_DAYS)
            ->defaultItems(1)
            ->collapsible()
            ->cloneable()
            ->addActionLabel('Add day')
            ->itemLabel(fn (array $state): string => filled($state['title'] ?? null) ? $state['title'] : 'New day')
            ->extraAttributes(['class' => 'lg-itinerary'])
            ->rules(FormRules::for($rules, 'days'))
            ->validationMessages(['min' => 'Add at least one itinerary day.', 'required' => 'Add at least one itinerary day.'])
            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => [
                ...$data,
                'destination_ids' => DB::table('booklet_day_destination')
                    ->where('booklet_day_id', $data['id'])->orderBy('sort_order')->pluck('destination_id')->all(),
                'activity_ids' => DB::table('activity_booklet_day')
                    ->where('booklet_day_id', $data['id'])->orderBy('sort_order')->pluck('activity_id')->all(),
            ])
            ->schema([
                AdminUi::grid([
                    TextInput::make('title')->label('Day title')->required()->minLength(2)->maxLength(150)
                        ->placeholder('Kandy → Nuwara Eliya')->live(onBlur: true)
                        ->rules($day['title'])->span('lg'),
                    Select::make('overnight_city_id')->label('Overnight in')
                        ->relationship('overnightCity', 'name', fn (Builder $query) => $query->orderBy('name'))
                        ->searchable()->preload()
                        ->rules($day['overnight_city_id'])->span('sm'),
                    TextInput::make('hotel')->placeholder('Jetwing Lake, Deluxe room')->maxLength(150)
                        ->tip('The guest’s actual hotel (and room type) for this night.')
                        ->rules($day['hotel'])->span('sm'),
                    TourForm::pointsSelect($day)->span('xl'),
                    TextInput::make('distance_km')->label('Drive km')->integer()->minValue(0)->maxValue(1000)
                        ->rules($day['distance_km'])->span('xs'),
                    TextInput::make('drive_hours')->label('Drive hours')->numeric()->step(0.5)->minValue(0)->maxValue(24)
                        ->rules($day['drive_hours'])->span('xs'),
                    Textarea::make('description')->label('What happens today')->rows(3)->maxLength(2000)
                        ->rules($day['description'])->span('lg'),
                    ImageFields::single('image', 'Day photo')->span('md'),
                    ToggleButtons::make('meals')->label('Meals included')->options(Meal::class)->multiple()->inline()
                        ->rules($day['meals'])->nestedRecursiveRules($day['meals.*'])->span('lg'),
                    TourForm::activitiesSelect($day)->span('lg'),
                ]),
            ]);
    }

    private static function pricing(\Closure $rules): array
    {
        $price = BookletRules::priceRules();
        $currency = config('tours.currency');

        return [
            Repeater::make('prices')
                ->label('Price lines')
                ->relationship('prices')
                ->orderColumn('sort_order')
                ->collapsible(false)
                ->maxItems(BookletRules::MAX_PRICE_ROWS)
                ->defaultItems(0)
                ->addActionLabel('Add price line')
                ->tip("Amounts in {$currency}. Copied from the tour for this group size; add lines for supplements, e.g. “Single room supplement”.")
                ->rules(FormRules::for($rules, 'prices'))
                ->schema([
                    AdminUi::grid([
                        TextInput::make('label')->required()->minLength(2)->maxLength(120)
                            ->placeholder('Per person · 2 travellers · Car')
                            ->rules($price['label'])->span('lg'),
                        ToggleButtons::make('unit')->options(BookletPriceUnit::class)->default(BookletPriceUnit::PerPerson)
                            ->inline()->required()
                            ->rules($price['unit'])->span('sm'),
                        TextInput::make('amount')->prefix($currency)->numeric()->required()->minValue(0)->maxValue(1000000)
                            ->rules($price['amount'])->span('sm'),
                    ]),
                ]),
            AdminUi::grid([
                Textarea::make('price_note')->label('Price note')->rows(2)->maxLength(300)
                    ->placeholder('Based on 2 adults sharing a double room. Flights not included.')
                    ->rules(FormRules::for($rules, 'price_note'))->span('full'),
                TagsInput::make('inclusions')->label('Included')->placeholder('e.g. Private A/C vehicle, then Enter')->reorderable()
                    ->rules(FormRules::for($rules, 'inclusions'))->nestedRecursiveRules(BookletRules::rules()['inclusions.*'])
                    ->span('lg'),
                TagsInput::make('exclusions')->label('Not included')->placeholder('e.g. International flights, then Enter')->reorderable()
                    ->rules(FormRules::for($rules, 'exclusions'))->nestedRecursiveRules(BookletRules::rules()['exclusions.*'])
                    ->span('lg'),
            ]),
        ];
    }

    /** Inquiry picker: search by reference or guest name; label "LG-2611-00042 · Jane Smith". */
    private static function inquirySelect(): Select
    {
        $label = fn (Inquiry $inquiry): string => $inquiry->reference.' · '.($inquiry->guest?->name ?? '—');

        return Select::make('inquiry_id')->label('Inquiry')
            ->searchable()
            ->live()
            ->getSearchResultsUsing(fn (string $search): array => Inquiry::query()
                ->with('guest:id,name')
                ->where(fn (Builder $query) => $query
                    ->where('reference', 'like', "%{$search}%")
                    ->orWhereHas('guest', fn (Builder $guest) => $guest->where('name', 'like', "%{$search}%")))
                ->latest('id')
                ->limit(30)
                ->get()
                ->mapWithKeys(fn (Inquiry $inquiry) => [$inquiry->id => $label($inquiry)])
                ->all())
            ->getOptionLabelUsing(fn ($value): ?string => ($inquiry = Inquiry::withTrashed()->with('guest:id,name')->find($value)) ? $label($inquiry) : null);
    }

    /** "Tue 14 Jan – Sun 26 Jan 2027" */
    public static function dateRange(mixed $start, int $days): string
    {
        if (blank($start) || $days < 1) {
            return 'Set the day 1 date';
        }
        $from = Carbon::parse($start);
        $to = $from->copy()->addDays($days - 1);

        return $from->format('D j M').' – '.$to->format('D j M Y');
    }
}
