import { Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange } from './api';
import { Ask, Line, Quiet } from './ui';
import { useWords } from './words';

const LEADS = [0, 1, 2, 5, 10, 15, 30, 60];

/** Who may have the data copied before a restart. */
export function useCopies() {
    const all = [useServerPermission('ext.garrysmod.data'), useServerPermission('file.read'), useServerPermission('file.read-content'), useServerPermission('file.create'), useServerPermission('file.update'), useServerPermission('file.archive')];
    return all.every(Boolean);
}

/** How long before it people hear of a restart, and what they read. */
export function Warning({ id, minutes, message, now, onMinutes, onMessage }: { id: string; minutes: number; message: string; now?: boolean; onMinutes: (minutes: number) => void; onMessage: (message: string) => void }) {
    const { t } = useWords();
    return (
        <>
            <Line id={`${id}-lead`} label={t('restart.lead')}>
                <Select id={`${id}-lead`} value={String(minutes)} onChange={(one) => onMinutes(Number(one))} options={LEADS.filter((one) => now || one > 0).map((one) => ({ value: String(one), label: one ? t('restart.minutes', { count: one }) : t('restart.at_once') }))} />
            </Line>
            {minutes > 0 && (
                <Line id={`${id}-words`} label={t('restart.words')} help={t('restart.words_about')}>
                    <Input id={`${id}-words`} maxLength={200} placeholder={t('restart.words_usual')} value={message} onChange={(event) => onMessage(event.target.value)} />
                </Line>
            )}
        </>
    );
}

export function Restart({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { t } = useWords();
    const copies = useCopies();
    const [minutes, setMinutes] = useState(0);
    const [message, setMessage] = useState('');
    const [copy, setCopy] = useState(false);
    const send = useChange((api) => api.send('post', 'restart', { minutes, message, copy: copy && copies }), () => {
        toast.success(t('job.begun'));
        onClose();
    });
    return (
        <Ask open={open} title={t('restart.title')} go={t('restart.title')} pending={send.isPending} error={send.error} onClose={() => { send.reset(); onClose(); }} onGo={() => send.mutate()}>
            <Quiet>{t('restart.about')}</Quiet>
            <Warning id='gmodx-now' now minutes={minutes} message={message} onMinutes={setMinutes} onMessage={setMessage} />
            {copies && <Switch checked={copy} onChange={setCopy} label={t('restart.copy')} />}
        </Ask>
    );
}
