import { Alert, Button, Card, Input, Select, Switch, toast, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useChange, useRead, type Row, type Sheet, type StartName } from './api';
import { Line, Pending, Quiet, Small } from './ui';
import { useWords } from './words';

const GROUPS = ['server', 'play', 'limits', 'voice', 'safety', 'network'];
const wrong = (row: Row, value: string | null) => value !== null && row.kind === 'number' && (!/^\d{1,9}$/.test(value) || Number(value) < (row.min ?? 0) || Number(value) > (row.max ?? Infinity));

function Field({ row, value, disabled, onChange }: { row: Row; value: string | null; disabled: boolean; onChange: (value: string | null) => void }) {
    const { t } = useWords();
    const id = `gmodx-${row.id}`;
    const usual = row.usual === null ? t('settings.game') : t('settings.usual', { value: row.kind === 'switch' ? t(row.usual === '1' ? 'on' : 'off') : row.usual });
    if (row.kind === 'switch') return <Select id={id} disabled={disabled} value={value ?? ''} onChange={(one) => onChange(String(one) || null)} options={[{ value: '', label: usual }, { value: '1', label: t('on') }, { value: '0', label: t('off') }]} />;
    if (row.kind === 'choice') return <Select id={id} disabled={disabled} value={value ?? ''} onChange={(one) => onChange(String(one) || null)} options={[{ value: '', label: usual }, ...row.choices.map((one) => ({ value: one, label: t(`choice.${row.id}_${one}`) }))]} />;
    if (row.kind === 'secret')
        return (
            <div className='gmodx-bar'>
                <Input id={id} type='password' autoComplete='new-password' maxLength={64} disabled={disabled} placeholder={t(row.set && value === null ? 'settings.is_set' : 'settings.not_set')} value={value ?? ''} onChange={(event) => onChange(event.target.value)} />
                {row.set && value === null && !disabled && <Small onClick={() => onChange('')}>{t('remove')}</Small>}
            </div>
        );
    if (row.kind === 'text') return <Input id={id} maxLength={row.max ?? 200} disabled={disabled} placeholder={usual} value={value ?? ''} onChange={(event) => onChange(event.target.value || null)} />;
    return <Input id={id} dir='ltr' inputMode='numeric' disabled={disabled} aria-invalid={wrong(row, value)} placeholder={usual} value={value ?? ''} onChange={(event) => onChange(event.target.value.trim() || null)} />;
}

export function Settings() {
    const query = useRead<Sheet>('settings', 'settings');
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    return (
        <div className='gmodx-stack'>
            <Start key={JSON.stringify(data.start)} data={data} />
            <Form key={data.sum} data={data} />
        </div>
    );
}

/** What the start command decides. Where the egg has no variable for it, it is only shown. */
function Start({ data }: { data: Sheet }) {
    const { t, problem } = useWords();
    const [values, setValues] = useState<Partial<Record<StartName, string>>>({});
    const of = (name: StartName) => values[name] ?? data.start[name].value ?? '';
    const changed = (Object.keys(values) as StartName[]).filter((name) => values[name] !== data.start[name].value && values[name] !== '');
    const save = useChange((api) => api.send('put', 'start', Object.fromEntries(changed.map((name) => [name, values[name]]))), () => toast.success(t('start.saved')));
    const put = (name: StartName, value: string) => setValues((old) => ({ ...old, [name]: value }));
    const known = (list: { value: string; label: string }[], now: string) => (now && !list.some((one) => one.value === now) ? [{ value: now, label: now }, ...list] : list);
    const shown = (['gamemode', 'map', 'maxplayers', 'tickrate'] as const).filter((name) => data.start[name].value !== null);
    const bad = (values.maxplayers !== undefined && !/^\d{1,3}$/.test(values.maxplayers)) || (values.tickrate !== undefined && !/^\d{2,3}$/.test(values.tickrate));
    return (
        <Card title={t('start.title')}>
            <Quiet>{t('start.about')}</Quiet>
            {shown.length === 0 && <Quiet>{t('start.none')}</Quiet>}
            {shown.map((name) => (
                <Line key={name} id={`gmodx-start-${name}`} label={t(`start.${name}`)} help={!data.start[name].open ? t('start.closed') : name === 'maxplayers' || name === 'tickrate' ? t(`start.${name}_about`) : undefined}>
                    {name === 'gamemode' || name === 'map' ? (
                        <Select id={`gmodx-start-${name}`} disabled={!data.start[name].open} value={of(name)} onChange={(one) => put(name, String(one))} options={known(name === 'map' ? data.maps.map((one) => ({ value: one, label: one })) : data.modes.map((one) => ({ value: one.name, label: one.title })), of(name))} />
                    ) : (
                        <Input id={`gmodx-start-${name}`} dir='ltr' inputMode='numeric' maxLength={3} disabled={!data.start[name].open} value={of(name)} onChange={(event) => put(name, event.target.value.trim())} />
                    )}
                </Line>
            ))}
            {changed.length > 0 && (
                <div className='gmodx-row'>
                    <Button disabled={bad} isLoading={save.isPending} onClick={() => save.mutate()}>{t('start.save')}</Button>
                    <Small onClick={() => { save.reset(); setValues({}); }}>{t('discard')}</Small>
                </div>
            )}
            {!!save.error && <p role='alert' className='gmodx-wrong'>{problem(save.error)}</p>}
        </Card>
    );
}

