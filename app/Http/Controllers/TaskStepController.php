<?php

namespace App\Http\Controllers;

use App\Actions\TaskActions;
use App\Models\Task;
use App\Models\TaskStep;
use App\Support\Clock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Subtasks inside a task (stored as steps): not ranked until "Make it a task" makes one a real, ranked task. */
class TaskStepController extends Controller
{
    public function __construct(private readonly TaskActions $actions) {}

    public function store(Request $request, Task $task): RedirectResponse
    {
        $this->own($task, $request->user());
        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        $task->steps()->create($data + ['position' => (int) $task->steps()->max('position') + 1]);

        return back();
    }

    public function update(Request $request, TaskStep $step): RedirectResponse
    {
        $this->taskOf($step, $request);
        $data = $request->validate(['title' => ['sometimes', 'required', 'string', 'max:255'], 'done' => ['sometimes', 'boolean']]);
        if (array_key_exists('done', $data)) {
            $data['done_at'] = $data['done'] ? app(Clock::class)->now() : null;
            unset($data['done']);
        }
        $step->update($data);

        return back();
    }

    public function destroy(Request $request, TaskStep $step): RedirectResponse
    {
        $this->taskOf($step, $request);
        $step->delete();

        return back()->with('toast', "Removed subtask “{$step->title}”")->with('undo', $this->undo('restore-step', $step->id));
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $step = TaskStep::withTrashed()->findOrFail($id);
        $this->taskOf($step, $request);
        $step->restore();

        return back()->with('toast', "Subtask “{$step->title}” is back");
    }

    /** The step's task, if it is yours (a step of a deleted task is not found). */
    private function taskOf(TaskStep $step, Request $request): Task
    {
        abort_unless($step->task, 404);

        return $this->own($step->task, $request->user());
    }

    /** Turn a step into its own task: same project and due date, its own score and rank. */
    public function promote(Request $request, TaskStep $step): RedirectResponse
    {
        $user = $request->user();
        $this->taskOf($step, $request);
        $task = $this->actions->promote($step, $user);

        return back()->with('toast', "“{$task->title}” is now its own task")->with('undo', $this->undo('unpromote', $task->id));
    }
}
