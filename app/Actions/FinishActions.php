<?php

namespace App\Actions;

use App\Models\Task;
use App\Models\User;
use App\Services\RankingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finishing a task that still has open subtasks or follow-ups: nothing closes by itself, the
 * window (finish-ask.tsx) asks about each one. A row's key is "t12" for a task and "s5" for a
 * light subtask; "under" is the row it hangs from, when that isn't the finished task itself.
 */
class FinishActions
{
    public function __construct(private readonly RankingService $ranking, private readonly TaskActions $tasks) {}

    /** What the window sends back. */
    public static function rules(): array
    {
        return ['asked' => ['sometimes', 'boolean'], 'close' => ['sometimes', 'array', 'max:1000'], 'close.*' => ['string', 'regex:/^[st]\d+$/']];
    }

    /** What the window shows, sent back to $url with $data; null when nothing is open (or in FYP mode). */
    public function ask(Collection $tasks, User $user, string $url, array $data = []): ?array
    {
        $open = array_map(
            fn ($t) => ['items' => array_map(fn ($row) => array_diff_key($row, ['model' => 1]), $t['items'])] + $t,
            $this->open($tasks, $user),
        );

        return $open ? ['id' => (string) Str::uuid(), 'url' => $url, 'data' => $data ?: null, 'tasks' => $open] : null;
    }

    /**
     * Finishes the tasks and the rows picked in $close; the rest stays open. A light subtask can't stay
     * open inside a finished task (no list would show it), so it becomes a task of its own.
     *
     * @param  list<string>  $close
     * @return array{undo: array, next: ?Task, closed: int, kept: int}
     */
    public function finish(Collection $tasks, User $user, array $close = []): array
    {
        return DB::transaction(function () use ($tasks, $user, $close) {
            $list = $this->ranking->rank($user); // one ranking: each task keeps the score it had at this moment
            $close = array_flip($close);
            $finished = [];
            $rows = [];
            foreach ($this->open($tasks, $user) as $task) {
                foreach ($task['items'] as $row) {
                    // Rows under one that stays open aren't asked about: they stay as they are.
                    if ($row['under'] !== null && ! isset($finished[$row['under']])) {
                        continue;
                    }
                    $row['close'] = isset($close[$row['key']]);
                    if ($row['close']) {
                        $finished[$row['key']] = true;
                    }
                    $rows[] = $row;
                }
            }

            $ids = $steps = $made = [];
            $next = null;
            foreach ($tasks as $task) {
                $next = $this->tasks->complete($task, $user, $list->scoreOf($task->id), false) ?? $next;
                $ids[] = $task->id;
            }
            // After the tasks themselves, so a repeating task's next copy starts with all its subtasks.
            foreach ($rows as $row) {
                if ($row['kind'] !== 'step' && $row['close']) {
                    $this->tasks->complete($row['model'], $user, $list->scoreOf($row['model']->id), false);
                    $ids[] = $row['model']->id;
                } elseif ($row['kind'] === 'step' && $row['close']) {
                    $row['model']->update(['done_at' => $this->ranking->now()]);
                    $steps[] = $row['model']->id;
                } elseif ($row['kind'] === 'step') {
                    $made[] = $this->tasks->promote($row['model'], $user)->id;
                }
            }
            $closed = count(array_filter($rows, fn ($r) => $r['close']));

            return [
                'undo' => ['action' => 'complete', 'ids' => $ids, 'before' => [], 'steps' => $steps, 'made' => $made],
                'next' => $next, 'closed' => $closed, 'kept' => count($rows) - $closed,
            ];
        });
    }

    /** "" or " and 1 more · 2 still open", after "Done: …". */
    public static function also(array $result): string
    {
        return ($result['closed'] ? " and {$result['closed']} more" : '').($result['kept'] ? " · {$result['kept']} still open" : '');
    }

    /** The tasks that have something open, each with its rows (a row comes before the ones under it). */
    private function open(Collection $tasks, User $user): array
    {
        if ($user->fyp_mode) {
            return [];
        }
        $seen = array_fill_keys($tasks->pluck('id')->all(), true); // finished together: not asked about
        $full = $this->withOpen($tasks->pluck('id')->all(), $user);

        return $tasks->filter(fn (Task $t) => isset($full[$t->id]))
            ->map(fn (Task $t) => ['id' => $t->id, 'title' => $t->title, 'items' => $this->rows($full[$t->id], $user, $seen)])
            ->filter(fn ($t) => $t['items'] !== [])->values()->all();
    }

    private function rows(Task $task, User $user, array &$seen, ?string $under = null): array
    {
        $rows = $task->steps->map(fn ($s) => ['key' => "s{$s->id}", 'kind' => 'step', 'title' => $s->title, 'on' => null, 'under' => $under, 'model' => $s])->all();
        $linked = $task->children->concat($task->followUps)->reject(fn (Task $t) => isset($seen[$t->id]))->unique('id');
        $full = $linked->isEmpty() ? [] : $this->withOpen($linked->pluck('id')->all(), $user);
        foreach ($linked as $t) {
            if (isset($seen[$t->id])) {
                continue; // already listed under one of its siblings
            }
            $seen[$t->id] = true;
            $rows[] = [
                'key' => "t{$t->id}", 'kind' => (int) $t->follow_up_of_id === $task->id ? 'followUp' : 'subtask',
                'title' => $t->title, 'on' => $t->follow_up_on?->toDateString(), 'under' => $under, 'model' => $t,
            ];
            array_push($rows, ...$this->rows($full[$t->id], $user, $seen, "t{$t->id}"));
        }

        return $rows;
    }

    /** @return Collection<int, Task> */
    private function withOpen(array $ids, User $user): Collection
    {
        return $user->tasks()->whereIn('id', $ids)
            ->with(['steps' => fn ($q) => $q->whereNull('done_at'), 'children' => fn ($q) => $q->open(), 'followUps' => fn ($q) => $q->open()])
            ->get()->keyBy('id');
    }
}
