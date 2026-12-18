<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * tasks.est_guess: the hours guessed before "Hours left?" after focus changed them, so the next
 * repeat starts from the guess (a weekly 3 h report doesn't come back as 0.5 h). Null = est_hours is the guess.
 * focus_sessions.seen_at: when Velocity was last open while the timer ran, so a timer left running
 * while it was closed (or the laptop slept) can stop where it was left, not hours later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->decimal('est_guess', 6, 2)->nullable()->after('est_hours');
        });
        Schema::table('focus_sessions', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable()->after('paused_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('est_guess'));
        Schema::table('focus_sessions', fn (Blueprint $table) => $table->dropColumn('seen_at'));
    }
};
