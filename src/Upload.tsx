import { Button } from '@pterodactyl/sdk';
import { useRef, useState } from 'react';
import { upload, useApi } from './api';
import { Quiet } from './ui';
import { useWords } from './words';

/** Picks a file and sends it to the server. What is done with it comes after. */
export function Upload({ end, label }: { end: 'zip' | 'bsp'; label: string }) {
    const { t, problem } = useWords();
    const api = useApi();
    const input = useRef<HTMLInputElement>(null);
    const [percent, setPercent] = useState<number | null>(null);
    const [failed, setFailed] = useState<unknown>(null);
    const send = async (file: File) => {
        setFailed(null);
        setPercent(0);
        try {
            if (!file.name.toLowerCase().endsWith(`.${end}`)) throw { response: { data: { stop: `${end}_only` } } };
            await upload(api, file, setPercent);
            await api.renew();
        } catch (error) {
            setFailed(error);
        }
        setPercent(null);
        if (input.current) input.current.value = '';
    };
    return (
        <div>
            <input ref={input} type='file' hidden accept={`.${end}`} onChange={(event) => event.target.files?.[0] && void send(event.target.files[0])} />
            {percent === null ? (
                <Button isSecondary color='grey' className='gmodx-text' onClick={() => input.current?.click()}>{label}</Button>
            ) : (
                <div className='gmodx-moving'>
                    <Quiet>{t('upload.sending', { percent })}</Quiet>
                    <progress max={100} value={percent} aria-label={label} />
                </div>
            )}
            {!!failed && <p role='alert' className='gmodx-wrong'>{problem(failed)}</p>}
        </div>
    );
}
