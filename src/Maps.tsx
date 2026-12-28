import { Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Maps as Facts } from './api';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { Upload } from './Upload';
import { ago, listed, size, useWords } from './words';

export function Maps() {
    const { t, locale, problem } = useWords();
    const speaks = useServerPermission('control.console');
    const writes = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const deletes = useServerPermission('file.delete');
    const query = useRead<Facts>('maps', 'maps');
    const [ask, setAsk] = useState<string | null>(null);
    const [away, setAway] = useState<string | null>(null);
    const [mode, setMode] = useState('');
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [atStart, setAtStart] = useState(false);
    const change = useChange((api) => api.send<{ now: string | null; kept: boolean | null }>('post', 'maps', { map: ask, mode: mode || null, start: atStart }), (data) => {
        setAsk(null);
        toast.success(data.now ? t('maps.now', { name: data.now }) : t('maps.sent'));
        if (data.kept === false) toast.error(t('maps.not_kept'));
    });
    const drop = useChange((api) => api.send('post', 'maps/delete', { map: away }), () => { setAway(null); toast.success(t('maps.deleted')); });
    const take = useChange((api, file: string) => api.send('post', 'maps/take', { file }), () => toast.success(t('maps.taken')));
    const forget = useChange((api, file: string) => api.send('post', 'addons/forget', { file }));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const wanted = search.trim().toLowerCase();
    const shown = data.maps.filter((one) => one.name.toLowerCase().includes(wanted));
    const begin = (name: string) => { change.reset(); setMode(''); setAtStart(false); setAsk(name); };
    return (
        <div className='gmodx-stack'>
            <Card title={t('maps.list')}>
                <Quiet>{running ? (data.now ? t('maps.now', { name: data.now }) : t('overview.no_answer')) : t('overview.off')}</Quiet>
                {data.maps.length > 8 && <div className='gmodx-bar'><Input type='search' aria-label={t('maps.search')} placeholder={t('maps.search')} value={search} onChange={(event) => setSearch(event.target.value)} /></div>}
                {shown.length === 0 ? <Quiet>{t(data.maps.length ? 'settings.nothing' : 'maps.none')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {shown.map((one) => (
                            <Row key={one.name} tone={one.name === data.now ? 'good' : undefined} title={<Name>{one.name}</Name>} about={listed([t(`maps.kind_${one.kind}`, { name: one.from ?? '' }), one.size !== null ? size(one.size, locale) : '', one.name === data.start.map ? t('maps.is_start') : ''].filter(Boolean), locale)}>
                                {speaks && running && <Small onClick={() => begin(one.name)}>{t('maps.go')}</Small>}
                                {one.kind === 'own' && writes && deletes && <Small onClick={() => { drop.reset(); setAway(one.name); }}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>
            {speaks && (
                <Card title={t('maps.other')}>
                    <Quiet>{t('maps.other_about')}</Quiet>
                    <form className='gmodx-bar' onSubmit={(event) => { event.preventDefault(); begin(typed.trim()); }}>
                        <Input dir='ltr' aria-label={t('overview.map')} placeholder='gm_construct' maxLength={64} value={typed} onChange={(event) => setTyped(event.target.value)} />
                        <Small type='submit' disabled={!running || !/^\w[\w.-]*$/.test(typed.trim())}>{t('maps.go')}</Small>
                    </form>
                </Card>
            )}
            {writes && (
                <Card title={t('maps.add')}>
                    <Quiet>{t('maps.add_about')}</Quiet>
                    {data.arrivals.length > 0 && (
                        <ul className='gmodx-rows'>
                            {data.arrivals.map((one) => (
                                <Row key={one.name} title={<Name>{one.name}</Name>} about={listed([size(one.size, locale), ago(one.changed, locale)], locale)}>
                                    <Small disabled={take.isPending} onClick={() => take.mutate(one.name)}>{t('maps.take')}</Small>
                                    {deletes && <Small disabled={forget.isPending} onClick={() => forget.mutate(one.name)}>{t('delete')}</Small>}
                                </Row>
                            ))}
                        </ul>
                    )}
                    {!!(take.error ?? forget.error) && <p role='alert' className='gmodx-wrong'>{problem(take.error ?? forget.error)}</p>}
                    <Upload end='bsp' label={t('maps.upload')} />
                </Card>
            )}
            <Ask open={ask !== null} title={t('maps.ask', { name: ask ?? '' })} go={t('maps.go')} pending={change.isPending} error={change.error} onClose={() => setAsk(null)} onGo={() => change.mutate()}>
                <Quiet>{t('maps.ask_about')}</Quiet>
                <Line id='gmodx-mode' label={t('start.gamemode')} help={mode ? t('maps.mode_about') : undefined}>
                    <Select id='gmodx-mode' value={mode} onChange={(one) => setMode(String(one))} options={[{ value: '', label: t('maps.same_mode') }, ...data.modes.map((one) => ({ value: one.name, label: one.title }))]} />
                </Line>
                {data.start.open && <Switch checked={atStart} onChange={setAtStart} label={t('maps.at_start')} />}
            </Ask>
            <Ask open={away !== null} title={t('maps.delete_ask', { name: away ?? '' })} go={t('delete')} danger pending={drop.isPending} error={drop.error} onClose={() => setAway(null)} onGo={() => drop.mutate()}>
                <Quiet>{t('addons.delete_about')}</Quiet>
            </Ask>
        </div>
    );
}
