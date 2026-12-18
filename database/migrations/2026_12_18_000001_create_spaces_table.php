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
        Schema::create('spaces', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('capacity');
            $table->time('opening_time', 0);
            $table->time('closing_time', 0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz(6);
        });

        DB::statement('ALTER TABLE spaces ADD CONSTRAINT spaces_capacity_check CHECK (capacity > 0)');
        DB::statement('ALTER TABLE spaces ADD CONSTRAINT spaces_opening_before_closing_check CHECK (opening_time < closing_time)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('spaces');
    }
};
