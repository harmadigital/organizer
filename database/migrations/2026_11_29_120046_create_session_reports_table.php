<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan acara: how one acara of the rangkaian went (attendance, what happened, notes) with
     * photos. Written by the core team in the evaluation phase; goes into the LPJ.
     */
    public function up(): void
    {
        Schema::create('session_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('event_session_id');
            $table->unsignedInteger('attendance')->nullable();
            $table->text('summary');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('event_session_id');

            $table->foreign(['event_session_id', 'event_id'])->references(['id', 'event_id'])->on('event_sessions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_reports');
    }
};
