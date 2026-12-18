<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: the server-made PDF of a booklet (Browsershot). One file per booklet on the private disk,
 * replaced on every new revision. pdf_hash = fingerprint of the content it was made from (stale when it differs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booklets', function (Blueprint $table): void {
            $table->string('pdf_path')->nullable()->after('last_viewed_at');
            $table->char('pdf_hash', 40)->nullable()->after('pdf_path');
            $table->unsignedSmallInteger('pdf_revision')->default(0)->after('pdf_hash');
            $table->timestamp('pdf_generated_at')->nullable()->after('pdf_revision');
            $table->string('pdf_error', 500)->nullable()->after('pdf_generated_at');
        });
    }

    public function down(): void
    {
        Schema::table('booklets', function (Blueprint $table): void {
            $table->dropColumn(['pdf_path', 'pdf_hash', 'pdf_revision', 'pdf_generated_at', 'pdf_error']);
        });
    }
};
