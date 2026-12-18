import type { VelocityShared } from '@/types/velocity';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Undo = NonNullable<VelocityShared['flash']['undo']>;
export type ToastState = { text: string; undo: Undo | null; open?: string | null } | null;

/** What each kind of Undo calls. The server names the action; this maps it to a route. */
const UNDO: Record<string, { method: 'post' | 'patch' | 'put' | 'delete'; route: string }> = {
    reopen: { method: 'post', route: 'tasks.reopen' },
    'cancel-task': { method: 'post', route: 'tasks.cancel' },
    'delete-reminder': { method: 'delete', route: 'reminders.destroy' },
    'restore-reminder': { method: 'post', route: 'reminders.restore' },
    'archive-task': { method: 'post', route: 'tasks.archive-one' },
    'unarchive-task': { method: 'post', route: 'tasks.unarchive' },
    complete: { method: 'post', route: 'tasks.complete' },
    restore: { method: 'post', route: 'tasks.restore' },
    'delete-task': { method: 'delete', route: 'tasks.destroy' },
    'capture-task': { method: 'post', route: 'tasks.capture' },
    'unarchive-note': { method: 'post', route: 'notes.unarchive' },
    'unarchive-routine': { method: 'post', route: 'routines.unarchive' },
    'patch-catch-up': { method: 'patch', route: 'catch-ups.update' },
    'delete-memory': { method: 'delete', route: 'memories.destroy' },
    'patch-memory': { method: 'patch', route: 'memories.update' },
    'restore-memory': { method: 'post', route: 'memories.restore' },
    'revert-task': { method: 'post', route: 'tasks.revert' },
    unpromote: { method: 'post', route: 'tasks.unpromote' },
    'bulk-undo': { method: 'post', route: 'tasks.bulk-undo' },
    'restore-step': { method: 'post', route: 'steps.restore' },
    'restore-file': { method: 'post', route: 'files.restore' },
    'restore-log': { method: 'post', route: 'logs.restore' },
    'focus-cancel': { method: 'post', route: 'focus.cancel' },
    'focus-restore': { method: 'post', route: 'focus.restore' },
    'delete-event': { method: 'delete', route: 'events.destroy' },
    'restore-event': { method: 'post', route: 'events.restore' },
    'patch-event': { method: 'patch', route: 'events.update' },
    'unskip-event': { method: 'post', route: 'events.unskip' },
    'move-event': { method: 'patch', route: 'events.move' },
    'unmove-event': { method: 'post', route: 'events.unmove' },
    'cancel-event': { method: 'post', route: 'events.cancel' },
    'focus-resume': { method: 'post', route: 'focus.undo-stop' },
    'remove-files': { method: 'post', route: 'files.remove-many' },
    'remove-project-files': { method: 'post', route: 'project-files.remove-many' },
    'restore-project': { method: 'post', route: 'projects.restore' },
    'restore-goal': { method: 'post', route: 'goals.restore' },
    'restore-project-file': { method: 'post', route: 'project-files.restore' },
    'restore-milestone': { method: 'post', route: 'milestones.restore' },
    'restore-template': { method: 'post', route: 'templates.restore' },
    'delete-template': { method: 'delete', route: 'templates.destroy' },
    'patch-template': { method: 'patch', route: 'templates.update' },
    'archive-project': { method: 'post', route: 'projects.archive' },
    'project-status': { method: 'post', route: 'projects.status' },
    'uncomplete-project': { method: 'post', route: 'projects.reopen' },
    'delete-area': { method: 'delete', route: 'areas.destroy' },
    'restore-area': { method: 'post', route: 'areas.restore' },
    'patch-area': { method: 'patch', route: 'areas.update' },
    'order-areas': { method: 'post', route: 'areas.order' },
    'unarchive-project': { method: 'post', route: 'projects.unarchive' },
    'delete-project': { method: 'delete', route: 'projects.destroy' },
    'patch-project': { method: 'patch', route: 'projects.update' },
    'archive-goal': { method: 'post', route: 'goals.archive' },
    'unarchive-goal': { method: 'post', route: 'goals.unarchive' },
    'delete-goal': { method: 'delete', route: 'goals.destroy' },
    'patch-goal': { method: 'patch', route: 'goals.update' },
    'put-habit-pause': { method: 'post', route: 'habits.put-pause' },
    'put-weights': { method: 'put', route: 'weights.update' },
    unplan: { method: 'post', route: 'planner.unplan' },
    'remove-block': { method: 'delete', route: 'blocks.destroy' },
    'restore-block': { method: 'post', route: 'blocks.restore' },
    'patch-block': { method: 'patch', route: 'blocks.update' },
    'lock-block': { method: 'patch', route: 'blocks.lock' },
    'retask-block': { method: 'patch', route: 'blocks.task' },
    'put-hours': { method: 'put', route: 'planner.hours' },
    'put-wallpaper': { method: 'put', route: 'wallpaper.update' },
    'restore-note': { method: 'post', route: 'notes.restore' },
    'delete-note': { method: 'delete', route: 'notes.destroy' },
    'patch-note': { method: 'patch', route: 'notes.update' },
    'link-note-task': { method: 'post', route: 'notes.link' },
    'link-note': { method: 'post', route: 'notes.links.store' },
    'restore-note-file': { method: 'post', route: 'note-files.restore' },
    'put-habit-day': { method: 'put', route: 'habits.day' },
    'unskip-habit': { method: 'post', route: 'habits.unskip' },
    'delete-habit': { method: 'delete', route: 'habits.destroy' },
    'restore-habit': { method: 'post', route: 'habits.restore' },
    'patch-habit': { method: 'patch', route: 'habits.update' },
    'archive-habit': { method: 'post', route: 'habits.archive' },
    'unarchive-habit': { method: 'post', route: 'habits.unarchive' },
    'delete-routine': { method: 'delete', route: 'routines.destroy' },
    'restore-routine': { method: 'post', route: 'routines.restore' },
    'patch-routine': { method: 'patch', route: 'routines.update' },
    'delete-person': { method: 'delete', route: 'people.destroy' },
    'restore-person': { method: 'post', route: 'people.restore' },
    'patch-person': { method: 'patch', route: 'people.update' },
    'put-person-about': { method: 'put', route: 'people.about' },
    'archive-person': { method: 'post', route: 'people.archive' },
    'unarchive-person': { method: 'post', route: 'people.unarchive' },
    'delete-person-date': { method: 'delete', route: 'person-dates.destroy' },
    'restore-person-date': { method: 'post', route: 'person-dates.restore' },
    'patch-person-date': { method: 'patch', route: 'person-dates.update' },
    'delete-catch-up': { method: 'delete', route: 'catch-ups.destroy' },
    'restore-catch-up': { method: 'post', route: 'catch-ups.restore' },
    'link-person': { method: 'post', route: 'people.link' },
    'rename-group': { method: 'patch', route: 'person-groups.update' },
    'restore-group': { method: 'post', route: 'person-groups.restore' },
    'undo-weekly-review': { method: 'delete', route: 'review.undone' },
    'unlink-github': { method: 'delete', route: 'github-links.destroy' },
    'link-github': { method: 'post', route: 'tasks.github.link' },
    'put-project-github': { method: 'put', route: 'projects.github' },
};

