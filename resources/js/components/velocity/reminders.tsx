import { sendJson } from '@/lib/http';
import { Clock } from '@/lib/velocity';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { DatePick } from './date-pick';
import { copyText, nudgeText } from './follow-ups';
import { Icon } from './icon';
import { Select } from './select';

/** Tomorrow's date in the user's time zone ("2026-11-16"). */
const tomorrow = (clock: Clock) => clock.localInput(new Date(clock.now.getTime() + 864e5).toISOString()).slice(0, 10);

interface Reminder {
    id: number;
    taskId: number;
    kind: 'at' | 'before' | 'bug';
    title: string;
    remindAt: string;
    dueAt: string | null;
}
/** One reminder at one time ("Bug me" and snoozed ones come back with a new time, as a new one). */
const reminderKey = (r: Reminder) => `velocity-${r.id}-${r.remindAt}`;

/** A birthday or another date coming round. */
interface DateReminder {
    id: number;
    personId: number;
    title: string;
    date: string;
    days: number;
    turns: number | null;
    /** Snoozed until then (it came back). */
    snoozed?: string | null;
}
const dateKey = (d: DateReminder) => `velocity-date-${d.id}-${d.date}-${d.snoozed ?? ''}`;

/** A follow-up whose day has come (Settings → Tasks → Follow-ups: "Remind me on the day"). */
interface FollowUpReminder {
    taskId: number;
    title: string;
    who: string | null;
    /** Its follow-up day. */
    on: string;
    /** Days past its follow-up day (0 = today). */
    late: number;
}
const followKey = (f: FollowUpReminder) => `velocity-follow-${f.taskId}-${f.on}`;

const followWhen = (f: FollowUpReminder) =>
    [f.late > 0 ? (f.late === 1 ? '1 day late' : `${f.late} days late`) : 'Follow up today', f.who ? `waiting for ${f.who}` : null]
        .filter(Boolean)
        .join(' · ');

const when = (d: DateReminder) =>
    `${d.days === 0 ? 'Today' : d.days === 1 ? 'Tomorrow' : d.days === -1 ? 'Yesterday' : d.days < 0 ? `${-d.days} days ago` : `In ${d.days} days`}${d.turns ? ` · turns ${d.turns}` : ''}`;
const EVERY = 30_000;
const keep = { preserveScroll: true, preserveState: true };

/** Can this browser show Windows notifications, and has the user said yes? */
export const notifyState = (): 'on' | 'off' | 'ask' | 'none' =>
    typeof Notification === 'undefined'
        ? 'none'
        : Notification.permission === 'granted'
          ? 'on'
          : Notification.permission === 'denied'
            ? 'off'
            : 'ask';

export const askToNotify = () => (typeof Notification !== 'undefined' ? Notification.requestPermission() : Promise.resolve('denied'));

/** Windows notifications already shown in this browser: a card that stays doesn't pop up again on every check or page. */
const NOTIFIED = 'velocity-notified';
const firstTime = (key: string) => {
    try {
        const seen = JSON.parse(localStorage.getItem(NOTIFIED) ?? '[]') as string[];
        if (seen.includes(key)) return false;
        localStorage.setItem(NOTIFIED, JSON.stringify([...seen, key].slice(-200)));
    } catch {
        // No storage: it shows anyway.
    }
    return true;
};

/** A Windows notification when allowed, once for each reminder. Some browsers (Android) can't make one this way: the card still shows. */
const notify = (key: string, title: string, body: string, onClick: () => void) => {
    if (notifyState() !== 'on' || !firstTime(key)) return;
    try {
        const n = new Notification(title, { body, tag: key });
        n.onclick = () => {
            window.focus();
            onClick();
            n.close();
        };
    } catch {
        // No notifications here.
    }
};

/** Closed or acted on: used up on the server. */
const seen = (ids: { reminders?: number[]; dates?: number[]; followUps?: number[] }) =>
    sendJson('POST', route('reminders.seen'), ids, true).catch(() => undefined);

/** How long a card closed here stays off the list while the server hears about it. */
const SETTLE = 120_000;

/**
 * While Velocity is open it asks every 30 seconds (and whenever the window comes
 * back into view) for reminders that are due. Each one shows as a card here, and as
 * a Windows notification when that is allowed. A card stays (on every page, in every
 * window) until it is closed or acted on.
 */
