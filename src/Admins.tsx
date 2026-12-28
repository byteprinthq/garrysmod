import { Alert, Button, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Admins as Facts, type Group } from './api';
import { Change } from './Changing';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';

const STOCK = ['user', 'admin', 'superadmin'];
type Person = { steam: string; name: string; group: string };

export function Admins() {
    const { t } = useWords();
    const query = useRead<Facts>('admins', 'admins');
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    return (
        <div className='gmodx-stack'>
            {data.ulx && data.ulib ? (!data.begun ? <Card title={t('admins.people')}><Quiet>{t('admins.first_start')}</Quiet></Card> : <Ulx data={data} />) : (
                <>
                    <Missing data={data} />
                    <Own data={data} />
                </>
            )}
        </div>
    );
}

function Missing({ data }: { data: Facts }) {
    const { t } = useWords();
    const fetches = [useServerPermission('ext.garrysmod.addons'), useServerPermission('file.create'), useServerPermission('file.update'), useServerPermission('file.delete'), useServerPermission('file.archive')].every(Boolean);
    const [open, setOpen] = useState(false);
    return (
        <Card title={t('admins.ulx')}>
            <Quiet>{t(data.ulx ? 'admins.no_ulib' : data.ulib ? 'admins.no_ulx' : 'admins.neither')}</Quiet>
            {fetches && data.online && data.ulx !== 'workshop' && data.ulib !== 'workshop' && <Button onClick={() => setOpen(true)}>{t('admins.install')}</Button>}
            <Change open={open} title={t('addons.install_ask', { name: 'ULib, ULX' })} go={t('addons.install')} state={data.state} must={false} run={(api, restart) => api.send('post', 'addons/program', { what: 'ulx', restart })} onClose={() => setOpen(false)}>
                <p>{t('admins.install_about')}</p>
            </Change>
        </Card>
    );
}

/** One account and its group, for both kinds of admins. */
function Edit({ start, groups, own, onClose, run }: { start: Person | null; groups: string[]; own: boolean; onClose: () => void; run: (person: Person) => Promise<unknown> }) {
    const { t } = useWords();
    const [person, setPerson] = useState<Person>(start ?? { steam: '', name: '', group: groups[0] ?? 'admin' });
    const save = useChange(() => run(person), () => {
        toast.success(t(own ? 'admins.saved_own' : 'saved'));
        onClose();
    });
    return (
        <Ask open title={t(start ? 'admins.edit' : 'admins.add')} go={t('save')} pending={save.isPending} error={save.error} disabled={!person.steam.trim()} onClose={onClose} onGo={() => save.mutate()}>
            {start ? <p><Name>{start.name || start.steam}</Name></p> : (
                <Line id='gmodx-account' label={t('admins.account')} help={t('admins.account_about')}><Input id='gmodx-account' dir='ltr' maxLength={200} value={person.steam} onChange={(event) => setPerson({ ...person, steam: event.target.value })} /></Line>
            )}
            {own && !start && <Line id='gmodx-name' label={t('admins.name')}><Input id='gmodx-name' maxLength={60} value={person.name} onChange={(event) => setPerson({ ...person, name: event.target.value })} /></Line>}
            <Line id='gmodx-group' label={t('admins.group')}><Select id='gmodx-group' value={person.group} onChange={(one) => setPerson({ ...person, group: String(one) })} options={groups.map((one) => ({ value: one, label: one }))} /></Line>
        </Ask>
    );
}

