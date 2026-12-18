<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookletPriceUnit;
use App\Enums\BookletStatus;
use App\Enums\DestinationStatus;
use App\Filament\Pages\BookletTemplateSettings;
use App\Filament\Resources\BookletResource\Pages\CreateBooklet;
use App\Filament\Resources\BookletResource\Pages\EditBooklet;
use App\Models\Activity;
use App\Models\Booklet;
use App\Models\BookletTemplate;
use App\Models\City;
use App\Models\Destination;
use App\Models\Inquiry;
use App\Models\Tour;
use App\Models\User;
use App\Services\BookletBuilder;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** Journey booklets (Phase 1): snapshot copy from a tour / a request, the editor, the template, access. */
final class BookletTest extends TestCase
{
    use RefreshDatabase;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = '/'.config('admin.path');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_booklet_from_a_tour_is_a_snapshot_personalised_for_the_inquiry(): void
    {
        $manager = $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        [$a, $b] = Destination::factory()->count(2)->create();
        $activity = Activity::factory()->create();
        $tour = Tour::factory()->withDays([[$b->id, $a->id], []], [[1, 2, 900], [3, 4, 700], [5, null, 600]])
            ->create(['inclusions' => ['Private car'], 'title' => '7 Days Island Tour']);
        $tour->days()->first()->activities()->attach($activity->id, ['sort_order' => 1]);
        $inquiry = Inquiry::factory()->create(['men' => 2, 'women' => 1, 'children' => 0, 'assigned_to' => $manager->id]);

        $booklet = app(BookletBuilder::class)->fromTour($tour, $inquiry);

        $this->assertMatchesRegularExpression('/^BK-\d{4}-\d{5}$/', $booklet->reference);
        $this->assertSame(48, strlen($booklet->getRawOriginal('token')));
        $this->assertSame(BookletStatus::Draft, $booklet->status);
        $this->assertSame('7 Days Island Tour', $booklet->title);
        $this->assertSame($inquiry->guest->name, $booklet->prepared_for);
        $this->assertSame($inquiry->guest_id, $booklet->guest_id);
        $this->assertSame(3, $booklet->pax);
        $this->assertSame($inquiry->arrival_date->toDateString(), $booklet->start_date->toDateString());
        $this->assertSame($manager->id, $booklet->consultant_id);
        $this->assertSame(['Private car'], $booklet->inclusions);
        $this->assertNotNull($booklet->welcome_note); // from the house template
        $this->assertSame(now()->addDays(14)->toDateString(), $booklet->valid_until->toDateString());

        // Days, places and activities copied in order
        $this->assertSame(['Day 1', 'Day 2'], $booklet->days->pluck('title')->all());
        $this->assertSame([$b->id, $a->id], $booklet->days[0]->destinations->pluck('id')->all());
        $this->assertSame([$activity->id], $booklet->days[0]->activities->pluck('id')->all());

        // 3 travellers → only the matching price row
        $this->assertCount(1, $booklet->prices);
        $this->assertSame('Per person · 3 travellers', $booklet->prices[0]->label);
        $this->assertSame(BookletPriceUnit::PerPerson, $booklet->prices[0]->unit);
        $this->assertEquals(700, $booklet->prices[0]->amount);

        // Logged on the inquiry timeline
        $this->assertStringContainsString("Booklet {$booklet->reference} created", (string) $inquiry->timeline()->value('body'));

        // Snapshot: editing the tour later does not change the booklet
        $tour->days()->first()->update(['title' => 'Changed']);
        $this->assertSame('Day 1', $booklet->days()->first()->title);
    }

    public function test_booklet_from_a_tour_without_a_guest_lists_the_whole_price_table(): void
    {
        $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        $tour = Tour::factory()->withDays([[]], [[1, 2, 900], [3, null, 650]])->create();

        $booklet = app(BookletBuilder::class)->fromTour($tour);

        $this->assertNull($booklet->inquiry_id);
        $this->assertSame(['Per person · 1–2 travellers', 'Per person · 3+ travellers'], $booklet->prices->pluck('label')->all());
    }