export function Reminders({ clock, onOpen }: { clock: Clock; onOpen: (taskId: number) => void }) {
    const [shown, setShown] = useState<Reminder[]>([]);
    const [dates, setDates] = useState<DateReminder[]>([]);
    const [follow, setFollow] = useState<FollowUpReminder[]>([]);
    const [copied, setCopied] = useState<number | null>(null);
    const busy = useRef(false);
    const gone = useRef(new Map<string, number>());
    // The latest clock and handler, without restarting the 30-second check whenever the page updates.
    const latest = useRef({ clock, onOpen });
    latest.current = { clock, onOpen };

    const check = useCallback(async () => {
        if (busy.current) return;
        busy.current = true;
        try {
            const res = await fetch(route('reminders.due'), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const {
                reminders = [],
                dates: due = [],
                followUps = [],
            } = (await res.json()) as { reminders?: Reminder[]; dates?: DateReminder[]; followUps?: FollowUpReminder[] };
            const { clock } = latest.current;
            const here = (key: string) => Date.now() - (gone.current.get(key) ?? 0) > SETTLE;
            // The server's list is the one to show: a card closed in another window goes here too.
            setFollow(followUps.filter((f) => here(followKey(f))));
            setDates(due.filter((d) => here(dateKey(d))));
            setShown(reminders.filter((r) => here(reminderKey(r))));
            followUps.forEach((f) => notify(followKey(f), `Follow up: ${f.title}`, followWhen(f), () => latest.current.onOpen(f.taskId)));
            due.forEach((d) => notify(dateKey(d), d.title, when(d), () => router.visit(`/people?person=${d.personId}`)));
            reminders.forEach((r) =>
                notify(
                    reminderKey(r),
                    r.title,
                    r.dueAt ? `Due ${clock.date(r.dueAt, { weekday: 'short', day: 'numeric', month: 'short' })}, ${clock.time(r.dueAt)}` : 'Reminder',
                    () => latest.current.onOpen(r.taskId),
                ),
            );
        } catch {
            // Offline or the server is stopping: try again next time.
        } finally {
            busy.current = false;
        }
    }, []);

    useEffect(() => {
        check();
        const timer = setInterval(check, EVERY);
        const onVisible = () => !document.hidden && check();
        document.addEventListener('visibilitychange', onVisible);
        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [check]);

    /** Off the cards; $used: closed or opened (snooze, done and "stop bugging" tell the server themselves). */
    const drop = (r: Reminder, used = true) => {
        gone.current.set(reminderKey(r), Date.now());
        setShown((now) => now.filter((x) => x.id !== r.id));
        if (used) seen({ reminders: [r.id] });
    };
    const dropDate = (d: DateReminder, used = true) => {
        gone.current.set(dateKey(d), Date.now());
        setDates((now) => now.filter((x) => x.id !== d.id));
        if (used) seen({ dates: [d.id] });
    };
    const dropFollow = (f: FollowUpReminder) => {
        gone.current.set(followKey(f), Date.now());
        setFollow((now) => now.filter((x) => x.taskId !== f.taskId));
        seen({ followUps: [f.taskId] });
    };
    if (!shown.length && !dates.length && !follow.length) return null;

    return (
        <div className="reminders" role="region" aria-label="Reminders">
            {follow.map((f) => (
                <div className="reminder" key={`f${f.taskId}`} role="alert">
                    <span className="reminder-ic">
                        <Icon name="followUp" />
                    </span>
                    <div className="reminder-main">
                        <b>Follow up: {f.title}</b>
                        <span>{followWhen(f)}</span>
                        <div className="reminder-actions">
                            <button
                                className="btn btn-primary btn-sm"
                                onClick={() => {
                                    dropFollow(f);
                                    onOpen(f.taskId);
                                }}
                            >
                                Open
                            </button>
                            <button
                                className="btn btn-secondary btn-sm"
                                onClick={async () => {
                                    await copyText(nudgeText(f.title, f.who));
                                    setCopied(f.taskId);
                                    setTimeout(() => setCopied(null), 2000);
                                }}
                            >
                                <Icon name={copied === f.taskId ? 'check' : 'copy'} className="ic-sm" />
                                {copied === f.taskId ? 'Copied' : 'Copy message'}
                            </button>
                        </div>
                    </div>
                    <button className="icon-btn reminder-close" aria-label="Dismiss" title="Dismiss" onClick={() => dropFollow(f)}>
                        <Icon name="x" />
                    </button>
                </div>
            ))}
            {dates.map((d) => (
                <div className="reminder" key={`d${d.id}`} role="alert">
                    <span className="reminder-ic">
                        <Icon name="gift" />
                    </span>
                    <div className="reminder-main">
                        <b>{d.title}</b>
                        <span>{when(d)}</span>
                        <div className="reminder-actions">
                            <button
                                className="btn btn-primary btn-sm"
                                onClick={() => {
                                    dropDate(d);
                                    router.visit(`/people?person=${d.personId}`);
                                }}
                            >
                                Open
                            </button>
                            {(['1h', 'tomorrow'] as const).map((f) => (
                                <button
                                    key={f}
                                    className="btn btn-secondary btn-sm"
                                    onClick={() => {
                                        dropDate(d, false);
                                        router.post(route('person-dates.snooze', d.id), { for: f }, { preserveScroll: true, preserveState: true });
                                    }}
                                >
                                    {f === '1h' ? 'In an hour' : 'Tomorrow'}
                                </button>
                            ))}
                        </div>
                    </div>
                    <button className="icon-btn reminder-close" aria-label="Dismiss" title="Dismiss" onClick={() => dropDate(d)}>
                        <Icon name="x" />
                    </button>
                </div>
            ))}
            {shown.map((r) => (
                <div className="reminder" key={r.id} role="alert">
                    <span className="reminder-ic">
                        <Icon name="bell" />
                    </span>
                    <div className="reminder-main">
                        <b>{r.title}</b>
                        <span>
                            {r.dueAt
                                ? `Due ${clock.dayDiff(r.dueAt) === 0 ? 'today' : clock.date(r.dueAt, { weekday: 'short', day: 'numeric', month: 'short' })}, ${clock.time(r.dueAt)}`
                                : `Reminder for ${clock.time(r.remindAt)}`}
                        </span>
                        <div className="reminder-actions">
                            <button
                                className="btn btn-primary btn-sm"
                                onClick={() => {
                                    drop(r);
                                    onOpen(r.taskId);
                                }}
                            >
                                Open
                            </button>
                            <Select
                                className="btn btn-secondary btn-sm"
                                label="Snooze"
                                value=""
                                placeholder="Snooze"
                                search={false}
                                onChange={(v) => {
                                    drop(r, false);
                                    router.post(
                                        route('reminders.snooze', r.id),
                                        v === 'tomorrow' ? { until: `${tomorrow(clock)}T09:00` } : { minutes: Number(v) },
                                        keep,
                                    );
                                }}
                                options={[
                                    { value: '10', label: '10 min' },
                                    { value: '30', label: '30 min' },
                                    { value: '60', label: '1 hour' },
                                    { value: '180', label: '3 hours' },
                                    { value: 'tomorrow', label: 'Tomorrow, 9:00 am' },
                                ]}
                            />
                            <DatePick
                                mode="datetime"
                                className="btn btn-secondary btn-sm"
                                label="Snooze until"
                                placeholder="Pick a time…"
                                defaultTime="09:00"
                                value=""
                                onChange={(v) => {
                                    if (!v) return;
                                    drop(r, false);
                                    router.post(route('reminders.snooze', r.id), { until: v }, keep);
                                }}
                            />
                            <button
                                className="btn btn-ghost btn-sm"
                                onClick={() => {
                                    drop(r);
                                    router.post(route('tasks.complete', r.taskId), {}, keep);
                                }}
                            >
                                <Icon name="check" className="ic-sm" />
                                Done
                            </button>
                            {r.kind === 'bug' && (
                                <button
                                    className="btn btn-ghost btn-sm"
                                    onClick={() => {
                                        drop(r, false);
                                        router.delete(route('reminders.destroy', r.id), keep);
                                    }}
                                >
                                    Stop bugging
                                </button>
                            )}
                        </div>
                    </div>
                    <button className="icon-btn reminder-close" aria-label="Dismiss" title="Dismiss" onClick={() => drop(r)}>
                        <Icon name="x" />
                    </button>
                </div>
            ))}
        </div>
    );
}
