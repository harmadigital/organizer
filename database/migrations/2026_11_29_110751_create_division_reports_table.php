<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan seksi: after the acara, each top-level division writes one short report (what was
     * done, what got in the way, advice for next year) with photos. Written while the event is in
     * its evaluation phase; read on the Penutupan tab and in the LPJ.
     */
    public function up(): void
    {
        Schema::create('division_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('division_id');
            $table->text('summary');
            $table->text('obstacles')->nullable();
            $table->text('recommendations')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'division_id']);

            $table->foreign(['division_id', 'event_id'])->references(['id', 'event_id'])->on('divisions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('division_reports');
    }
};
