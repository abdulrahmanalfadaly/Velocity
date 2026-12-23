<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\PersonDate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Undo that puts back exactly what was there (when a task was finished, its goal, the removed weeks of an
 * event), a birthday snoozed past midnight, and old pages whose project was deleted since.
 */
class UndoAndStaleItemsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Kuala_Lumpur';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['velocity.timezone' => self::TZ, 'velocity.study_log' => false]);
        $this->at('2026-11-12 10:00'); // a Thursday
        $this->user = User::factory()->create(['timezone' => self::TZ]);
        $this->actingAs($this->user);
    }

    private function at(string $now): void
    {
        config(['velocity.fixed_now' => $now]);
    }

    private function task(array $data = []): Task
    {
        return $this->user->tasks()->create($data + ['title' => 'Essay', 'importance' => 3, 'urgency' => 3, 'est_hours' => 1, 'status' => 'todo']);
    }

    public function test_undoing_opened_again_keeps_the_day_a_task_was_finished_and_its_score(): void
    {
        $task = $this->task();
        $this->at('2026-11-02 09:00');
        $this->post(route('tasks.complete', $task));
        [$when, $score] = [$task->fresh()->completed_at, $task->fresh()->score_at_completion];

        $this->at('2026-11-12 10:00');
        $undo = $this->post(route('tasks.reopen', $task))->getSession()->get('undo');
        $this->assertNull($task->fresh()->completed_at);
        $this->post(route('tasks.complete', $task), $undo['data']);
        $this->assertEquals([$when, $score], [$task->fresh()->completed_at, $task->fresh()->score_at_completion]);

        // The same from the selection bar.
        $undo = $this->post(route('tasks.bulk'), ['ids' => [$task->id], 'action' => 'reopen'])->getSession()->get('undo');
        $this->post(route('tasks.bulk-undo'), $undo['data']);
        $this->assertEquals([$when, $score], [$task->fresh()->completed_at, $task->fresh()->score_at_completion]);

        // Finished again for real, later: today.
        $this->post(route('tasks.reopen', $task));
        $this->post(route('tasks.complete', $task));
        $this->assertSame('2026-11-12', $task->fresh()->completed_at->timezone(self::TZ)->toDateString());
    }

    public function test_moving_several_tasks_into_a_project_drops_their_own_goal_and_undo_brings_it_back(): void
    {
        $goal = $this->user->goals()->create(['title' => 'Graduate']);
        $project = $this->user->projects()->create(['name' => 'Report']);
        $task = $this->task(['goal_id' => $goal->id]);

        $undo = $this->post(route('tasks.bulk'), ['ids' => [$task->id], 'action' => 'move', 'project_id' => $project->id])->getSession()->get('undo');
        $this->assertEquals([$project->id, null], [$task->fresh()->project_id, $task->fresh()->goal_id]);
        $this->post(route('tasks.bulk-undo'), $undo['data'])->assertSessionHasNoErrors();
        $this->assertEquals([null, $goal->id], [$task->fresh()->project_id, $task->fresh()->goal_id]);
    }

    public function test_a_weekly_event_moved_to_another_weekday_keeps_its_removed_and_cancelled_weeks(): void
    {
        $form = ['title' => 'Lecture', 'date' => '2026-11-03', 'start_time' => '09:00', 'end_time' => '11:00', 'repeat_weekly' => true];
        $this->post(route('events.store'), $form);
        $event = Event::sole();
        $event->update(['skipped' => ['2026-11-10'], 'cancelled' => ['2026-11-17']]);

        // Tuesdays become Thursdays.
        $undo = $this->patch(route('events.update', $event), ['date' => '2026-11-05'] + $form)->getSession()->get('undo');
        $this->assertSame([['2026-11-12'], ['2026-11-19']], [$event->fresh()->skipped, $event->fresh()->cancelled]);
        $this->patch(route('events.update', $event), $undo['data'])->assertSessionHasNoErrors();
        $this->assertSame([['2026-11-10'], ['2026-11-17']], [$event->fresh()->skipped, $event->fresh()->cancelled]);

        // Another time on the same day changes neither.
        $this->patch(route('events.update', $event), ['start_time' => '10:00'] + $form);
        $this->assertSame(['2026-11-10'], $event->fresh()->skipped);
    }

    public function test_a_birthday_snoozed_until_tomorrow_comes_back_as_yesterdays(): void
    {
        $sara = $this->user->people()->create(['name' => 'Sara']);
        $date = $sara->dates()->create(['kind' => 'birthday', 'month' => 11, 'day' => 12, 'yearly' => true, 'reminders' => [['days' => 0, 'at' => '09:00']]]);
        $cards = fn () => $this->getJson(route('reminders.due'))->json('dates');
        $this->assertSame([0], array_column($cards(), 'days'));

        $this->post(route('person-dates.snooze', $date), ['for' => 'tomorrow']);
        $this->assertSame([], $cards());
        $this->at('2026-11-13 09:05');
        $this->assertSame([['2026-11-12', -1]], array_map(fn ($c) => [$c['date'], $c['days']], $cards()));

        // Closed: gone until next year.
        $this->postJson(route('reminders.seen'), ['dates' => [$date->id]]);
        $this->assertSame([], $cards());
        $this->at('2027-11-12 09:05');
        $this->assertSame([0], array_column($cards(), 'days'));

        // Never opened again for weeks: it doesn't come back as "in 340 days".
        PersonDate::whereKey($date->id)->update(['snoozed_until' => '2027-11-13 01:00:00']);
        $this->at('2027-12-20 09:05');
        $this->assertSame([], $cards());
    }

    public function test_old_pages_about_something_deleted_say_not_found(): void
    {
        $project = $this->user->projects()->create(['name' => 'Report']);
        $area = $this->user->areas()->create(['name' => 'Work']);
        $this->post(route('milestones.store', $project), ['title' => 'Draft']);
        $milestone = $project->milestones()->sole();
        $note = $this->user->notes()->create(['title' => 'Plan']);
        $project->delete();
        $area->delete();

        $this->patch(route('milestones.update', $milestone), ['done' => true])->assertNotFound();
        $this->delete(route('milestones.destroy', $milestone))->assertNotFound();
        $this->patch(route('notes.update', $note), ['project_id' => $project->id])->assertRedirect();
        $this->patch(route('notes.update', $note), ['area_id' => $area->id])->assertRedirect();
    }
}
