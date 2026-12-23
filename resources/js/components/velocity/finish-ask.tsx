import { Clock } from '@/lib/velocity';
import type { VelocityShared } from '@/types/velocity';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { dayLabel, localToday } from './follow-ups';
import { Modal } from './forms';
import { Icon } from './icon';

type Ask = NonNullable<VelocityShared['flash']['finish']>;

/** Windows already answered or closed: going back to a page doesn't open them again. */
const handled = new Set<string>();

/**
 * Finishing a task that still has open subtasks or follow-ups (Abdo, 23 Dec 2026): nothing closes by
 * itself, so this asks about each one. It opens from anywhere a task is ticked off (the server asks).
 */
export function FinishAsk() {
    const { props } = usePage<VelocityShared>();
    const next = props.flash?.finish ?? null;
    const [ask, setAsk] = useState<Ask | null>(null);
    useEffect(() => {
        if (next && !handled.has(next.id)) setAsk(next);
    }, [next]);
    const close = useCallback(() => {
        if (ask) handled.add(ask.id);
        setAsk(null);
    }, [ask]);
    return ask && <FinishWindow key={ask.id} ask={ask} clock={Clock.from(props.clock)} onClose={close} />;
}

function FinishWindow({ ask, clock, onClose }: { ask: Ask; clock: Clock; onClose: () => void }) {
    const [done, setDone] = useState<string[]>([]);
    const today = localToday(clock);
    // Rows under one that stays open stay as they are, so they show only once it is marked done.
    const shown = ask.tasks.map((t) => {
        const on = new Set<string>();
        const items = t.items.filter((i) => {
            const show = !i.under || on.has(i.under);
            if (show && done.includes(i.key)) on.add(i.key);
            return show;
        });
        return { ...t, items };
    });
    const keys = shown.flatMap((t) => t.items.map((i) => i.key));
    const all = ask.tasks.flatMap((t) => t.items.map((i) => i.key));
    const many = ask.tasks.length > 1;
    const finish = () => {
        onClose();
        router.post(
            ask.url,
            { ...(ask.data ?? {}), asked: true, close: done.filter((k) => keys.includes(k)) },
            { preserveScroll: true, preserveState: true },
        );
    };
    return (
        <Modal title={many ? 'Still open' : `Still open in “${ask.tasks[0].title}”`} onClose={onClose}>
            <div className="vform" onKeyDown={(e) => e.key === 'Escape' && (e.stopPropagation(), onClose())}>
                <div className="fin-list">
                    {shown.map((t) => (
                        <section key={t.id} aria-label={t.title}>
                            {many && <h3 className="fin-task">{t.title}</h3>}
                            <ul>
                                {t.items.map((i) => (
                                    <li key={i.key} className={`fin-row${i.under ? ' is-under' : ''}`}>
                                        <Icon name={i.kind === 'followUp' ? 'followUp' : 'tasks'} className="ic-sm" />
                                        <span className="fin-main">
                                            <span className="fin-title">{i.title}</span>
                                            <span className="fin-sub">
                                                {i.kind === 'followUp' ? 'Follow-up' : 'Subtask'}
                                                {i.on && ` · ${dayLabel(i.on, today)}`}
                                            </span>
                                        </span>
                                        <span className="seg fin-seg" role="radiogroup" aria-label={i.title}>
                                            {[false, true].map((v) => (
                                                <button
                                                    key={String(v)}
                                                    type="button"
                                                    role="radio"
                                                    aria-checked={done.includes(i.key) === v}
                                                    onClick={() => setDone((d) => (v ? [...new Set([...d, i.key])] : d.filter((k) => k !== i.key)))}
                                                >
                                                    {v ? 'Done' : 'Keep open'}
                                                </button>
                                            ))}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
                <div className="vform-foot">
                    {keys.length > 2 ? (
                        <button type="button" className="btn btn-ghost" onClick={() => setDone(all)}>
                            All done
                        </button>
                    ) : (
                        <span />
                    )}
                    <div className="vform-foot-right">
                        <button type="button" className="btn btn-secondary" onClick={onClose}>
                            Cancel
                        </button>
                        <button type="button" className="btn btn-primary" autoFocus onClick={finish}>
                            {many ? `Finish ${(ask.data?.ids as number[] | undefined)?.length ?? ask.tasks.length} tasks` : 'Finish task'}
                        </button>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
