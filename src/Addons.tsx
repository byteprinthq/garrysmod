import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Addons as Facts, type Api, type From, type Item, type Workshop as Shop } from './api';
import { Change } from './Changing';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { updateOf } from './update';
import { Upload } from './Upload';
import { ago, apart, listed, size, useWords } from './words';

type Doing = { do: 'darkrp' } | { do: 'file'; name: string } | { do: 'address'; name: string; asset: string | null };

export function Addons() {
    const { t, locale } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const deletes = useServerPermission('file.delete');
    const archives = useServerPermission('file.archive');
    const fetches = writes && deletes && archives;
    const query = useRead<Facts>('addons', 'addons');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [use, setUse] = useState(true);
    const [found, setFound] = useState<Found | null>(null);
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const run = (api: Api, restart: boolean) =>
        doing?.do === 'darkrp' ? api.send('post', 'addons/program', { what: 'darkrp', use: use && data.mode_open, restart })
        : doing?.do === 'file' ? api.send('post', 'addons/install', { file: doing.name, restart })
        : api.send('post', 'addons/install', { address: doing!.name, asset: (doing as { asset: string | null }).asset, restart });
    return (
        <div className='gmodx-stack'>
            <WorkshopPart data={data} writes={writes} />
            <Folders data={data} writes={writes} deletes={deletes} onUpdate={fetches && data.online ? (address, asset) => setDoing({ do: 'address', name: address, asset }) : undefined} onFound={setFound} />
            {fetches && <Add data={data} found={found} setFound={setFound} onGo={setDoing} />}
            <Card title={t('modes.title')}>
                <Quiet>{t('modes.about')}</Quiet>
                <ul className='gmodx-rows'>
                    {data.modes.map((one) => <Row key={one.name} tone={one.name === data.mode ? 'good' : undefined} title={<Name>{one.title}</Name>} exact about={listed([one.name, one.stock ? t('modes.stock') : one.from ? t('maps.kind_addon', { name: one.from }) : '', one.name === data.mode ? t('modes.now') : ''].filter(Boolean), locale)} />)}
                    {!data.modes.some((one) => one.name.toLowerCase() === 'darkrp') && fetches && data.online && <Row title={<bdi>DarkRP</bdi>} about={t('modes.darkrp')}><Small onClick={() => setDoing({ do: 'darkrp' })}>{t('addons.install')}</Small></Row>}
                </ul>
            </Card>
            <Change open={doing !== null} title={t('addons.install_ask', { name: doing?.do === 'darkrp' ? 'DarkRP' : (doing?.name.replace('https://github.com/', '') ?? '') })} go={t('addons.install')} state={data.state} must={false} run={run} onClose={() => { setDoing(null); setFound(null); }}>
                <p>{t(doing?.do === 'darkrp' ? 'modes.darkrp_about' : 'addons.install_about')}</p>
                {doing?.do === 'darkrp' && data.mode_open && <Switch checked={use} onChange={setUse} label={t('modes.use')} />}
            </Change>
        </div>
    );
}

