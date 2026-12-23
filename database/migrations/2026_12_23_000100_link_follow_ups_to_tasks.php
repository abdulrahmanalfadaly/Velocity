<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * tasks.follow_up_of_id: the task a follow-up was made in ("New follow-up" in the task panel).
 * Not parent_id: a follow-up isn't a subtask, so it isn't counted as one or taken off the task's hours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('follow_up_of_id')->nullable()->constrained('tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('follow_up_of_id'));
    }
};
