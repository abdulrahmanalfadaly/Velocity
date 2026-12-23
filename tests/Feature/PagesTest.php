<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStep;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Every screen and action works for the demo student, and nobody can touch someone else's data. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['velocity.fixed_now' => '2026-11-09 09:00', 'velocity.study_log' => true]);
        $this->seed(DemoSeeder::class);
        $this->user = User::where('email', DemoSeeder::EMAIL)->firstOrFail();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/home')->assertRedirect('/login');
        $this->get('/tasks')->assertRedirect('/login');
    }

    public function test_a_wrong_link_shows_velocitys_own_page_and_the_api_still_answers_in_json(): void
    {
        $this->actingAs($this->user);
        $this->get('/projects/999999')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 404));
        $this->get('/nowhere-at-all')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 404));
        $this->getJson('/api/v1/tasks/999999')->assertStatus(401)->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_a_task_with_open_subtasks_asks_before_it_is_done(): void
    {
        $this->actingAs($this->user);
        $parent = $this->user->tasks()->create(['title' => 'Report', 'importance' => 3, 'urgency' => 3, 'est_hours' => 1]);
        $this->user->tasks()->create(['title' => 'Intro', 'parent_id' => $parent->id, 'importance' => 3, 'urgency' => 3, 'est_hours' => 1]);

        $this->post(route('tasks.complete', $parent))->assertSessionMissing('toast')
            ->assertSessionHas('finish.url', "/tasks/{$parent->id}/complete")->assertSessionHas('finish.tasks.0.items.0.title', 'Intro');
        $this->assertNotSame('done', $parent->fresh()->status);
    }

    public function test_every_screen_renders_with_the_demo_data(): void
    {
        $this->actingAs($this->user);
        $fyp = Project::where('name', 'Final Year Project')->first();

        $this->get('/home')->assertInertia(fn (Assert $p) => $p->component('home')->where('top.0.title', 'Write Chapter 4 – Implementation')->where('top.0.score', 85.1)->has('habits', 5));
        $this->get('/tasks')->assertInertia(fn (Assert $p) => $p->component('tasks/index')->has('tasks', 15)->has('notReady', 2)->where('selected', null));
        $this->get("/projects/{$fyp->id}")->assertInertia(fn (Assert $p) => $p->component('projects/show')->where('project.name', 'Final Year Project')->has('milestones', 5));
        $this->get('/goals')->assertInertia(fn (Assert $p) => $p->component('goals/index')->has('goals', 3)->has('inbox', 2));
        // Weights live in Settings → Tasks in personal Velocity.
        $this->get('/weights')->assertRedirect(route('task-settings.edit'));
        $this->get(route('task-settings.edit'))->assertInertia(fn (Assert $p) => $p->component('settings/tasks')
            ->where('weights', ['I' => 42, 'U' => 23, 'D' => 23, 'P' => 12])->where('horizonDays', 7)->where('hoursPerDay', 4)->missing('ahp'));
        $this->get('/history')->assertInertia(fn (Assert $p) => $p->component('history/index')->has('weeks', 12));
        $this->getJson('/search?q=chap')->assertOk()->assertJsonPath('groups.0.label', 'Tasks');
    }

    public function test_notes_habits_people_and_the_planner_render_with_the_demo_data(): void
    {
        $this->actingAs($this->user);
        $lim = $this->user->people()->where('name', 'Dr. Lim Wei')->firstOrFail();

        $this->get('/planner')->assertInertia(fn (Assert $p) => $p->component('planner/index')->has('habitTimes')->has('personDates'));
        $this->get('/notes')->assertInertia(fn (Assert $p) => $p->component('notes/index')->has('notes', 6)->where('note', null));
        $this->get('/habits')->assertInertia(fn (Assert $p) => $p->component('habits/index')->has('habits', 5)->has('menu.routines', 1));
        $this->get('/habits?view=week')->assertInertia(fn (Assert $p) => $p->has('habits.0.days', 7));
        $this->get('/people')->assertInertia(fn (Assert $p) => $p->component('people/index')->has('people', 3)->has('menu.groups', 2));
        $this->get('/people?view=dates')->assertInertia(fn (Assert $p) => $p->where('upcoming.0.title', 'Sara’s birthday')->where('upcoming.0.days', 4));
        // Dr. Lim: a catch-up two days late; Sara: a birthday in 4 days.
        $this->get('/people?view=attention')->assertInertia(fn (Assert $p) => $p->has('people', 2)->where('people.0.name', 'Dr. Lim Wei'));
        $this->get("/people?person={$lim->id}")->assertInertia(fn (Assert $p) => $p->where('person.tasks.0.status', 'waiting')->where('person.projects.0.name', 'Final Year Project'));
        $this->get('/home')->assertInertia(fn (Assert $p) => $p->has('people.dates', 1)->has('people.catchUps', 1)->has('routines', 1)->has('notes.recent', 3));
        $this->get('/review')->assertInertia(fn (Assert $p) => $p->component('review/index')->has('report.days', 7)->where('report.kind', 'week'));
        $this->get('/review?view=month')->assertInertia(fn (Assert $p) => $p->where('report.kind', 'month'));
        $this->get('/review?view=weeks')->assertInertia(fn (Assert $p) => $p->has('weeks', 12));
        $this->get('/review?view=weekly')->assertInertia(fn (Assert $p) => $p->where('weekly.inbox', 2));
        $this->get('/search/all?q=chap')->assertInertia(fn (Assert $p) => $p->component('search/index')->where('groups.0.label', 'Tasks'));
    }

    public function test_the_inbox_is_a_chip_on_up_next_and_not_ready_has_its_own_tab(): void
    {
        $this->actingAs($this->user);

        $this->get('/tasks')->assertInertia(fn (Assert $p) => $p->where('view', 'upnext')->where('nav.counts.inbox', 2)->where('nav.counts.waiting', 2));
        $this->get('/tasks/inbox?task=5')->assertRedirect('/tasks?show=inbox&task=5');
        $this->get('/tasks?show=inbox')->assertInertia(fn (Assert $p) => $p->component('tasks/index')->where('view', 'upnext')->where('show', 'inbox')
            ->missing('templates')
            ->has('tasks', 15)
            ->where('tasks', fn ($tasks) => collect($tasks)->whereNull('project')->pluck('rank')->all() === [13, 15]));
        $this->get('/tasks/waiting')->assertInertia(fn (Assert $p) => $p->component('tasks/index')->where('view', 'waiting')
            ->has('notReady', 2)
            ->where('notReady', fn ($rows) => collect($rows)->pluck('kind')->sort()->values()->all() === ['later', 'waiting']));

        // "Ready now" puts a waiting task back into the ranking.
        $waiting = Task::where('title', 'Revise Chapter 3 after feedback')->first();
        $this->patch("/tasks/{$waiting->id}", ['status' => Task::TODO])->assertRedirect();
        $this->get('/tasks/waiting')->assertInertia(fn (Assert $p) => $p->has('notReady', 1)->where('nav.counts.upNext', 16));
    }

    public function test_the_task_panel_explains_the_top_task(): void
    {
        $task = Task::where('title', 'Write Chapter 4 – Implementation')->first();
        $this->actingAs($this->user)->get("/tasks?task={$task->id}")->assertInertia(fn (Assert $p) => $p
            ->where('selected.rank', 1)
            ->where('selected.below.title', 'Test plan for Assignment 2')
            ->where('selected.contrast', fn ($c) => str_starts_with($c, 'Above Test plan for Assignment 2 mainly because it is more important')));
    }

    public function test_quick_add_understands_dates_hours_and_projects(): void
    {
        $this->actingAs($this->user)->post('/tasks', ['text' => 'Ethics essay outline fri 3h #fyp', 'importance' => 4])->assertRedirect();
        $task = Task::where('title', 'Ethics essay outline')->firstOrFail();

        $this->assertSame(3.0, $task->est_hours);
        $this->assertSame('Final Year Project', $task->project->name);
        $this->assertSame('2026-11-13 23:59', $task->due_at->timezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i'));
    }

    public function test_quick_add_preview_shows_where_a_task_will_land(): void
    {
        $this->actingAs($this->user)->postJson('/tasks/preview', ['text' => 'Ethics essay outline fri 3h', 'importance' => 4, 'urgency' => 3])
            ->assertOk()->assertJsonPath('preview.rank', 6)->assertJsonPath('preview.score', 58.8);
    }

    public function test_completing_and_undoing_a_task(): void
    {
        $task = Task::where('title', 'Test plan for Assignment 2')->first();
        $task->steps()->update(['done_at' => now()]); // nothing open in it, so it doesn't ask
        $this->actingAs($this->user)->post("/tasks/{$task->id}/complete")->assertSessionHas('undo', ['action' => 'reopen', 'id' => $task->id, 'data' => ['undo' => true]]);
        $this->assertSame(Task::DONE, $task->fresh()->status);
        $this->assertSame(78.7, $task->fresh()->score_at_completion);

        $this->post("/tasks/{$task->id}/reopen");
        $this->assertSame(Task::TODO, $task->fresh()->status);
    }

    public function test_a_step_can_become_its_own_ranked_task(): void
    {
        $step = TaskStep::where('title', 'Weights section')->first();
        $this->actingAs($this->user)->post("/steps/{$step->id}/promote")->assertRedirect();
        $task = Task::where('title', 'Weights section')->firstOrFail();

        $this->assertSame('Write Chapter 4 – Implementation', $task->parent->title);
        $this->assertNull(TaskStep::find($step->id));
        $this->get('/tasks')->assertInertia(fn (Assert $p) => $p->has('tasks', 16));
        // Its parent's rows count it with the subtasks still unranked, as the panel does.
        $parent = Task::where('title', 'Write Chapter 4 – Implementation')->firstOrFail();
        $this->get('/tasks')->assertInertia(fn (Assert $p) => $p->where('tasks', fn ($tasks) => collect($tasks)->firstWhere('id', $parent->id)['subtaskCount']
            === ['done' => $parent->steps()->whereNotNull('done_at')->count() + $parent->children()->whereIn('status', Task::FINISHED)->count(),
                'total' => $parent->steps()->count() + $parent->children()->count()]));
        $this->assertSame(2, $parent->children()->count()); // the step just made a task, and the one it had
    }

    public function test_changing_weights_reranks(): void
    {
        $this->actingAs($this->user)->put('/weights', ['weights' => ['I' => 20, 'U' => 32, 'D' => 32, 'P' => 16]])->assertRedirect();
        $this->get('/tasks')->assertInertia(fn (Assert $p) => $p->where('tasks.0.title', 'Test plan for Assignment 2'));

        $this->delete('/weights');
        $this->get('/tasks')->assertInertia(fn (Assert $p) => $p->where('tasks.0.title', 'Write Chapter 4 – Implementation'));
    }

    public function test_weights_must_add_up_to_100(): void
    {
        $this->actingAs($this->user)->put('/weights', ['weights' => ['I' => 50, 'U' => 30, 'D' => 30, 'P' => 10]])->assertStatus(422);
    }

    public function test_nobody_can_see_or_change_someone_elses_tasks(): void
    {
        $other = User::factory()->create();
        $task = Task::where('user_id', $this->user->id)->first();
        $project = Project::where('user_id', $this->user->id)->first();

        $this->actingAs($other)->patch("/tasks/{$task->id}", ['title' => 'Hacked'])->assertNotFound();
        $this->post("/tasks/{$task->id}/complete")->assertNotFound();
        $this->delete("/tasks/{$task->id}")->assertNotFound();
        $this->get("/projects/{$project->id}")->assertNotFound();
        $this->get("/tasks?task={$task->id}")->assertInertia(fn (Assert $p) => $p->where('selected', null)->has('tasks', 0));
        $this->assertNotSame('Hacked', $task->fresh()->title);
    }
}
