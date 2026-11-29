<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The event budget (RAB): pos anggaran per division (null = Pengurus Inti), each optionally
     * split into rincian (parent_id, one level deep). A pos with rincian is worth the sum of its
     * rincian; otherwise its own amount. Amounts are whole rupiah. Kept by the Bendahara only.
     */
    public function up(): void
    {
        Schema::create('budget_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('division_id')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('title', 200);
            $table->decimal('quantity', 12, 2)->nullable();
            $table->string('unit', 30)->nullable();
            $table->unsignedBigInteger('unit_price')->nullable();
            $table->unsignedBigInteger('amount')->default(0);
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'event_id']);
            $table->index(['event_id', 'division_id']);

            $table->foreign(['division_id', 'event_id'])->references(['id', 'event_id'])->on('divisions')->restrictOnDelete();
            $table->foreign(['parent_id', 'event_id'])->references(['id', 'event_id'])->on('budget_items')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budget_items');
    }
};