export function runUndo(u: Undo) {
    const target = UNDO[u.action];
    if (!target) return;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any -- whatever the server asked to get back, sent as it is
    const data = (u.data ?? {}) as Record<string, any>;
    const url = route(target.route, u.id);
    const opts = { preserveScroll: true, preserveState: true };
    if (target.method === 'delete') router.delete(url, { ...opts, data });
    else router[target.method](url, data, opts);
}

/** One-shot messages from the server ("Done: …", with Undo), plus any the screen raises itself. */
export function useToast() {
    const { props } = usePage<VelocityShared>();
    const [toast, setToast] = useState<ToastState>(null);
    useEffect(() => {
        if (props.flash?.toast) setToast({ text: props.flash.toast, undo: props.flash.undo, open: props.flash.open });
    }, [props.flash]);
    // Messages with an Undo stay a little longer.
    useEffect(() => {
        if (!toast) return;
        const t = setTimeout(() => setToast(null), toast.undo || toast.open ? 8000 : 5000);
        return () => clearTimeout(t);
    }, [toast]);
    // Ctrl+Z (outside a text box) undoes the last thing while its message is still showing.
    useEffect(() => {
        if (!toast?.undo) return;
        const onKey = (e: KeyboardEvent) => {
            if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 'z') return;
            if (e.target instanceof Element && e.target.closest('input, textarea, select, [contenteditable="true"]')) return;
            e.preventDefault();
            const u = toast.undo!;
            setToast(null);
            runUndo(u);
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [toast]);
    return [toast, setToast] as const;
}

export function Toast({ toast, onDone }: { toast: ToastState; onDone: () => void }) {
    if (!toast) return null;
    return (
        <div className="toast" role="status">
            <span>{toast.text}</span>
            {toast.open && (
                <button
                    type="button"
                    onClick={() => {
                        const href = toast.open!;
                        onDone();
                        router.visit(href, { preserveScroll: true });
                    }}
                >
                    Open
                </button>
            )}
            {toast.undo && (
                <button
                    type="button"
                    title="Undo (Ctrl+Z)"
                    onClick={() => {
                        const u = toast.undo!;
                        onDone();
                        runUndo(u);
                    }}
                >
                    Undo
                </button>
            )}
        </div>
    );
}
