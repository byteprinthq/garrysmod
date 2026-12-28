import { Button, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Ban, type Bans as Banned, type People, type Player } from './api';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { exactly, listed, useWords } from './words';

function Say() {
    const { t, problem } = useWords();
    const [text, setText] = useState('');
    const say = useChange((api) => api.send('post', 'players/say', { text }), () => {
        setText('');
        toast.success(t('players.said'));
    });
    return (
        <form className='gmodx-bar' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
            <Input aria-label={t('players.say')} placeholder={t('players.say')} maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />
            <Button type='submit' isSecondary color='grey' className='gmodx-text' disabled={!text.trim()} isLoading={say.isPending}>{t('players.send')}</Button>
            {!!say.error && <p role='alert' className='gmodx-wrong'>{problem(say.error)}</p>}
        </form>
    );
}

export function Players() {
    const { t, locale, problem } = useWords();
    const reads = [useServerPermission('file.read'), useServerPermission('file.read-content')].every(Boolean);
    const query = useRead<People>('players', 'players', { every: 60_000 });
    const [doing, setDoing] = useState<Player | null>(null);
    const [banning, setBanning] = useState<Player | 'typed' | null>(null);
    const [reason, setReason] = useState('');
    const kick = useChange((api) => api.send<{ gone: boolean | null }>('post', 'players/kick', { id: doing!.id, name: doing!.name, reason }), ({ gone }) => {
        toast[gone === false ? 'error' : 'success'](t(gone === null ? 'players.kick_sent' : gone ? 'players.kicked' : 'players.still'));
        setDoing(null);
    });
    const look = useChange(async (api) => api.client.setQueryData(api.key('players'), await api.get<People>('players', { new: 1 })));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const people = data.status?.players ?? [];
    return (
        <div className='gmodx-stack'>
            <Card title={t('players.here')}>
                {!running ? <Quiet>{t('overview.off')}</Quiet> : data.raw !== null ? (
                    <>
                        <Quiet>{t('players.raw')}</Quiet>
                        <pre dir='ltr' className='gmodx-answer'>{data.raw}</pre>
                    </>
                ) : data.status === null ? <Quiet>{t('overview.no_answer')}</Quiet> : people.length === 0 ? <Quiet>{t('players.nobody')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {people.map((one) => (
                            <Row key={one.id} title={<Name>{one.name || String(one.id)}</Name>} about={one.bot ? t('players.bot') : listed([one.time !== null ? t('players.time', { time: one.time }) : '', one.ping !== null ? t('players.ping', { count: one.ping }) : '', one.steam ?? ''].filter(Boolean), locale)}>
                                <Small onClick={() => { kick.reset(); setReason(''); setDoing(one); }}>{t('players.kick')}</Small>
                                {reads && one.steam && <Small onClick={() => setBanning(one)}>{t('players.ban')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {running && <div className='gmodx-row'><Small disabled={look.isPending} onClick={() => look.mutate()}>{t('overview.ask')}</Small></div>}
                {running && <Say />}
                {!!look.error && <p role='alert' className='gmodx-wrong'>{problem(look.error)}</p>}
            </Card>
            {reads && <Bans onAdd={() => setBanning('typed')} />}
            <Ask open={doing !== null} title={doing ? t('players.kick_ask', { name: doing.name }) : ''} go={t('players.kick')} danger pending={kick.isPending} error={kick.error} onClose={() => setDoing(null)} onGo={() => kick.mutate()}>
                <Quiet>{t('players.kick_about')}</Quiet>
                <Line id='gmodx-reason' label={t('players.reason')}>
                    <Input id='gmodx-reason' maxLength={120} value={reason} onChange={(event) => setReason(event.target.value)} />
                </Line>
            </Ask>
            {banning !== null && <NewBan who={banning} running={running} onClose={() => setBanning(null)} />}
        </div>
    );
}

const SPANS = [0, 30, 60, 360, 1440, 4320, 10_080, 43_200];

function NewBan({ who, running, onClose }: { who: Player | 'typed'; running: boolean; onClose: () => void }) {
    const { t, locale } = useWords();
    const [typed, setTyped] = useState('');
    const [minutes, setMinutes] = useState(running ? 1440 : 0);
    const [reason, setReason] = useState('');
    const known = who !== 'typed';
    const ban = useChange((api) => api.send<{ said: string | null }>('post', 'players/ban', { who: known ? who.steam : typed, minutes, reason, ...(known ? { id: who.id, name: who.name } : {}) }), () => {
        toast.success(t('players.banned'));
        onClose();
    });
    const long = (count: number) => {
        const [value, unit] = count >= 1440 ? [count / 1440, 'day'] : count >= 60 ? [count / 60, 'hour'] : [count, 'minute'];
        return count === 0 ? t('players.for_ever') : new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'long' }).format(value);
    };
    return (
        <Ask open title={known ? t('players.ban_ask', { name: who.name }) : t('players.ban_new')} go={t('players.ban')} danger pending={ban.isPending} error={ban.error} disabled={!known && !typed.trim()} onClose={onClose} onGo={() => ban.mutate()}>
            {!known && <Line id='gmodx-who' label={t('admins.account')} help={t('admins.account_about')}><Input id='gmodx-who' dir='ltr' maxLength={200} value={typed} onChange={(event) => setTyped(event.target.value)} /></Line>}
            <Line id='gmodx-long' label={t('players.how_long')} help={running ? undefined : t('players.off_ever')}>
                <Select id='gmodx-long' value={String(minutes)} onChange={(one) => setMinutes(Number(one))} options={(running ? SPANS : [0]).map((one) => ({ value: String(one), label: long(one) }))} />
            </Line>
            <Line id='gmodx-why' label={t('players.reason')}><Input id='gmodx-why' maxLength={120} value={reason} onChange={(event) => setReason(event.target.value)} /></Line>
        </Ask>
    );
}

function Bans({ onAdd }: { onAdd: () => void }) {
    const { t, locale, problem } = useWords();
    const query = useRead<Banned>('bans', 'bans');
    const [search, setSearch] = useState('');
    const [free, setFree] = useState<Ban | null>(null);
    const unban = useChange((api) => api.send('post', 'players/unban', { steam: free!.steam }), () => { setFree(null); toast.success(t('players.unbanned')); });
    const data = query.data;
    const wanted = search.trim().toLowerCase();
    const shown = (data?.bans ?? []).filter((one) => `${one.steam} ${one.id} ${one.name ?? ''} ${one.reason ?? ''}`.toLowerCase().includes(wanted));
    return (
        <Card title={t('players.bans')}>
            {!data ? <Pending error={query.error} again={query.refetch} /> : (
                <>
                    <Quiet>{t(data.ulx ? 'players.bans_ulx' : 'players.bans_game')}</Quiet>
                    {!data.whole && <Quiet>{t('players.bans_part')}</Quiet>}
                    {data.bans.length > 8 && <div className='gmodx-bar'><Input type='search' aria-label={t('players.search')} placeholder={t('players.search')} value={search} onChange={(event) => setSearch(event.target.value)} /></div>}
                    {shown.length === 0 ? <Quiet>{t(data.bans.length ? 'settings.nothing' : 'players.no_bans')}</Quiet> : (
                        <ul className='gmodx-rows'>
                            {shown.slice(0, 200).map((one) => (
                                <Row key={one.steam} title={<Name>{one.name ?? one.id}</Name>} about={listed([one.until ? t('players.until', { time: exactly(new Date(one.until * 1000).toISOString(), locale) }) : t('players.for_ever'), one.reason ?? '', one.by ? t('players.by', { name: one.by }) : '', one.steam].filter(Boolean), locale)}>
                                    {(data.running || !data.ulx) && <Small onClick={() => { unban.reset(); setFree(one); }}>{t('players.unban')}</Small>}
                                </Row>
                            ))}
                        </ul>
                    )}
                    {shown.length > 200 && <Quiet>{t('players.too_many')}</Quiet>}
                    {(data.running || !data.ulx) ? <Small onClick={onAdd}>{t('players.ban_new')}</Small> : <Quiet>{t('players.ulx_off')}</Quiet>}
                </>
            )}
            <Ask open={free !== null} title={t('players.unban_ask', { name: free?.name ?? free?.id ?? '' })} go={t('players.unban')} pending={unban.isPending} error={unban.error} onClose={() => setFree(null)} onGo={() => unban.mutate()}>
                <Quiet>{t('players.unban_about')}</Quiet>
            </Ask>
        </Card>
    );
}
