<?php

namespace App\Models;

use App\Services\Reminders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use SoftDeletes;

    public const TODO = 'todo';

    public const DOING = 'doing';

    public const WAITING = 'waiting';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const OPEN = [self::TODO, self::DOING, self::WAITING];

    public const STATUSES = [self::TODO, self::DOING, self::WAITING, self::DONE, self::CANCELLED];

    /** Done or cancelled: no longer open, and can go to the archive. */
    public const FINISHED = [self::DONE, self::CANCELLED];

    /** The energy a task needs, least first. A filter only: never part of the score. */
    public const ENERGY = ['low', 'normal', 'high'];

    protected $fillable = [
        'project_id', 'goal_id', 'parent_id', 'follow_up_of_id', 'title', 'notes', 'importance', 'urgency', 'due_at', 'est_hours', 'est_guess', 'energy',
        'status', 'waiting_for', 'available_from', 'completed_at', 'score_at_completion',
        'repeat_unit', 'repeat_every', 'repeat_days', 'repeat_until', 'repeat_anchor', 'repeat_day', 'repeated_from_id',
        'follow_up_on', 'follow_up_reminded_on', 'waiting_since', 'cancelled_at', 'cancel_reason', 'archived_at', 'unarchived_at', 'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'importance' => 'integer',
            'urgency' => 'integer',
            'est_hours' => 'float',
            'est_guess' => 'float',
            'score_at_completion' => 'float',
            'due_at' => 'datetime',
            'available_from' => 'datetime',
            'captured_at' => 'datetime',
            'completed_at' => 'datetime',
            'repeat_every' => 'integer',
            'repeat_day' => 'integer',
            'repeat_days' => 'array',
            'repeat_until' => 'date',
            'repeat_anchor' => 'datetime',
            'follow_up_on' => 'date',
            'follow_up_reminded_on' => 'date',
            'waiting_since' => 'datetime',
            'cancelled_at' => 'datetime',
            'archived_at' => 'datetime',
            'unarchived_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** A task with no project can belong straight to a goal; in a project it has the project's goal. */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id')->orderBy('id');
    }

    /** The task this follow-up was made in. */
    public function followUpOf(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'follow_up_of_id');
    }

    /** Follow-ups made in this task: tasks of their own that wait. */
    public function followUps(): HasMany
    {
        return $this->hasMany(Task::class, 'follow_up_of_id')->orderBy('follow_up_on')->orderBy('id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(TaskStep::class)->orderBy('position');
    }

    /** Its reminders: at a time, before the due date, or "Bug me". */
    public function reminders(): HasMany
    {
        return $this->hasMany(TaskReminder::class)->orderBy('id');
    }

    protected static function booted(): void
    {
        // "Before due" reminders move with the due date, however it was changed (panel, board, bulk, Undo, API).
        static::updated(function (Task $task) {
            if ($task->wasChanged('due_at')) {
                Reminders::dueMoved($task);
            }
        });
    }

    public function focusSessions(): HasMany
    {
        return $this->hasMany(FocusSession::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TaskFile::class)->latest('id');
    }

    /** Its log: entries the user wrote about it, newest first. */
    public function logs(): HasMany
    {
        return $this->hasMany(TaskLog::class)->latest('created_at')->latest('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->latest('created_at')->latest('id'); // newest first, also within one second
    }

    /** Tasks this one waits for: it cannot start until they are done. */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'depends_on_id');
    }

    /** Tasks that wait on this one (it "blocks" them). */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'depends_on_id', 'task_id');
    }

    /** For a repeating task: the copy that was created when this one was finished. */
    public function nextRepeat(): HasOne
    {
        return $this->hasOne(Task::class, 'repeated_from_id');
    }

    /** People this task is about or waiting on. */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'person_task')->orderBy('name');
    }

    /** GitHub issues and pull requests linked to this task. */
    public function githubLinks(): HasMany
    {
        return $this->hasMany(GithubLink::class)->orderBy('id');
    }

    /** Notes linked to this task (the task's own short notes are the `notes` column). */
    public function linkedNotes(): BelongsToMany
    {
        return $this->belongsToMany(Note::class)->withPivot('quote')->latest('updated_at');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