function WorkshopPart({ data, writes }: { data: Facts; writes: boolean }) {
    const { t, locale, problem } = useWords();
    const starts = useServerPermission('startup.update');
    const query = useRead<Shop>('workshop', 'addons/workshop');
    const [typed, setTyped] = useState(data.collection.id ?? '');
    const [single, setSingle] = useState('');
    const [extra, setExtra] = useState('');
    const [all, setAll] = useState(false);
    const collect = useChange((api) => api.send('put', 'addons/collection', { typed }), () => toast.success(t('start.saved')));
    const singles = useChange((api, ids: string[]) => api.send('put', 'addons/singles', { ids, sum: data.singles.sum }), () => { setSingle(''); toast.success(t('shop.next')); });
    const downloads = useChange((api, ids: string[]) => api.send('put', 'addons/downloads', { ids, sum: data.downloads.sum }), () => { setExtra(''); toast.success(t('shop.list_saved')); });
    const look = useChange((api) => api.send<{ left: number }>('post', 'addons/look'), ({ left }) => toast.success(left ? t('shop.looked_part', { count: left }) : t('shop.looked')));
    const again = useChange(async (api) => api.client.setQueryData(api.key('workshop'), await api.get<Shop>('addons/workshop', { new: 1 })));
    const wrong = (error: unknown) => !!error && <p role='alert' className='gmodx-wrong'>{problem(error)}</p>;
    const items = query.data?.items ?? [];
    const loaded = items.filter((one) => one.collection || one.single);
    const missing = loaded.filter((one) => one.content === true && !one.listed);
    const unknown = loaded.filter((one) => one.content === null).length;
    const alone = data.folders.filter((one) => one.on && one.content);
    const ours = data.downloads.ids;
    const title = (one: Item) => one.item?.title || one.id;
    const about = (one: Item) => (one.item ? `${listed([size(one.item.size, locale), ...one.item.tags].filter(Boolean), locale)}${one.item.text ? `. ${apart(one.item.text, locale)}` : ''}` : one.known ? t('shop.item_gone') : one.id);
    const byId = new Map(items.map((one) => [one.id, one]));
    const shown = all ? loaded : loaded.slice(0, 12);
    return (
        <>
            <Card title={t('shop.title')}>
                <Quiet>{t('shop.about')}</Quiet>
                {data.collection.id !== null || data.collection.open ? (
                    <form className='gmodx-bar' onSubmit={(event) => { event.preventDefault(); collect.mutate(); }}>
                        <Input dir='ltr' aria-label={t('shop.collection')} placeholder={t('shop.collection')} maxLength={300} disabled={!data.collection.open || !starts} value={typed} onChange={(event) => setTyped(event.target.value)} />
                        {data.collection.open && starts && <Small type='submit' disabled={typed.trim() === (data.collection.id ?? '') || collect.isPending}>{t('save')}</Small>}
                    </form>
                ) : <Quiet>{t('shop.no_variable')}</Quiet>}
                {wrong(collect.error)}
                {query.data?.gone && <p role='alert' className='gmodx-wrong'>{t('stops.no_collection')}</p>}
                {query.data?.stop && <Quiet>{t(`stops.${query.data.stop}`)}</Quiet>}
                {query.isLoading ? <Quiet>{t('shop.asking')}</Quiet> : query.error ? wrong(query.error) : loaded.length === 0 ? <Quiet>{t('shop.none')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {shown.map((one) => (
                            <Row key={one.id} tone={one.known && !one.item ? 'bad' : undefined} title={<a className='gmodx-link' href={`https://steamcommunity.com/sharedfiles/filedetails/?id=${one.id}`} target='_blank' rel='noreferrer noopener'><Name>{title(one)}</Name></a>} about={about(one)}>
                                {one.single && writes && data.singles.ids && <Small disabled={singles.isPending} onClick={() => singles.mutate(data.singles.ids!.filter((id) => id !== one.id))}>{t('remove')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {loaded.length > 12 && <Small onClick={() => setAll(!all)}>{all ? t('shop.fewer') : t('shop.all', { count: loaded.length })}</Small>}
                {writes && (data.singles.ids === null ? <Quiet>{t('shop.singles_foreign')}</Quiet> : (
                    <form className='gmodx-bar' onSubmit={(event) => { event.preventDefault(); singles.mutate([...data.singles.ids!, single.trim()]); }}>
                        <Input dir='ltr' aria-label={t('shop.single')} placeholder={t('shop.single')} maxLength={300} value={single} onChange={(event) => setSingle(event.target.value)} />
                        <Small type='submit' disabled={!single.trim() || singles.isPending}>{t('shop.add')}</Small>
                    </form>
                ))}
                <Quiet>{t(data.singles.old ? 'shop.singles_old' : 'shop.singles_about')}</Quiet>
                {wrong(singles.error)}
                {data.online && loaded.length > 0 && <Small disabled={again.isPending} onClick={() => again.mutate()}>{t('shop.again')}</Small>}
                {wrong(again.error)}
            </Card>

            <Card title={t('content.title')}>
                <Quiet>{t('content.about')}</Quiet>
                <ul className='gmodx-rows'>
                    {missing.length > 0 && (
                        <Row tone='bad' title={t('content.missing', { count: missing.length })} exact about={listed(missing.slice(0, 8).map(title), locale)}>
                            {writes && ours && <Small disabled={downloads.isPending} onClick={() => downloads.mutate([...new Set([...ours, ...missing.map((one) => one.id)])])}>{t('content.add_all')}</Small>}
                        </Row>
                    )}
                    {loaded.length > 0 && missing.length === 0 && unknown === 0 && <Row tone='good' title={t('content.fine')} />}
                    {unknown > 0 && <Row tone='off' title={t('content.unknown', { count: unknown })} about={t('content.unknown_about')} />}
                    {alone.length > 0 && !data.fast && <Row tone='warn' title={t('content.folders', { count: alone.length })} exact about={`${listed(alone.slice(0, 8).map((one) => one.name), locale)}. ${t('content.folders_about')}`} />}
                </ul>
                {loaded.length > 0 && <Small disabled={look.isPending} onClick={() => look.mutate()}>{t('content.look')}</Small>}
                {wrong(look.error)}
                {ours === null ? <Quiet>{t('stops.not_ours')}</Quiet> : (
                    <>
                        {ours.length > 0 && (
                            <ul className='gmodx-rows'>
                                {ours.map((id) => (
                                    <Row key={id} title={<Name>{byId.get(id)?.item?.title || id}</Name>} about={byId.get(id)?.item ? size(byId.get(id)!.item!.size, locale) : undefined}>
                                        {writes && <Small disabled={downloads.isPending} onClick={() => downloads.mutate(ours.filter((one) => one !== id))}>{t('remove')}</Small>}
                                    </Row>
                                ))}
                            </ul>
                        )}
                        {writes && (
                            <form className='gmodx-bar' onSubmit={(event) => { event.preventDefault(); downloads.mutate([...ours, extra.trim()]); }}>
                                <Input dir='ltr' aria-label={t('content.one')} placeholder={t('content.one')} maxLength={300} value={extra} onChange={(event) => setExtra(event.target.value)} />
                                <Small type='submit' disabled={!extra.trim() || downloads.isPending}>{t('shop.add')}</Small>
                            </form>
                        )}
                    </>
                )}
                {data.downloads.others.length > 0 && <Quiet>{t('content.others', { count: data.downloads.others.length })}</Quiet>}
                {wrong(downloads.error)}
            </Card>
        </>
    );
}

function Folders({ data, writes, deletes, onUpdate, onFound }: { data: Facts; writes: boolean; deletes: boolean; onUpdate?: (address: string, asset: string | null) => void; onFound: (found: Found) => void }) {
    const { t, locale, problem } = useWords();
    const [drop, setDrop] = useState<string | null>(null);
    const [newest, setNewest] = useState<Record<string, string> | null>(null);
    const news = useChange((api) => api.get<{ newest: Record<string, string> }>('addons/news'), (found) => setNewest(found.newest));
    const turn = useChange((api, one: { name: string; on: boolean }) => api.send('put', 'addons/turn', one), (_, one) => toast.success(t(one.on ? 'addons.turned_on' : 'addons.turned_off')));
    const away = useChange((api) => api.send('post', 'addons/delete', { name: drop }), () => { setDrop(null); toast.success(t('addons.deleted')); });
    // What came from a release is brought up to date from a release, never from the source: with several files the person chooses.
    const find = useChange((api, address: string) => api.send<Omit<Found, 'address'>>('post', 'addons/find', { address }), (one, address) => {
        const takes = updateOf({}, one.assets);
        if (typeof takes === 'object') return onUpdate?.(address, takes.asset);
        onFound({ ...one, address });
        requestAnimationFrame(() => document.getElementById('gmodx-asset')?.scrollIntoView({ block: 'center' }));
    });
    const update = (one: NonNullable<From>) => {
        const address = `https://github.com/${one.repo}`;
        const takes = updateOf(one);
        if (typeof takes === 'object') onUpdate?.(address, takes.asset);
        else find.mutate(address);
    };
    const from = (one: From, name: string) => {
        const next = newest?.[name];
        return one?.repo ? listed([one.repo, one.tag ?? '', next ? (next === one.tag ? t('addons.newest') : t('addons.newer', { tag: next })) : ''].filter(Boolean), locale) : '';
    };
    return (
        <Card title={t('addons.folders')}>
            <Quiet>{t('addons.folders_about')}</Quiet>
            {data.folders.length === 0 ? <Quiet>{t('addons.none')}</Quiet> : (
                <ul className='gmodx-rows'>
                    {data.folders.map((one) => (
                        <Row key={`${one.name}${one.on}`} tone={!one.on ? 'off' : one.whole ? 'good' : 'bad'} title={<Name>{one.name}</Name>} about={listed([t(one.on ? 'on' : 'off'), from(one.from, one.name), one.whole ? '' : t('addons.broken'), one.big ? t('addons.big') : ''].filter(Boolean), locale)}>
                            {writes && <Small disabled={turn.isPending} onClick={() => turn.mutate({ name: one.name, on: !one.on })}>{t(one.on ? 'addons.turn_off' : 'addons.turn_on')}</Small>}
                            {/* The settings of DarkRP are in its own addon: a new one would put them aside. */}
                            {onUpdate && one.from?.repo && one.name !== 'darkrpmodification' && newest?.[one.name] && newest[one.name] !== one.from.tag && <Small disabled={find.isPending} onClick={() => update(one.from!)}>{t('addons.update')}</Small>}
                            {writes && deletes && <Small onClick={() => { away.reset(); setDrop(one.name); }}>{t('delete')}</Small>}
                        </Row>
                    ))}
                </ul>
            )}
            {data.online && data.folders.some((one) => one.from?.repo) && <Small disabled={news.isPending} onClick={() => news.mutate()}>{t('addons.look')}</Small>}
            {!!(turn.error ?? news.error ?? find.error) && <p role='alert' className='gmodx-wrong'>{problem(turn.error ?? news.error ?? find.error)}</p>}
            <Ask open={drop !== null} title={t('addons.delete_ask', { name: drop ?? '' })} go={t('delete')} danger pending={away.isPending} error={away.error} onClose={() => setDrop(null)} onGo={() => away.mutate()}>
                <p>{t('addons.delete_about')}</p>
            </Ask>
        </Card>
    );
}

type Found = { address: string; repo: string; tag: string | null; assets: { name: string; size: number; sum: boolean }[] };

function Add({ data, found, setFound, onGo }: { data: Facts; found: Found | null; setFound: (found: Found | null) => void; onGo: (doing: Doing) => void }) {
    const { t, locale, problem } = useWords();
    const [address, setAddress] = useState('');
    const [picked, setAsset] = useState<string | null>(null);
    const asset = picked ?? found?.assets[0]?.name ?? '';
    const find = useChange((api, at: string) => api.send<Omit<Found, 'address'>>('post', 'addons/find', { address: at }), (one, at) => { setFound({ ...one, address: at }); setAsset(null); });
    const forget = useChange((api, file: string) => api.send('post', 'addons/forget', { file }));
    const wrong = find.error ?? forget.error;
    return (
        <Card title={t('addons.add')}>
            <Quiet>{t('addons.add_about')}</Quiet>
            {data.online ? (
                <form className='gmodx-bar' onSubmit={(event) => { event.preventDefault(); setFound(null); find.mutate(address.trim()); }}>
                    <Input dir='ltr' aria-label={t('addons.address')} placeholder='https://github.com/owner/addon' maxLength={300} value={address} onChange={(event) => setAddress(event.target.value)} />
                    <Small type='submit' disabled={!address.trim() || find.isPending}>{t('addons.find')}</Small>
                </form>
            ) : <Quiet>{t('stops.online_off')}</Quiet>}
            {found && (
                <div className='gmodx-ask'>
                    <Line id='gmodx-asset' label={found.assets.length ? t('addons.asset', { tag: found.tag ?? '' }) : t('addons.no_asset')} help={t(!asset ? 'addons.source_about' : found.assets.find((one) => one.name === asset)?.sum ? 'addons.sum' : 'addons.no_sum')}>
                        <Select id='gmodx-asset' value={asset} onChange={(one) => setAsset(String(one))} options={[...found.assets.map((one) => ({ value: one.name, label: `${one.name} (${size(one.size, locale)})` })), { value: '', label: t('addons.source') }]} />
                    </Line>
                    <Button onClick={() => onGo({ do: 'address', name: found.address, asset: asset || null })}>{t('addons.install')}</Button>
                </div>
            )}
            {data.arrivals.length > 0 && (
                <ul className='gmodx-rows'>
                    {data.arrivals.map((one) => (
                        <Row key={one.name} title={<Name>{one.name}</Name>} about={listed([size(one.size, locale), ago(one.changed, locale)], locale)}>
                            <Small onClick={() => onGo({ do: 'file', name: one.name })}>{t('addons.install')}</Small>
                            <Small disabled={forget.isPending} onClick={() => forget.mutate(one.name)}>{t('delete')}</Small>
                        </Row>
                    ))}
                </ul>
            )}
            {!!wrong && <p role='alert' className='gmodx-wrong'>{problem(wrong)}</p>}
            <Upload end='zip' label={t('addons.upload')} />
        </Card>
    );
}