    public function test_booklet_from_the_guests_request_spreads_their_places_over_the_trip(): void
    {
        $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        $points = Destination::factory()->count(4)->create();
        $inquiry = Inquiry::factory()->create(['arrival_date' => '2027-01-10', 'departure_date' => '2027-01-14']); // 4 nights → 5 days
        $inquiry->destinations()->sync($points->values()->mapWithKeys(fn ($p, $i) => [$p->id => ['sort_order' => $i + 1]])->all());

        $booklet = app(BookletBuilder::class)->fromRequest($inquiry);

        $this->assertCount(5, $booklet->days);
        $this->assertStringStartsWith('Arrival', $booklet->days[0]->title);
        $this->assertSame('Departure', $booklet->days[4]->title);
        // 4 places over the 4 sightseeing days, in the guest's order; departure day free
        $this->assertSame($points->pluck('id')->all(), $booklet->days->flatMap(fn ($day) => $day->destinations->pluck('id'))->all());
        $this->assertCount(0, $booklet->days[4]->destinations);
        $this->assertSame('2027-01-14', $booklet->dateOfDay(5)?->toDateString());
    }

    public function test_create_page_validates_the_start_step_then_opens_the_editor(): void
    {
        $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        $tour = Tour::factory()->withDays([[], []])->create();

        Livewire::test(CreateBooklet::class)
            ->fillForm(['start' => 'tour', 'tour_id' => null])
            ->call('create')
            ->assertHasFormErrors(['tour_id' => 'required']);

        Livewire::test(CreateBooklet::class)
            ->fillForm(['start' => 'request', 'inquiry_id' => null])
            ->call('create')
            ->assertHasFormErrors(['inquiry_id' => 'required']);

        Livewire::test(CreateBooklet::class)
            ->fillForm(['start' => 'tour', 'tour_id' => $tour->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $this->assertSame(2, Booklet::firstOrFail()->days()->count());
    }

    public function test_create_page_is_prefilled_from_the_inquiry_button(): void
    {
        $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        $inquiry = Inquiry::factory()->create();

        $this->get("{$this->admin}/inquiries/{$inquiry->id}")->assertOk()->assertSee('Create booklet');

        Livewire::withQueryParams(['inquiry' => $inquiry->id])
            ->test(CreateBooklet::class)
            ->assertFormSet(['start' => 'request', 'inquiry_id' => $inquiry->id]);
    }

    public function test_editor_saves_days_and_prices_and_sharing_is_logged(): void
    {
        $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        $undo = Repeater::fake();
        $inquiry = Inquiry::factory()->create();
        $booklet = app(BookletBuilder::class)->blank($inquiry);
        [$a, $b] = Destination::factory()->count(2)->create();

        Livewire::test(EditBooklet::class, ['record' => $booklet->getRouteKey()])
            ->fillForm([
                'title' => 'AB',
                'days' => [],
                'prices' => [['label' => '', 'unit' => 'per_person', 'amount' => -5]],
            ])
            ->call('save')
            ->assertHasFormErrors(['title' => 'min', 'days', 'prices.0.label' => 'required', 'prices.0.amount']);

        Livewire::test(EditBooklet::class, ['record' => $booklet->getRouteKey()])
            ->fillForm([
                'title' => 'Honeymoon in <b>Sri Lanka</b>',
                'status' => 'shared',
                'days' => [
                    ['title' => 'Arrival', 'destination_ids' => [$b->id, $a->id], 'hotel' => 'Jetwing Lagoon'],
                    ['title' => 'Departure', 'destination_ids' => []],
                ],
                'prices' => [
                    ['label' => 'Per person · 2 travellers', 'unit' => 'per_person', 'amount' => 1200],
                    ['label' => 'Single room supplement', 'unit' => 'total', 'amount' => 150],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $booklet->refresh();
        $this->assertSame('Honeymoon in Sri Lanka', $booklet->title); // tags stripped
        $this->assertSame(['Arrival', 'Departure'], $booklet->days->pluck('title')->all());
        $this->assertSame([$b->id, $a->id], $booklet->days[0]->destinations->pluck('id')->all());
        $this->assertSame(['Per person · 2 travellers', 'Single room supplement'], $booklet->prices->pluck('label')->all());
        $this->assertSame(BookletStatus::Shared, $booklet->status);
        $this->assertNotNull($booklet->shared_at);
        $this->assertTrue($inquiry->timeline()->where('body', "Booklet {$booklet->reference} shared with the guest.")->exists());

        $undo();
    }

    public function test_template_defaults_are_used_by_new_booklets_only(): void
    {
        $this->actingAsRole(Permissions::SUPER_ADMIN);
        $old = app(BookletBuilder::class)->blank();

        Livewire::test(BookletTemplateSettings::class)
            ->fillForm(['valid_days' => 0])
            ->call('save')
            ->assertHasFormErrors(['valid_days']);

        Livewire::test(BookletTemplateSettings::class)
            ->fillForm(['valid_days' => 30, 'terms' => '<p>New terms</p><script>alert(1)</script>', 'sections' => ['itinerary', 'pricing']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('<p>New terms</p>', BookletTemplate::current()->terms); // purified
        $new = app(BookletBuilder::class)->blank();
        $this->assertSame(['itinerary', 'pricing'], $new->sections);
        $this->assertSame(now()->addDays(30)->toDateString(), $new->valid_until->toDateString());
        $this->assertNotSame('<p>New terms</p>', $old->fresh()->terms); // existing booklets unchanged
    }

    public function test_access_follows_the_roles(): void
    {
        $booklet = Booklet::factory()->withDays()->create();

        $this->actingAsRole(Permissions::CONTENT_EDITOR);
        $this->get("{$this->admin}/booklets")->assertForbidden();
        $this->get("{$this->admin}/booklet-template")->assertForbidden();

        $this->actingAsRole(Permissions::INQUIRY_MANAGER);
        $this->get("{$this->admin}/booklets")->assertOk()->assertSee($booklet->reference);
        $this->get("{$this->admin}/booklets/{$booklet->id}/edit")->assertOk()->assertSee($booklet->publicUrl());
        $this->get("{$this->admin}/booklet-template")->assertForbidden(); // owner-level setting

        $this->actingAsRole(Permissions::SUPER_ADMIN);
        $this->get("{$this->admin}/booklet-template")->assertOk();
    }

    public function test_token_is_never_serialised(): void
    {
        $booklet = Booklet::factory()->create();

        $this->assertArrayNotHasKey('token', $booklet->toArray());
        $this->assertStringEndsWith('/booklet/'.$booklet->getRawOriginal('token'), $booklet->publicUrl());
    }

    // ---- Phase 2: public API GET /booklets/{token} ----

    private function sharedBooklet(array $attributes = []): Booklet
    {
        return Booklet::factory()->create(['status' => BookletStatus::Shared, ...$attributes]);
    }

    private function api(Booklet $booklet, string $query = ''): TestResponse
    {
        return $this->getJson('/api/v1/booklets/'.$booklet->getRawOriginal('token').$query);
    }

    public function test_guest_api_returns_the_booklet_in_the_frontend_shape(): void
    {
        $kandy = City::factory()->create(['name' => 'Kandy']);
        $shown = Destination::factory()->create(['name' => 'Temple of the Tooth', 'status' => DestinationStatus::Published]);
        $hidden = Destination::factory()->create(['status' => DestinationStatus::Draft]);
        $booklet = $this->sharedBooklet(['start_date' => '2027-01-10', 'prepared_for' => 'Mr & Mrs Silva', 'sections' => ['itinerary', 'welcome']]);
        $booklet->prices()->create(['label' => 'Per person · 2 travellers', 'unit' => 'per_person', 'amount' => 1200, 'sort_order' => 1]);
        $days = [
            ['Arrival', $kandy->id, 'Earl’s Regency', 40],
            ['Kandy', $kandy->id, 'Earl’s Regency', 20],
            ['Ella', null, 'Ella Flower Garden', 140],
            ['Departure', null, null, 200],
        ];
        foreach ($days as $i => [$title, $city, $hotel, $km]) {
            $day = $booklet->days()->create(['day_number' => $i + 1, 'title' => $title, 'overnight_city_id' => $city, 'hotel' => $hotel, 'distance_km' => $km, 'meals' => ['breakfast']]);
            if ($i === 1) {
                $day->destinations()->sync([$shown->id => ['sort_order' => 1], $hidden->id => ['sort_order' => 2]]);
            }
        }

        $response = $this->api($booklet)->assertOk()
            ->assertJsonPath('data.reference', $booklet->reference)
            ->assertJsonPath('data.preparedFor', 'Mr & Mrs Silva')
            ->assertJsonPath('data.duration', '4 Days / 3 Nights')
            ->assertJsonPath('data.startDate', '2027-01-10')
            ->assertJsonPath('data.endDate', '2027-01-13')
            ->assertJsonPath('data.sections', ['welcome', 'itinerary']) // page order, not stored order
            ->assertJsonPath('data.itinerary.1.date', '2027-01-11')
            ->assertJsonPath('data.itinerary.1.meals', ['breakfast'])
            ->assertJsonCount(1, 'data.itinerary.1.destinations') // draft point hidden
            ->assertJsonPath('data.itinerary.1.destinations.0.name', 'Temple of the Tooth')
            ->assertJsonPath('data.stats.km', 400)
            ->assertJsonPath('data.stats.places', 1)
            ->assertJsonPath('data.stays.0.hotel', 'Earl’s Regency')
            ->assertJsonPath('data.stays.0.nights', 2) // consecutive nights merged
            ->assertJsonPath('data.stays.1.hotel', 'Ella Flower Garden')
            ->assertJsonCount(2, 'data.stays') // departure day: no night
            ->assertJsonPath('data.prices.0.amount', 1200)
            ->assertJsonPath('data.preview', false)
            ->assertJsonStructure(['data' => ['title', 'image', 'welcomeNote', 'signOff', 'highlights', 'currency', 'validUntil', 'goodToKnow', 'terms', 'pdfUrl',
                'itinerary' => [['day', 'date', 'title', 'details', 'overnight', 'hotel', 'activities', 'distanceKm', 'driveHours', 'image', 'destinations']]]])
            // nothing private leaks
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.id')
            ->assertJsonMissingPath('data.guestId')
            ->assertJsonMissingPath('data.inquiryId');

        // private: never cached by browsers/CDNs, never indexed
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertFalse($response->headers->has('ETag'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
    }

    public function test_guest_api_only_opens_shared_live_booklets(): void
    {
        $draft = Booklet::factory()->create();
        $this->api($draft)->assertNotFound();

        $expired = $this->sharedBooklet(['expires_at' => now()->subDay()]);
        $this->api($expired)->assertStatus(410);

        $deleted = $this->sharedBooklet();
        $deleted->delete();
        $this->api($deleted)->assertNotFound();

        $this->getJson('/api/v1/booklets/short')->assertNotFound();
        $this->getJson('/api/v1/booklets/'.str_repeat('a', 48))->assertNotFound();
        $this->postJson('/api/v1/booklets/'.$draft->getRawOriginal('token'))->assertStatus(405);
    }

    public function test_signed_admin_preview_opens_drafts_and_expired_links(): void
    {
        $draft = Booklet::factory()->withDays()->create(['expires_at' => now()->subDay()]);
        $query = '?'.parse_url($draft->previewUrl(), PHP_URL_QUERY);
        $this->assertStringStartsWith($draft->publicUrl().'?expires=', $draft->previewUrl());

        $this->api($draft, $query)->assertOk()->assertJsonPath('data.preview', true);

        // tampered or expired signatures are refused
        $this->api($draft, str_replace('signature=', 'signature=x', $query))->assertNotFound();
        $this->travel(2)->hours();
        $this->api($draft, $query)->assertNotFound();
    }

    public function test_guest_api_is_rate_limited(): void
    {
        $booklet = $this->sharedBooklet();
        for ($i = 0; $i < 20; $i++) {
            $this->api($booklet)->assertOk();
        }
        $this->api($booklet)->assertStatus(429);
    }
}
