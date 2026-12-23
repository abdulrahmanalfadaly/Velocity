<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Follow-ups made in a task, and finishing a task that still has something open (23 Dec 2026):
 * it asks about each subtask and follow-up, nothing closes by itself, and one Undo puts it all back.
 */
class FinishAskTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 11 Nov 2026, 10:00 in Kuala Lumpur.
        config(['velocity.fixed_now' => '2026-11-11 10:00', 'velocity.study_log' => false]);
        $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
        $this->actingAs($this->user);
    }

    private function task(string $title, array $attrs = []): Task
    {
        return $this->user->tasks()->create($attrs + ['title' => $title, 'importance' => 3, 'urgency' => 3, 'est_hours' => 1]);
    }

    private function followUp(Task $of, string $title): Task
    {
        $this->post(route('follow-ups.store'), ['title' => $title, 'on' => '2026-11-12', 'task_id' => $of->id])->assertSessionHasNoErrors();

        return Task::where('title', $title)->sole();
    }

    public function test_a_follow_up_made_in_a_task_is_linked_to_it_and_never_ranked_or_counted_as_a_subtask(): void
    {
        $project = $this->user->projects()->create(['name' => 'Hiring']);
        $main = $this->task('Recruit a student', ['project_id' => $project->id]);
        $call = $this->followUp($main, 'Call Sara');

        $this->assertSame([$main->id, null, $project->id, Task::WAITING], [$call->follow_up_of_id, $call->parent_id, $call->project_id, $call->status]);
        $this->get(route('tasks.index', ['task' => $main->id]))->assertInertia(fn (Assert $p) => $p->count('tasks', 1)->where('tasks.0.subtaskCount.total', 0)
            ->where('selected.followUps.0.title', 'Call Sara')->where('selected.followUps.0.followUpOn', '2026-11-12')->count('selected.children', 0));
        $this->get(route('tasks.index', ['task' => $call->id]))->assertInertia(fn (Assert $p) => $p->where('selected.followUpOf.title', 'Recruit a student'));
        $this->get(route('home'))->assertInertia(fn (Assert $p) => $p->where('followUps.soon.0.of.id', $main->id));

        // Someone else's task can't be linked to.
        $theirs = User::factory()->create()->tasks()->create(['title' => 'X', 'importance' => 3, 'urgency' => 3, 'est_hours' => 1]);
        $this->post(route('follow-ups.store'), ['title' => 'No', 'on' => '2026-11-12', 'task_id' => $theirs->id])->assertNotFound();
    }

    public function test_finishing_asks_about_each_one_and_undo_puts_everything_back(): void
    {
        $main = $this->task('Recruit a student', ['repeat_unit' => 'week', 'repeat_every' => 1, 'due_at' => '2026-11-12 04:00']);
        $ad = $main->steps()->create(['title' => 'Post the ad', 'position' => 1]);
        $form = $main->steps()->create(['title' => 'Print the form', 'position' => 2]);
        $kid = $this->task('Interview', ['parent_id' => $main->id]);
        $room = $kid->steps()->create(['title' => 'Book a room', 'position' => 1]);
        $sara = $this->followUp($main, 'Call Sara');
        $hr = $this->followUp($main, 'Ask HR');

        // Nothing changes until it is answered; a row under another says so.
        $this->post(route('tasks.complete', $main))->assertSessionHas('finish.tasks.0.items', fn ($rows) => collect($rows)->map(fn ($r) => [$r['key'], $r['kind'], $r['under']])->all() === [
            ["s{$ad->id}", 'step', null], ["s{$form->id}", 'step', null], ["t{$kid->id}", 'subtask', null], ["s{$room->id}", 'step', "t{$kid->id}"],
            ["t{$sara->id}", 'followUp', null], ["t{$hr->id}", 'followUp', null],
        ] && ! isset($rows[0]['model']));
        $this->assertTrue($main->fresh()->isOpen());

        // "Post the ad" and "Call Sara" done, the rest kept: a kept light subtask becomes a task of its own, but not one of a kept subtask.
        $this->post(route('tasks.complete', $main), ['asked' => true, 'close' => ["s{$ad->id}", "t{$sara->id}", "s{$room->id}"]])
            ->assertSessionHas('toast', 'Done: “Recruit a student” and 2 more · 3 still open · next one Thu 19 Nov');
        $this->assertSame([Task::DONE, Task::DONE, Task::WAITING, Task::TODO], [$main->fresh()->status, $sara->fresh()->status, $hr->fresh()->status, $kid->fresh()->status]);
        $this->assertNotNull($ad->fresh()->done_at);
        $this->assertNull($room->fresh()->done_at);
        $this->assertSoftDeleted($form);
        $this->assertSame([Task::TODO, $main->id], [Task::where('title', 'Print the form')->sole()->status, Task::where('title', 'Print the form')->sole()->parent_id]);
        // The next copy starts with both subtasks.
        $this->assertSame(['Post the ad', 'Print the form'], $main->nextRepeat->steps->pluck('title')->all());

        $undo = session('undo');
        $this->assertSame('bulk-undo', $undo['action']);
        $this->post(route('tasks.bulk-undo'), $undo['data'])->assertSessionHasNoErrors();
        $this->assertSame([Task::TODO, Task::WAITING], [$main->fresh()->status, $sara->fresh()->status]);
        $this->assertSame([null, null], [$ad->fresh()->done_at, $form->fresh()->deleted_at]);
        $this->assertSame(0, Task::where('title', 'Print the form')->count());
        $this->assertSame(1, Task::where('title', 'Recruit a student')->count());
    }

    public function test_several_at_once_and_the_focus_timer_ask_too(): void
    {
        $a = $this->task('A');
        $b = $this->task('B', ['parent_id' => $a->id]);
        $c = $this->task('C');
        $f = $this->followUp($c, 'Chase C');

        // B is finished together with A, so only C's follow-up is asked about.
        $ids = [$a->id, $b->id, $c->id];
        $this->post(route('tasks.bulk'), ['ids' => $ids, 'action' => 'complete'])
            ->assertSessionHas('finish.tasks', fn ($t) => count($t) === 1 && $t[0]['id'] === $c->id && $t[0]['items'][0]['key'] === "t{$f->id}")
            ->assertSessionHas('finish.data', ['ids' => $ids, 'action' => 'complete']);
        $this->assertSame(4, $this->user->tasks()->open()->count());
        $this->post(route('tasks.bulk'), ['ids' => $ids, 'action' => 'complete', 'asked' => true])->assertSessionHas('toast', '3 tasks done · 1 still open');
        $this->post(route('tasks.bulk-undo'), session('undo')['data']);
        $this->assertSame(4, $this->user->tasks()->open()->count());

        $this->post(route('focus.start'), ['task_id' => $c->id]);
        $s = $this->user->focusSessions()->sole();
        $this->post(route('focus.done-task', $s))->assertSessionHas('finish.url', "/focus/{$s->id}/done-task");
        $this->assertNull($s->fresh()->ended_at);
        $this->post(route('focus.done-task', $s), ['asked' => true, 'close' => ["t{$f->id}"]]);
        $this->assertSame([Task::DONE, Task::DONE], [$c->fresh()->status, $f->fresh()->status]);
        $this->assertSame(0, $this->user->focusSessions()->whereNull('ended_at')->count());
    }
}