/** The two groups the game knows by itself. */
function Own({ data }: { data: Facts }) {
    const { t, locale, problem } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const [open, setOpen] = useState<Person | 'new' | null>(null);
    const put = useChange((api, one: { steam: string; name: string; group: string | null }) => api.send('put', 'admins/own', { ...one, sum: data.sum }), (_, one) => one.group === null && toast.success(t('admins.saved_own')));
    if (!data.own) return <p role='alert' className='gmodx-wrong'>{t('stops.unreadable')}</p>;
    return (
        <Card title={t('admins.own')}>
            <Quiet>{t('admins.own_about')}</Quiet>
            {data.own.length === 0 ? <Quiet>{t('admins.nobody')}</Quiet> : (
                <ul className='gmodx-rows'>
                    {data.own.map((one) => (
                        <Row key={one.steam} title={<Name>{one.name}</Name>} exact about={listed([one.group, one.steam], locale)}>
                            {writes && <Small onClick={() => setOpen(one)}>{t('admins.edit')}</Small>}
                            {writes && <Small disabled={put.isPending} onClick={() => put.mutate({ steam: one.steam, name: one.name, group: null })}>{t('remove')}</Small>}
                        </Row>
                    ))}
                </ul>
            )}
            {writes && <Small onClick={() => setOpen('new')}>{t('admins.add')}</Small>}
            {!!put.error && open === null && <p role='alert' className='gmodx-wrong'>{problem(put.error)}</p>}
            {open !== null && <Edit own start={open === 'new' ? null : open} groups={['superadmin', 'admin']} onClose={() => { put.reset(); setOpen(null); }} run={(one) => put.mutateAsync(one)} />}
        </Card>
    );
}

