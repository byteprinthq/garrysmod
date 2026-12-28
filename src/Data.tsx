import { Alert, Button, Card, Input, Switch, toast, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useChange, useRead, type Data as Facts, type Plan } from './api';
import { Change } from './Changing';
import { Restart, useCopies, Warning } from './Restart';
import { Ask, Line, Pending, Quiet, Row, Small } from './ui';
import { clock, exactly, listed, size, useWords } from './words';

type Copy = NonNullable<Facts['copies']>[number];

export function Data() {
    const query = useRead<Facts>('data', 'data');
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    return (
        <div className='gmodx-stack'>
            {data.copies && <Copies data={data} copies={data.copies} />}
            <Plans data={data} key={JSON.stringify(data.plan)} />
        </div>
    );
}

function Copies({ data, copies }: { data: Facts; copies: Copy[] }) {
    const { t, locale, problem } = useWords();
    const makes = useCopies();
    const deletes = useServerPermission('file.delete');
    const [back, setBack] = useState<Copy | null>(null);
    const [away, setAway] = useState<Copy | null>(null);
    const make = useChange((api) => api.send('post', 'data/copy'), () => toast.success(t('job.begun')));
    const drop = useChange((api) => api.send('post', 'data/delete', { copy: away!.id }), () => { setAway(null); toast.success(t('data.deleted')); });
    return (
        <Card title={t('data.title')}>
            <Quiet>{t('data.about')}</Quiet>
            {copies.length === 0 ? <Quiet>{t(data.parts?.length ? 'data.none' : 'stops.no_data')}</Quiet> : (
                <ul className='gmodx-rows'>
                    {copies.map((one) => (
                        <Row key={one.id} tone={one.whole ? 'good' : 'bad'} title={exactly(one.at, locale)} about={listed([t(one.whole ? `data.why_${one.why}` : 'data.broken'), one.by ?? '', size(one.size, locale)].filter(Boolean), locale)}>
                            {makes && deletes && one.whole && <Small onClick={() => setBack(one)}>{t('data.back')}</Small>}
                            {deletes && <Small onClick={() => { drop.reset(); setAway(one); }}>{t('delete')}</Small>}
                        </Row>
                    ))}
                </ul>
            )}
            {makes && !!data.parts?.length && <Button isLoading={make.isPending} onClick={() => make.mutate()}>{t('data.make')}</Button>}
            {!!make.error && <p role='alert' className='gmodx-wrong'>{problem(make.error)}</p>}
            <Change open={back !== null} title={t('data.back_ask')} go={t('data.back')} state={data.state} must run={(api, restart) => api.send('post', 'data/back', { copy: back!.id, restart })} onClose={() => setBack(null)}>
                {back && <p>{exactly(back.at, locale)}</p>}
                <Quiet>{t('data.back_about')}</Quiet>
            </Change>
            <Ask open={away !== null} title={t('data.delete_ask')} go={t('delete')} danger pending={drop.isPending} error={drop.error} onClose={() => setAway(null)} onGo={() => drop.mutate()}>
                {away && <p>{exactly(away.at, locale)}</p>}
                <Quiet>{t('data.delete_about')}</Quiet>
            </Ask>
        </Card>
    );
}

const usual = (): Plan => ({ times: ['05:00'], days: [1, 2, 3, 4, 5, 6, 7], zone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC', minutes: 10, message: '', copy: false });

function Plans({ data }: { data: Facts }) {
    const { t, locale, problem } = useWords();
    const power = [useServerPermission('ext.garrysmod.restart'), useServerPermission('control.stop'), useServerPermission('control.start'), useServerPermission('control.restart')].every(Boolean);
    const copies = useCopies();
    const [plan, setPlan] = useState<Plan>(data.plan ?? usual);
    const [on, setOn] = useState(data.plan !== null);
    const [asks, setAsks] = useState(false);
    const save = useChange((api) => api.send<{ next: number | null }>('put', 'plan', on ? { on, ...plan, copy: plan.copy && copies } : { on }), ({ next }) => toast.success(next ? t('plan.saved', { time: clock(next, locale) }) : t('plan.saved_off')));
    const changed = on !== (data.plan !== null) || (on && JSON.stringify(plan) !== JSON.stringify(data.plan));
    useNavigationBlocker(() => changed && !save.isSuccess, { confirm: sure(t('leave_page')) });
    if (!power) return null;
    const put = (more: Partial<Plan>) => setPlan((old) => ({ ...old, ...more }));
    // 1 January 2024 was a Monday.
    const day = (n: number) => new Intl.DateTimeFormat(locale, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, n)));
    const good = !on || (plan.times.length > 0 && plan.days.length > 0 && plan.times.every((one) => /^\d\d:\d\d$/.test(one)) && new Set(plan.times).size === plan.times.length);
    return (
        <Card title={t('plan.title')}>
            <Quiet>{t('plan.about')}</Quiet>
            {data.note && <Alert type='warning'>{t(`stops.${data.note}`)}</Alert>}
            <Switch checked={on} onChange={setOn} label={t('plan.on')} />
            {on && (
                <div className='gmodx-ask'>
                    <div className='gmodx-line'>
                        <strong>{t('plan.times')}</strong>
                        {plan.times.map((time, at) => (
                            <div key={at} className='gmodx-time'>
                                <Input type='time' aria-label={t('plan.time', { count: at + 1 })} value={time} onChange={(event) => put({ times: plan.times.map((one, n) => (n === at ? event.target.value : one)) })} />
                                {plan.times.length > 1 && <Small onClick={() => put({ times: plan.times.filter((_, n) => n !== at) })}>{t('remove')}</Small>}
                            </div>
                        ))}
                        {plan.times.length < 12 && <Small onClick={() => put({ times: [...plan.times, ''] })}>{t('plan.more')}</Small>}
                        <Quiet>{t('plan.zone', { name: plan.zone })}</Quiet>
                    </div>
                    <div className='gmodx-line'>
                        <strong>{t('plan.days')}</strong>
                        <div className='gmodx-picks' role='group' aria-label={t('plan.days')}>
                            {[1, 2, 3, 4, 5, 6, 7].map((n) => <button key={n} type='button' aria-pressed={plan.days.includes(n)} onClick={() => put({ days: plan.days.includes(n) ? plan.days.filter((one) => one !== n) : [...plan.days, n].sort() })}>{day(n)}</button>)}
                        </div>
                    </div>
                    <Warning id='gmodx-plan' minutes={plan.minutes} message={plan.message} onMinutes={(minutes) => put({ minutes })} onMessage={(message) => put({ message })} />
                    {copies && <Switch checked={plan.copy} onChange={(copy) => put({ copy })} label={t('restart.copy')} />}
                </div>
            )}
            {data.next !== null && <Quiet>{t('plan.next_at', { time: clock(data.next, locale) })}</Quiet>}
            <div className='gmodx-row'>
                <Button disabled={!changed || !good} isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>
                {data.state === 'running' && <Small onClick={() => setAsks(true)}>{t('restart.title')}</Small>}
            </div>
            {!!save.error && <p role='alert' className='gmodx-wrong'>{problem(save.error)}</p>}
            <Restart open={asks} onClose={() => setAsks(false)} />
        </Card>
    );
}
