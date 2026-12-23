<?php

namespace App\Http\Controllers;

use App\Actions\FocusActions;
use App\Models\PersonDate;
use App\Models\Task;
use App\Models\TaskReminder;
use App\Models\User;
use App\Services\RankingService;
use App\Services\Reminders;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Reminders. Velocity runs on the user's own computer, so a reminder can only pop
 * up while the app is open: the open window asks here every 30 seconds. Ones that
 * came due while it was closed show up the next time it opens, and each stays
 * until its card is closed or acted on.
 */
class ReminderController extends Controller
{
    public function __construct(private readonly RankingService $ranking) {}

    /**
     * Reminders that are due and not seen yet: only read here, so a card stays until it is closed or acted on
     * (another page, a reload or a second window shows it again). "Seen" below uses them up.
     */
    public function due(Request $request, FocusActions $focus): JsonResponse
    {
        $user = $request->user();
        $now = $this->ranking->now();
        $tz = $user->timezone;
        $today = $now->timezone($tz)->startOfDay();
        // The open window asks every 30 seconds: the focus timer learns that Velocity is open.
        if (! $user->fyp_mode) {
            $focus->state($user);
        }

        return response()->json([
            'followUps' => $this->followUps($user, $now)->map(fn (Task $t) => [
                'taskId' => $t->id,
                'title' => $t->title,
                'who' => $t->waiting_for,
                'on' => $t->follow_up_on->toDateString(),
                'late' => (int) round(CarbonImmutable::parse($t->follow_up_on->toDateString(), $tz)->diffInDays($today, false)),
            ])->values(),
            'reminders' => $this->reminders($user, $now)->map(fn (TaskReminder $r) => [
                'id' => $r->id,
                'taskId' => $r->task_id,
                'kind' => $r->kind,
                'title' => $r->task->title,
                'remindAt' => $r->next_at->toIso8601ZuluString(),
                'dueAt' => $r->task->due_at?->toIso8601ZuluString(),
            ])->values(),
            'dates' => $this->dates($user, $now)->map(fn ($x) => [
                'id' => $x['d']->id,
                'personId' => $x['d']->person_id,
                'title' => $x['d']->title($x['d']->person->name),
                'date' => $x['next']->toDateString(),
                'days' => (int) round($today->diffInDays($x['next'])),
                'turns' => $x['d']->turns($x['next']),
                'snoozed' => $x['d']->snoozed_until?->toIso8601ZuluString(),
            ])->values(),
        ]);
    }

