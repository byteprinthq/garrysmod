import { Button, Card, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Change as Made, type Errors as Wrong, type Overview as Facts } from './api';
import type { Go } from './Page';
import { Restart } from './Restart';
import { Ask, Dot, Name, Pending, Quiet, Row, Small } from './ui';
import { clock, exactly, gigabytes, listed, span, useWords } from './words';

/** Lua errors by the addon that throws them. The place in the file and the words of the game stay as they are, for its maker. */
function Errors() {
    const { t, problem } = useWords();
    const query = useRead<Wrong>('errors', 'errors');
    const [open, setOpen] = useState('');
    const data = query.data;
    return (
        <Card title={t('errors.title')}>
            {!data ? (query.error ? <p role='alert' className='gmodx-wrong'>{problem(query.error)}</p> : <Quiet>{t('errors.reading')}</Quiet>) : (
                <>
                    <Quiet>{t(data.logged ? 'errors.about_file' : 'errors.about')}</Quiet>
                    <ul className='gmodx-rows'>
                        {data.groups.length === 0 && <Row tone='good' title={t('errors.none')} />}
                        {data.groups.map((group) => {
                            const key = `${group.kind} ${group.name}`;
                            const why = [...new Set(group.errors.map((one) => one.why).filter((one) => one !== null))];
                            return (
                                <Row key={key} tone='bad' title={<Name>{group.name}</Name>} about={`${t(`errors.from_${group.kind}`)} ${t('errors.count', { count: group.count })} ${why.map((one) => t(`why.${one}`)).join(' ')}`} below={open === key && (
                                        <div className='gmodx-errors'>
                                            {group.errors.map((one) => (
                                                <div key={`${one.file}${one.line}${one.words}`} dir='ltr' className='gmodx-error gmodx-answer'>{`${one.file}:${one.line}\n${one.words}`}</div>
                                            ))}
                                            {group.more > 0 && <Quiet>{t('errors.and_more', { count: group.more })}</Quiet>}
                                        </div>
                                    )}>
                                    <Small aria-expanded={open === key} onClick={() => setOpen(open === key ? '' : key)}>{t(open === key ? 'errors.less' : 'errors.more')}</Small>
                                </Row>
                            );
                        })}
                    </ul>
                    <Small disabled={query.isFetching} onClick={() => void query.refetch()}>{t('errors.again')}</Small>
                </>
            )}
        </Card>
    );
}

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const start = useServerPermission('control.start');
    const stop = useServerPermission('control.stop');
    const again = useServerPermission('control.restart');
    const creates = useServerPermission('file.create');
    const updates = useServerPermission('file.update');
    const deletes = useServerPermission('file.delete');
    const speaks = useServerPermission('control.console');
    const writes = creates && updates;
    const restarts = useServerPermission('ext.garrysmod.restart') && start && stop && again;
    const areas: Record<string, boolean> = {
        maps: useServerPermission('ext.garrysmod.maps'),
        players: useServerPermission('ext.garrysmod.players'),
        settings: useServerPermission('ext.garrysmod.settings'),
        addons: useServerPermission('ext.garrysmod.addons'),
        admins: useServerPermission('ext.garrysmod.admins'),
        data: useServerPermission('ext.garrysmod.data'),
    };
    const query = useRead<Facts>('overview', 'overview', { every: 15_000 });
    const [undo, setUndo] = useState<Made | null>(null);
    const [asks, setAsks] = useState(false);
    const power = useChange((api) => api.power('start'));
    const back = useChange((api) => api.send('post', `undo/${undo!.id}`), () => {
        setUndo(null);
        toast.success(t('changes.back_done'));
    });
    const look = useChange(async (api) => api.client.setQueryData(api.key('overview'), await api.get<Facts>('overview', { new: 1 })));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const { look: seen, memory } = data;
    const quiet = running ? (speaks ? t('overview.no_answer') : '') : t('overview.off');
    const most = seen?.most ?? data.most;
    const map = seen?.map ?? data.map;
    return (
        <div className='gmodx-stack'>
            <dl className='gmodx-facts'>
                <div>
                    <dt>{t('overview.server')}</dt>
                    <dd><Dot tone={running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />{t(`state.${data.state}`)}</dd>
                    <Quiet>{seen?.name ? <Name>{seen.name}</Name> : running ? t('overview.up', { time: span(data.up / 60, locale) }) : ''}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.map')}</dt>
                    <dd>{map ? <Name>{map}</Name> : t('overview.unknown')}</dd>
                    <Quiet>{seen?.map ? (data.mode ? t('overview.mode', { name: data.mode }) : '') : data.map ? t('overview.at_start') : quiet}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.players')}</dt>
                    <dd>{!running ? '0' : !seen || seen.humans === null ? t('overview.unknown') : most ? t('overview.of', { count: seen.humans, most }) : String(seen.humans)}</dd>
                    <Quiet>{seen ? (seen.bots ? t('overview.bots', { count: seen.bots }) : '') : quiet}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.memory')}</dt>
                    <dd><bdi>{gigabytes(running ? memory.now : 0, locale)}</bdi></dd>
                    <Quiet>{memory.limit ? t('overview.limit', { most: gigabytes(memory.limit, locale) }) : t('overview.no_limit')}</Quiet>
                </div>
            </dl>

            <Card title={t('overview.now')}>
                {!data.reads ? <Quiet>{t('overview.no_files')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {data.problems.length === 0 && <Row tone='good' title={t('overview.fine')} />}
                        {data.problems.map((one) => (
                            <li key={one.word} className='gmodx-row'>
                                <Dot tone={one.level === 'bad' ? 'bad' : 'off'} />
                                <div className='gmodx-grow'>{t(`checks.${one.word}`, { name: one.name })}</div>
                                {one.to && areas[one.to] && <Small onClick={() => go(one.to!)}>{t('overview.look')}</Small>}
                            </li>
                        ))}
                    </ul>
                )}
                <div className='gmodx-row'>
                    {data.state === 'offline' && start && <Button isLoading={power.isPending} onClick={() => power.mutate()}>{t('overview.start')}</Button>}
                    {running && restarts && <Small onClick={() => setAsks(true)}>{t('restart.title')}</Small>}
                    {running && speaks && <Small disabled={look.isPending} onClick={() => look.mutate()}>{t('overview.ask')}</Small>}
                </div>
                {!!(power.error ?? look.error) && <p role='alert' className='gmodx-wrong'>{problem(power.error ?? look.error)}</p>}
            </Card>

            {data.reads && speaks && <Errors />}

            <Card title={t('overview.about')}>
                <dl className='gmodx-pairs'>
                    {data.address && <div><dt>{t('overview.address')}</dt><dd><bdi dir='ltr'>{data.address}</bdi></dd></div>}
                    <div><dt>{t('overview.version')}</dt><dd>{data.version ? <bdi dir='ltr'>{data.version}</bdi> : t('overview.unknown')}</dd></div>
                    {data.tickrate !== null && <div><dt>{t('start.tickrate')}</dt><dd>{data.tickrate}</dd></div>}
                    {data.next !== null && <div><dt>{t('plan.next')}</dt><dd>{clock(data.next, locale)}</dd></div>}
                </dl>
            </Card>

            <Card title={t('changes.title')}>
                {data.changes.length === 0 ? <Quiet>{t('changes.none')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {data.changes.map((one) => (
                            <Row key={one.id} title={<>{t(`change.${one.kind}`, { name: one.about.name ?? '' })}{one.undone && <span className='gmodx-tag'>{t('changes.undone')}</span>}</>} about={listed([exactly(one.at, locale), one.by ?? '', one.about.tag ?? ''].filter(Boolean), locale)}>
                                {!one.undone && areas[one.area] && writes && deletes && <Small onClick={() => { back.reset(); setUndo(one); }}>{t('changes.back')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>

            <Ask open={undo !== null} title={undo ? t('changes.ask') : ''} go={t('changes.back')} pending={back.isPending} error={back.error} onClose={() => setUndo(null)} onGo={() => back.mutate()}>
                {undo && <p>{t(`change.${undo.kind}`, { name: undo.about.name ?? '' })}</p>}
                <Quiet>{t(undo?.off ? 'changes.ask_off' : 'changes.ask_about')}</Quiet>
            </Ask>
            <Restart open={asks} onClose={() => setAsks(false)} />
        </div>
    );
}