function Form({ data }: { data: Sheet }) {
    const { t, problem } = useWords();
    const creates = useServerPermission('file.create');
    const updates = useServerPermission('file.update');
    const speaks = useServerPermission('control.console');
    const writes = creates && updates;
    const [values, setValues] = useState<Record<string, string | null>>({});
    const [search, setSearch] = useState('');
    const running = data.state === 'running';
    const [now, setNow] = useState(true);
    const changed = data.rows.filter((row) => row.id in values && values[row.id] !== row.value);
    const save = useChange(
        (api) => api.send<{ told: boolean }>('put', 'settings', { sum: data.sum, now: now && running && speaks, values: Object.fromEntries(changed.map((row) => [row.id, values[row.id]])) }),
        ({ told }) => {
            setValues({});
            toast.success(t(told ? 'settings.told' : now && running && speaks ? 'saved_untold' : 'saved'));
        },
    );
    useNavigationBlocker(() => changed.length > 0 && !save.isSuccess, { confirm: sure(t('leave_page')) });
    const wanted = search.trim().toLocaleLowerCase();
    const shown = data.rows.filter((row) => !wanted || `${t(`set.${row.id}`)} ${row.id}`.toLocaleLowerCase().includes(wanted));
    const bad = changed.some((row) => wrong(row, values[row.id]!));
    return (
        <>
            {data.egg && <Alert type='warning'>{t('settings.egg')}</Alert>}
            {!data.there && <Quiet>{t('settings.new_file')}</Quiet>}
            <div className='gmodx-bar'><Input type='search' aria-label={t('settings.search')} placeholder={t('settings.search')} value={search} onChange={(event) => setSearch(event.target.value)} /></div>
            {shown.length === 0 && <Quiet>{t('settings.nothing')}</Quiet>}
            {GROUPS.filter((group) => shown.some((row) => row.group === group)).map((group) => (
                <Card key={group} title={t(`group.${group}`)}>
                    {shown.filter((row) => row.group === group).map((row) => (
                        <div key={row.id} className='gmodx-field'>
                            <div className='gmodx-about'>
                                <label htmlFor={`gmodx-${row.id}`}>{t(`set.${row.id}`)}</label>
                                <Quiet><bdi dir='ltr'>{row.id}</bdi></Quiet>
                            </div>
                            <div className='gmodx-control'>
                                <Field row={row} value={row.id in values ? values[row.id]! : row.value} disabled={!writes} onChange={(value) => setValues((old) => ({ ...old, [row.id]: value }))} />
                                {wrong(row, values[row.id] ?? null) && <p className='gmodx-wrong'>{t('settings.between', { min: row.min ?? 0, max: row.max ?? 0 })}</p>}
                            </div>
                        </div>
                    ))}
                </Card>
            ))}
            <Quiet>{t('settings.rest')}</Quiet>
            {changed.length > 0 && (
                <div className='gmodx-save'>
                    <span>{t('settings.count', { count: changed.length })}</span>
                    {running && speaks && <Switch checked={now} onChange={setNow} label={t('settings.now')} />}
                    <Button isSecondary color='grey' className='gmodx-text' onClick={() => { save.reset(); setValues({}); }}>{t('discard')}</Button>
                    <Button disabled={bad} isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>
                    {!!save.error && <p role='alert' className='gmodx-wrong'>{problem(save.error)}</p>}
                </div>
            )}
        </>
    );
}
