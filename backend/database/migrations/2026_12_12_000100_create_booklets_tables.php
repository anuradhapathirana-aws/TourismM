<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journey booklets: a personalised tour plan sent to a guest as a private link (+ PDF).
 * A booklet is a SNAPSHOT: days, places, prices and photos are copied from a Tour or an Inquiry when it is
 * created, so later tour edits never change a booklet a guest already has.
 *   Booklet 1─* BookletDay *─* Destination / Activity (ordered) · Booklet 1─* BookletPrice
 *   booklet_templates: one row with the house defaults (welcome letter, good to know, terms, sections).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booklet_templates', function (Blueprint $table): void {
            $table->id();
            $table->text('welcome_note')->nullable();          // rich HTML (purified)
            $table->text('good_to_know')->nullable();          // rich HTML
            $table->text('terms')->nullable();                 // rich HTML
            $table->string('sign_off', 150)->nullable();       // "Warm regards, the Lean Global team"
            $table->unsignedSmallInteger('valid_days')->default(14); // prices valid for N days after creation
            $table->json('sections')->nullable();              // default BookletSection values
            $table->timestamps();
        });

        Schema::create('booklets', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 20)->nullable()->unique(); // BK-2612-00042, set after insert
            $table->string('token', 64)->unique();                  // private guest link
            $table->foreignId('tour_id')->nullable()->constrained()->nullOnDelete();       // copied from (info only)
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('consultant_id')->nullable()->constrained('users')->nullOnDelete(); // signs the letter
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->string('subtitle', 200)->nullable();
            $table->string('prepared_for', 150)->nullable();   // "Mr & Mrs Silva"
            $table->string('travellers', 150)->nullable();     // "2 adults, 1 child (6)"
            $table->unsignedTinyInteger('pax')->nullable();    // head count, picks the price row
            $table->date('start_date')->nullable();            // day 1; each day's date is derived
            $table->text('welcome_note')->nullable();          // rich HTML
            $table->json('highlights')->nullable();
            $table->json('inclusions')->nullable();
            $table->json('exclusions')->nullable();
            $table->string('price_note', 300)->nullable();
            $table->date('valid_until')->nullable();
            $table->text('good_to_know')->nullable();          // rich HTML
            $table->text('terms')->nullable();                 // rich HTML
            $table->json('sections')->nullable();              // BookletSection values shown
            $table->string('status', 20)->default('draft');    // BookletStatus
            $table->timestamp('shared_at')->nullable();
            $table->timestamp('expires_at')->nullable();       // link stops working after this
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('booklet_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booklet_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('day_number');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->foreignId('overnight_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->string('hotel', 150)->nullable();
            $table->json('meals')->nullable();
            $table->unsignedSmallInteger('distance_km')->nullable();
            $table->decimal('drive_hours', 3, 1)->nullable();
            $table->timestamps();

            $table->index(['booklet_id', 'day_number']);
        });

        Schema::create('booklet_day_destination', function (Blueprint $table): void {
            $table->foreignId('booklet_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('destination_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->primary(['booklet_day_id', 'destination_id']);
            $table->index('destination_id');
        });

        Schema::create('activity_booklet_day', function (Blueprint $table): void {
            $table->foreignId('booklet_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->primary(['booklet_day_id', 'activity_id']);
            $table->index('activity_id');
        });

        Schema::create('booklet_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booklet_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120);                      // "Per person · 2 travellers · Car"
            $table->string('unit', 20)->default('per_person'); // BookletPriceUnit
            $table->decimal('amount', 10, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booklet_prices');
        Schema::dropIfExists('activity_booklet_day');
        Schema::dropIfExists('booklet_day_destination');
        Schema::dropIfExists('booklet_days');
        Schema::dropIfExists('booklets');
        Schema::dropIfExists('booklet_templates');
    }
};