    /** Cards closed or acted on: used up ("Bug me" ones come back after their while). */
    public function seen(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = $this->ranking->now();
        $ids = $request->validate([
            'reminders' => ['array', 'max:50'], 'reminders.*' => ['integer'],
            'dates' => ['array', 'max:50'], 'dates.*' => ['integer'],
            'followUps' => ['array', 'max:50'], 'followUps.*' => ['integer'],
        ]);
        foreach ($this->reminders($user, $now, $ids['reminders'] ?? []) as $r) {
            // A "Bug me" one is next due a while from now, so missed ones never pile up.
            $r->update($r->kind === 'bug' ? ['sent_at' => $now, 'next_at' => $now->addMinutes($r->every_minutes ?: 60)] : ['sent_at' => $now]);
        }
        foreach ($this->dates($user, $now, $ids['dates'] ?? []) as $x) {
            $x['d']->update([
                'reminded' => array_slice(array_values(array_unique([...($x['d']->reminded ?? []), ...$x['keys']])), -24),
                'reminded_for' => $x['next']->toDateString(),
                'snoozed_until' => null,
            ]);
        }
        foreach ($this->followUps($user, $now, $ids['followUps'] ?? []) as $t) {
            $t->update(['follow_up_reminded_on' => $t->follow_up_on]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Task reminders due and not seen for their time yet.
     *
     * @param  list<int>|null  $ids  only these (for "seen")
     * @return Collection<int, TaskReminder>
     */
    private function reminders(User $user, CarbonImmutable $now, ?array $ids = null): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return TaskReminder::where('user_id', $user->id)
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->whereNotNull('next_at')->where('next_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('sent_at')->orWhereColumn('sent_at', '<', 'next_at'))
            ->whereHas('task', fn ($t) => $t->open())
            ->with('task')->orderBy('next_at')->limit(20)->get();
    }

    /**
     * Birthdays and other dates: each reminder at its time, the days before that were asked for, once for each
     * time the date comes round (several gone by while Velocity was closed: one card). A snoozed one comes back later.
     *
     * @param  list<int>|null  $ids  only these (for "seen")
     * @return Collection<int, array{d: PersonDate, next: CarbonImmutable, keys: list<string>}>
     */
    private function dates(User $user, CarbonImmutable $now, ?array $ids = null): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $tz = $user->timezone;
        $today = $now->timezone($tz)->startOfDay();

        return PersonDate::where(fn ($q) => $q->whereNotNull('remind_days')->orWhereNotNull('reminders'))
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->whereHas('person', fn ($p) => $p->where('user_id', $user->id)->whereNull('archived_at')->whereNull('deleted_at'))
            ->with('person')->get()
            ->map(function (PersonDate $d) use ($today, $now, $tz) {
                if ($d->snoozed_until && $now < $d->snoozed_until) {
                    return null;
                }
                // Snoozed on the day itself: it is still about that day, not the next time round (for two weeks, as follow-ups).
                $snoozed = $d->snoozed_until ? $d->next($d->snoozed_until->timezone($tz)->startOfDay()->subDay()) : null;
                $snoozed = $snoozed && $snoozed >= $today->subDays(14) ? $snoozed : null;
                $next = $snoozed ?? $d->next($today);
                if (! $next) {
                    return null;
                }
                $keys = [];
                foreach ($d->reminderList() as $r) {
                    $key = $next->toDateString().'#'.$r['days'];
                    $at = CarbonImmutable::parse($next->subDays($r['days'])->toDateString().' '.$r['at'], $tz);
                    if ($now >= $at && ! in_array($key, $d->reminded ?? [], true)) {
                        $keys[] = $key;
                    }
                }

                // A snooze that has run out shows it again, even with nothing new.
                return $keys || $snoozed ? ['d' => $d, 'next' => $next, 'keys' => $keys] : null;
            })
            ->filter()->take(20)->values();
    }

    /**
     * Follow-ups: once for each follow-up day, from the time picked on (one gone by while Velocity was closed: once, late).
     *
     * @param  list<int>|null  $ids  task ids, only these (for "seen")
     * @return Collection<int, Task>
     */
    private function followUps(User $user, CarbonImmutable $now, ?array $ids = null): Collection
    {
        if ($ids === [] || ! $user->follow_up_remind_at || $user->fyp_mode) {
            return collect();
        }
        $tz = $user->timezone;
        $today = $now->timezone($tz)->startOfDay();
        $day = $today->toDateString();

        return $user->tasks()->open()->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', $day)
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->whereDate('follow_up_on', '>=', $today->subDays(14)->toDateString())
            ->where(fn ($q) => $q->whereNull('follow_up_reminded_on')->orWhereColumn('follow_up_reminded_on', '!=', 'follow_up_on'))
            ->orderBy('follow_up_on')->limit(20)->get()
            ->filter(fn (Task $t) => $t->follow_up_on->toDateString() < $day || $now >= CarbonImmutable::parse("{$day} {$user->follow_up_remind_at}", $tz))
            ->values();
    }

    /** Add a reminder from the task panel: at a time, before the due date, or "Bug me". */
    public function store(Request $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        $this->own($task, $user);
        $data = $request->validate(Reminders::rules());
        if ($data['kind'] === 'at') {
            $data['at'] = $this->fromLocal($data['at'], $user);
        }
        $reminder = Reminders::add($task, $data, $this->ranking->now());

        return back()->with('toast', $reminder->kind === 'bug' ? 'Bugging you about it' : 'Reminder added')
            ->with('undo', $this->undo('delete-reminder', $reminder->id));
    }

    /** Remove a reminder ("Stop bugging" for a "Bug me" one). */
    public function destroy(Request $request, TaskReminder $reminder): RedirectResponse
    {
        $this->own($reminder, $request->user());
        $reminder->delete();

        return back()->with('toast', $reminder->kind === 'bug' ? 'Stopped bugging' : 'Reminder removed')
            ->with('undo', $this->undo('restore-reminder', $reminder->id));
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $reminder = TaskReminder::onlyTrashed()->findOrFail($id);
        $this->own($reminder, $request->user());
        $reminder->restore();

        return back()->with('toast', 'Reminder back');
    }

    /** "Snooze": show it again in a while, or at a time picked ("tomorrow 9:00 am"). */
    public function snooze(Request $request, TaskReminder $reminder): RedirectResponse
    {
        $user = $request->user();
        $this->own($reminder, $user);
        $data = $request->validate(['minutes' => ['required_without:until', 'nullable', 'integer', 'between:1,1440'], 'until' => ['nullable', 'date']]);
        $now = $this->ranking->now();
        $at = isset($data['until']) ? $this->fromLocal($data['until'], $user) : $now->addMinutes((int) $data['minutes']);
        if ($at <= $now) {
            return back()->withErrors(['until' => 'Pick a time that hasn’t passed.']);
        }
        Reminders::snooze($reminder, $at);
        $local = $at->timezone($user->timezone);
        $minutes = (int) round($now->diffInMinutes($at));
        $toast = $minutes < 60 ? "Reminder in {$minutes} min"
            : ($minutes < 24 * 60 && $local->isSameDay($now->timezone($user->timezone)) ? 'Reminder in '.round($minutes / 60, 1).' h' : 'Reminder '.$local->format('D j M, g:i a'));

        return back()->with('toast', str_replace('.0 h', ' h', $toast));
    }
}
