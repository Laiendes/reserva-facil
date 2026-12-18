<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Required by the exclusion constraint below (equality on space_id inside a GiST index).
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('spaces')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6);
            $table->string('status', 20)->default('confirmed');
            $table->timestampTz('cancelled_at', 6)->nullable();
            $table->timestampsTz(6);
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_ends_after_starts_check CHECK (ends_at > starts_at)');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('confirmed', 'cancelled'))");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_cancelled_at_matches_status_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");

        // Two confirmed reservations of the same space can never overlap ([start, end) semantics).
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap_exclude EXCLUDE USING gist (space_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status = 'confirmed')");

        DB::statement('CREATE INDEX reservations_user_id_starts_at_id_index ON reservations (user_id, starts_at DESC, id DESC)');
        DB::statement('CREATE INDEX reservations_space_id_starts_at_index ON reservations (space_id, starts_at)');
        DB::statement('CREATE INDEX reservations_status_starts_at_index ON reservations (status, starts_at)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The btree_gist extension is intentionally kept: it is database-wide and may be used elsewhere.
        Schema::dropIfExists('reservations');
    }
};
