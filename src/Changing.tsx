import { Button, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useApi, useChange, useRead, type Api, type Job } from './api';
import { Ask, Dot, Quiet } from './ui';
import { clock, listed, useWords } from './words';

/** A change with a queue job behind it. Programs need the game to be off; a plugin may also wait for the next start. */
export function Change<T>({ open, title, go, danger, state, must, run, onClose, children }: {
    open: boolean;
    title: string;
    go: string;
    danger?: boolean;
    state: string;
    /** The game has to be off for it. */
    must: boolean;
    run: (api: Api, restart: boolean) => Promise<T>;
    onClose: () => void;
    children?: ReactNode;
}) {
    const { t } = useWords();
    const stop = useServerPermission('control.stop');
    const start = useServerPermission('control.start');
    const power = stop && start;
    const running = state !== 'offline';
    const [wants, setWants] = useState(true);
    const restart = running && power && (must || wants);
    const send = useChange((api) => run(api, restart), () => {
        toast.success(t('job.begun'));
        onClose();
    });
    const close = () => {
        send.reset();
        onClose();
    };
    return (
        <Ask open={open} title={title} go={go} danger={danger} pending={send.isPending} error={send.error} disabled={running && must && !power} onClose={close} onGo={() => send.mutate()}>
            {children}
            {running && must && <Quiet>{t(power ? 'restart.must' : 'restart.no_right')}</Quiet>}
            {running && !must && power && <Switch checked={wants} onChange={setWants} label={t('restart.after')} />}
            {running && !must && !restart && <Quiet>{t('restart.next')}</Quiet>}
        </Ask>
    );
}

/** What is being done right now, above every tab, and how the last thing ended. */
export function Now() {
    const { t, problem, locale } = useWords();
    const api = useApi();
    const rights: Record<string, boolean> = { addons: useServerPermission('ext.garrysmod.addons'), data: useServerPermission('ext.garrysmod.data'), restart: useServerPermission('ext.garrysmod.restart') };
    const [away, setAway] = useState<number | null>(null);
    const query = useRead<{ job: Job | null }>('now', 'now', { every: 4000 });
    const job = query.data?.job ?? null;
    const status = job && `${job.id}:${job.status}`;
    const before = useRef(status);
    useEffect(() => {
        // Something ended: what the tabs show is old.
        if (before.current && status !== before.current) void api.renew();
        before.current = status;
    });
    const cancel = useChange((api) => api.send('delete', `jobs/${job!.id}`), () => toast.success(t('job.called_off')));
    if (!job || job.id === away || job.status === 'cancelled') return null;
    const running = job.status === 'running';
    return (
        <div role='status' className='gmodx-now'>
            <Dot tone={running ? 'warn' : job.status === 'failed' ? 'bad' : 'good'} />
            <div className='gmodx-grow'>
                <div className='gmodx-title'>{t(`job.${job.kind}`, { name: job.about.name ?? '' })}</div>
                <Quiet>{running ? (job.until ? t('job.until', { time: clock(job.until, locale) }) : t(`job.step_${job.step}`)) : job.status === 'failed' ? t(`stops.${job.note ?? 'trouble'}`) : listed([t('job.done'), job.about.modes?.length ? t('job.modes', { names: listed(job.about.modes, locale) }) : '', job.about.left ? t('job.left', { count: job.about.left }) : ''].filter(Boolean), locale, true)}</Quiet>
                {job.percent !== null && <div className='gmodx-moving'><progress max={100} value={job.percent} aria-label={t('job.step_fetch')} /></div>}
                {!!cancel.error && <p role='alert' className='gmodx-wrong'>{problem(cancel.error)}</p>}
            </div>
            {running && job.cancellable && rights[job.area] && <Button isSecondary color='grey' className='gmodx-text' isLoading={cancel.isPending} onClick={() => cancel.mutate()}>{t('job.call_off')}</Button>}
            {!running && <Button isSecondary color='grey' className='gmodx-text' onClick={() => setAway(job.id)}>{t('job.close')}</Button>}
        </div>
    );
}
