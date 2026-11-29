<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Draf notulen: minutes still being written, kept so nothing is lost when the writer leaves
     * the page. One per meeting, seen only by those who may write the minutes; publishing the
     * minutes (SaveMinutes) deletes it.
     */
    public function up(): void
    {
        Schema::create('meeting_minutes_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('meeting_id');
            $table->longText('body')->nullable();
            $table->json('decisions');
            $table->json('action_items');
            $table->unsignedInteger('based_on_version');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('meeting_id');

            $table->foreign(['meeting_id', 'event_id'])->references(['id', 'event_id'])->on('meetings')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_minutes_drafts');
    }
};
