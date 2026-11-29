<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money that came in (income) or went out (expense), recorded by the Bendahara. An expense
     * names the pos or rincian it was spent on; without one it is "di luar anggaran" and may
     * still name a division. Receipts are documents linked through document_links. Amounts are
     * whole rupiah.
     */
    public function up(): void
    {
        Schema::create('finance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('occurred_on');
            $table->string('description', 200);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('budget_item_id')->nullable();
            $table->unsignedBigInteger('division_id')->nullable();
            $table->string('party', 150)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'event_id']);
            $table->index(['event_id', 'kind', 'occurred_on']);

            $table->foreign(['budget_item_id', 'event_id'])->references(['id', 'event_id'])->on('budget_items')->restrictOnDelete();
            $table->foreign(['division_id', 'event_id'])->references(['id', 'event_id'])->on('divisions')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('finance_transactions');
    }
};
