<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rangkaian acara: the dated parts of one event, for example Rabu Abu, Kamis Putih, Jumat
     * Agung and Minggu Paskah within "Paskah 2027". The event's own starts_on and ends_on stay
     * as the first and last day of its acara.
     *
     * Dates and times are wall-clock values in the organization's timezone, like meetings.
     * ends_on equals starts_on for a one-day acara. Every existing event gets one acara named
     * after it, covering its current dates.
     */
    public function up(): void
    {
        Schema::create('event_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->string('location', 200)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['id', 'event_id']);
            $table->index(['event_id', 'starts_on']);
        });

        $now = now();

        DB::table('events')->orderBy('id')->select(['id', 'name', 'starts_on', 'ends_on'])->each(function (object $event) use ($now): void {
            DB::table('event_sessions')->insert([
                'event_id' => $event->id,
                'title' => mb_substr($event->name, 0, 150),
                'starts_on' => $event->starts_on,
                'ends_on' => $event->ends_on,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_sessions');
    }
};