function Ulx({ data }: { data: Facts }) {
    const { t, locale, problem } = useWords();
    const speaks = useServerPermission('control.console');
    const may = speaks && data.state === 'running';
    const [open, setOpen] = useState<Person | 'new' | null>(null);
    const [group, setGroup] = useState<Group | 'new' | null>(null);
    const [out, setOut] = useState<string | null>(null);
    const user = useChange((api, one: { steam: string; group: string | null }) => api.send<{ said: string }>('put', 'admins/user', one), ({ said }, one) => one.group === null && toast.success(said || t('saved')));
    const groups = data.groups ?? [];
    const names = groups.map((one) => one.name).filter((one) => one !== 'user');
    const drop = useChange((api) => api.send('post', 'admins/group/delete', { name: out }), () => { setOut(null); toast.success(t('saved')); });
    return (
        <>
            {!may && <Alert type='info'>{t(speaks ? 'admins.needs_running' : 'admins.needs_console')}</Alert>}
            <Card title={t('admins.people')}>
                <Quiet>{t('admins.people_about')}</Quiet>
                {data.stop && <p role='alert' className='gmodx-wrong'>{t(`stops.${data.stop}`)}</p>}
                {data.people && (data.people.length === 0 ? <Quiet>{t('admins.nobody')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {data.people.map((one) => (
                            <Row key={one.id} title={<Name>{one.name || one.id}</Name>} exact about={listed([one.group, one.steam ?? one.id, one.allow.length ? t('admins.more', { count: one.allow.length }) : '', one.deny.length ? t('admins.less', { count: one.deny.length }) : ''].filter(Boolean), locale)}>
                                {may && one.steam && <Small onClick={() => { user.reset(); setOpen({ steam: one.steam!, name: one.name, group: one.group }); }}>{t('admins.edit')}</Small>}
                                {may && one.steam && <Small disabled={user.isPending} onClick={() => user.mutate({ steam: one.steam!, group: null })}>{t('remove')}</Small>}
                            </Row>
                        ))}
                    </ul>
                ))}
                {may && <Small onClick={() => { user.reset(); setOpen('new'); }}>{t('admins.add')}</Small>}
                {!!user.error && open === null && <p role='alert' className='gmodx-wrong'>{problem(user.error)}</p>}
            </Card>
            <Card title={t('admins.groups')}>
                <Quiet>{t('admins.groups_about')}</Quiet>
                {data.groups === null ? <p role='alert' className='gmodx-wrong'>{t('stops.unreadable')}</p> : (
                    <ul className='gmodx-rows'>
                        {groups.map((one) => (
                            <Row key={one.name} title={<Name>{one.name}</Name>} about={listed([one.inherit ? t('admins.inherits', { name: one.inherit }) : '', t('admins.rights', { count: one.allow.length })].filter(Boolean), locale)}>
                                <Small onClick={() => setGroup(one)}>{t('admins.show')}</Small>
                                {may && !STOCK.includes(one.name.toLowerCase()) && <Small onClick={() => { drop.reset(); setOut(one.name); }}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {may && data.groups && <Small onClick={() => setGroup('new')}>{t('admins.add_group')}</Small>}
            </Card>
            {open !== null && <Edit own={false} start={open === 'new' ? null : open} groups={names} onClose={() => setOpen(null)} run={(one) => user.mutateAsync(one)} />}
            {group === 'new' && <NewGroup groups={groups.map((one) => one.name)} onClose={() => setGroup(null)} />}
            {group !== null && group !== 'new' && <Rights group={groups.find((one) => one.name === group.name) ?? group} may={may} onClose={() => setGroup(null)} />}
            <Ask open={out !== null} title={t('admins.group_ask', { name: out ?? '' })} go={t('delete')} danger pending={drop.isPending} error={drop.error} onClose={() => setOut(null)} onGo={() => drop.mutate()}>
                <Quiet>{t('admins.group_ask_about')}</Quiet>
            </Ask>
        </>
    );
}

function NewGroup({ groups, onClose }: { groups: string[]; onClose: () => void }) {
    const { t } = useWords();
    const [name, setName] = useState('');
    const [inherit, setInherit] = useState('user');
    const make = useChange((api) => api.send('post', 'admins/group', { name, inherit }), () => { toast.success(t('saved')); onClose(); });
    return (
        <Ask open title={t('admins.add_group')} go={t('save')} pending={make.isPending} error={make.error} disabled={!name.trim()} onClose={onClose} onGo={() => make.mutate()}>
            <Line id='gmodx-new' label={t('admins.group_name')}><Input id='gmodx-new' maxLength={60} value={name} onChange={(event) => setName(event.target.value)} /></Line>
            <Line id='gmodx-inherit' label={t('admins.inherit')} help={t('admins.inherit_about')}><Select id='gmodx-inherit' value={inherit} onChange={(one) => setInherit(String(one))} options={[...new Set(['user', ...groups])].map((one) => ({ value: one, label: one }))} /></Line>
        </Ask>
    );
}

function Rights({ group, may, onClose }: { group: Group; may: boolean; onClose: () => void }) {
    const { t } = useWords();
    const [what, setWhat] = useState('');
    const allow = useChange((api, one: { what: string; on: boolean }) => api.send('put', 'admins/allow', { group: group.name, ...one }), (_, one) => { setWhat(''); toast.success(t(one.on ? 'admins.allowed' : 'admins.denied', { name: one.what })); });
    return (
        <Ask open title={t('admins.rights_of', { name: group.name })} go={t('admins.allow')} pending={allow.isPending} error={allow.error} disabled={!may || !what.trim()} onClose={onClose} onGo={() => allow.mutate({ what: what.trim(), on: true })}>
            <div className='gmodx-scroll'>
                {group.allow.length === 0 ? <Quiet>{t('admins.no_rights')}</Quiet> : (
                    <ul className='gmodx-rows'>
                        {group.allow.map((one) => <Row key={one} title={<bdi dir='ltr'>{one}</bdi>}>{may && <Small disabled={allow.isPending} onClick={() => allow.mutate({ what: one, on: false })}>{t('remove')}</Small>}</Row>)}
                    </ul>
                )}
            </div>
            {may && <Line id='gmodx-what' label={t('admins.right')} help={t('admins.right_about')}><Input id='gmodx-what' dir='ltr' maxLength={60} placeholder='ulx kick' value={what} onChange={(event) => setWhat(event.target.value)} /></Line>}
        </Ask>
    );
}
