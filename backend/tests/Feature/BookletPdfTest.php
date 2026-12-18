<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookletStatus;
use App\Filament\Resources\BookletResource\Pages\EditBooklet;
use App\Jobs\GenerateBookletPdf;
use App\Models\Booklet;
use App\Models\BookletTemplate;
use App\Models\User;
use App\Services\BookletPdf;
use App\Services\BookletPdfRenderer;
use App\Support\Permissions;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Journey booklets, Phase 3: the server PDF (made on the queue, stored privately, served only while up to date). */
final class BookletPdfTest extends TestCase
{
    use RefreshDatabase;

    /** URLs Chrome was asked to print. */
    private array $printed = [];

    private bool $chromeFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['booklets.pdf.enabled' => true]);
        Storage::fake('local');

        $this->app->instance(BookletPdfRenderer::class, new class($this) extends BookletPdfRenderer
        {
            public function __construct(private readonly BookletPdfTest $test) {}

            public function render(string $url): string
            {
                return $this->test->fakeChrome($url);
            }
        });
    }

    public function fakeChrome(string $url): string
    {
        $this->printed[] = $url;
        if ($this->chromeFails) {
            throw new RuntimeException("TimeoutError: waiting for function failed. Command: node browser.cjs '{\"url\":\"{$url}\"}'");
        }

        return '%PDF-1.7 fake '.count($this->printed);
    }

    private function sharedBooklet(array $attributes = []): Booklet
    {
        return Booklet::factory()->withDays()->create(['status' => BookletStatus::Shared, ...$attributes]);
    }

    private function api(Booklet $booklet, string $path = '', string $query = ''): TestResponse
    {
        return $this->getJson('/api/v1/booklets/'.$booklet->getRawOriginal('token').$path.$query);
    }

    public function test_sharing_makes_a_pdf_of_the_signed_print_page_and_the_api_links_it(): void
    {
        $booklet = Booklet::factory()->withDays()->create();
        $this->assertSame([], $this->printed, 'drafts get no automatic PDF');

        $booklet->update(['status' => BookletStatus::Shared]);
        $booklet->refresh();

        $this->assertCount(1, $this->printed);
        $this->assertStringStartsWith($booklet->publicUrl().'?expires=', $this->printed[0]);
        $this->assertStringEndsWith('&pdf=1', $this->printed[0]);
        $this->assertSame(1, $booklet->pdf_revision);
        $this->assertSame("booklets/{$booklet->id}/{$booklet->reference}-r1.pdf", $booklet->pdf_path);
        Storage::disk('local')->assertExists($booklet->pdf_path);

        $url = $this->api($booklet)->assertOk()->json('data.pdfUrl');
        $this->assertSame(route('booklets.pdf', ['token' => $booklet->getRawOriginal('token')]), $url);

        $download = $this->api($booklet, '/pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
        $this->assertStringContainsString("{$booklet->reference}-", (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('-r1.pdf', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $download->streamedContent());
    }

    public function test_a_change_makes_the_pdf_stale_until_the_next_revision_replaces_it(): void
    {
        $booklet = $this->sharedBooklet();
        $pdf = app(BookletPdf::class);
        $pdf->generate($booklet);
        $first = $booklet->refresh()->pdf_path;
        $this->assertTrue($pdf->isFresh($booklet));
        $this->assertFalse($pdf->generate($booklet), 'nothing changed, nothing printed');

        // A change that only reaches the page through a relation (no booklet save) still counts
        Queue::fake();
        $booklet->days()->first()->update(['title' => 'Sunrise at Sigiriya']);
        $booklet->refresh();
        $this->assertFalse($pdf->isFresh($booklet));
        $this->api($booklet)->assertOk()->assertJsonPath('data.pdfUrl', null);
        $this->api($booklet, '/pdf')->assertNotFound();
        Queue::assertPushed(GenerateBookletPdf::class, fn (GenerateBookletPdf $job) => $job->bookletId === $booklet->id && ! $job->force);

        // So does a template change (sign-off shown in the booklet)
        $pdf->generate($booklet);
        $booklet->refresh();
        $this->assertSame(2, $booklet->pdf_revision);
        Storage::disk('local')->assertMissing($first);
        BookletTemplate::current()->update(['sign_off' => 'With love, the team']);
        $this->assertFalse($pdf->isFresh($booklet->refresh()));
    }

    public function test_drafts_and_expired_links_have_no_public_pdf_but_previews_do(): void
    {
        $booklet = $this->sharedBooklet();
        app(BookletPdf::class)->generate($booklet);
        $booklet->refresh();

        $booklet->update(['expires_at' => now()->subDay()]);
        $this->api($booklet, '/pdf')->assertStatus(410);

        $booklet->update(['status' => BookletStatus::Draft, 'expires_at' => null]);
        $this->api($booklet, '/pdf')->assertNotFound();

        // the staff preview gets a signed download link
        $preview = $this->api($booklet, '', '?'.$booklet->previewQuery())->assertOk();
        $link = (string) $preview->json('data.pdfUrl');
        $this->assertStringContainsString('/pdf?expires=', $link);
        $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(str_replace('signature=', 'signature=x', $link))->assertNotFound();
    }

    public function test_chrome_errors_are_stored_without_the_token_and_pause_automatic_retries(): void
    {
        $booklet = $this->sharedBooklet();
        $token = $booklet->getRawOriginal('token');
        $this->chromeFails = true;

        try {
            app(BookletPdf::class)->generate($booklet);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($token, $e->getMessage());
            $this->assertStringNotContainsString('signature=', str_replace('signature=[hidden]', '', $e->getMessage()));
        }

        $booklet->refresh();
        $this->assertNotNull($booklet->pdf_error);
        $this->assertStringNotContainsString($token, $booklet->pdf_error);
        $this->assertNull($booklet->pdf_path);

        Queue::fake();
        BookletPdf::queue($booklet);
        Queue::assertNothingPushed();
        BookletPdf::queue($booklet, force: true);
        Queue::assertPushed(GenerateBookletPdf::class, 1);
    }

    public function test_admin_can_make_and_download_the_pdf_and_saving_queues_a_new_one(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $user->assignRole(Permissions::INQUIRY_MANAGER);
        $this->actingAs($user);

        $booklet = Booklet::factory()->withDays()->create();

        Livewire::test(EditBooklet::class, ['record' => $booklet->getRouteKey()])
            ->assertActionHidden('downloadPdf')
            ->callAction('makePdf')
            ->assertNotified();
        $this->assertSame(1, $booklet->refresh()->pdf_revision, 'drafts can be made on request');

        Livewire::test(EditBooklet::class, ['record' => $booklet->getRouteKey()])
            ->assertActionVisible('downloadPdf')
            ->callAction('downloadPdf')
            ->assertFileDownloaded("{$booklet->reference}-".Str::slug($booklet->title).'-r1.pdf');

        Queue::fake();
        $booklet->update(['status' => BookletStatus::Shared]);
        Queue::assertPushed(GenerateBookletPdf::class);
    }

    public function test_force_deleting_a_booklet_deletes_its_pdf(): void
    {
        $booklet = $this->sharedBooklet();
        app(BookletPdf::class)->generate($booklet);
        $path = $booklet->refresh()->pdf_path;
        Storage::disk('local')->assertExists($path);

        $booklet->forceDelete();
        Storage::disk('local')->assertMissing($path);
    }
}
