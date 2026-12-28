import { PageHeading, ServerContentBlock, Spinner, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, type ComponentType } from 'react';
import { useAddress } from './address';
import { Now } from './Changing';
import { Addons } from './Addons';
import { Admins } from './Admins';
import { Data } from './Data';
import { Maps } from './Maps';
import { Overview } from './Overview';
import { Players } from './Players';
import { Settings } from './Settings';
import { useWords } from './words';

export type Go = (part: string, instead?: boolean) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, players: Players, maps: Maps, settings: Settings, addons: Addons, admins: Admins, data: Data };

export default function Page() {
    const { t, silent, dir } = useWords();
    const list = useServerPermission('file.read');
    const content = useServerPermission('file.read-content');
    const reads = list && content;
    const speaks = useServerPermission('control.console');
    const maps = useServerPermission('ext.garrysmod.maps');
    const players = useServerPermission('ext.garrysmod.players');
    const settings = useServerPermission('ext.garrysmod.settings');
    const addons = useServerPermission('ext.garrysmod.addons');
    const admins = useServerPermission('ext.garrysmod.admins');
    const data = useServerPermission('ext.garrysmod.data');
    const restart = useServerPermission('ext.garrysmod.restart');
    const open = ['overview', players && speaks && 'players', reads && maps && 'maps', reads && settings && 'settings', reads && addons && 'addons', reads && admins && 'admins', ((reads && data) || restart) && 'data'].filter((one) => typeof one === 'string');
    const [chosen, go] = useAddress();
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`gmodx-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part, silent]);

    // On a slow panel the words take a while. The sign says that something comes.
    if (silent) return <div className='gmodx-waiting'><Spinner /></div>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='gmodx-page'>
                <PageHeading title={t('title')} description={t('about')} />
                <div role='tablist' data-game-parts aria-label={t('title')} className='gmodx-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`gmodx-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='gmodx-part'
                            tabIndex={part === one ? 0 : -1}
                            className='gmodx-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next, true);
                                document.getElementById(`gmodx-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <Now />
                <div role='tabpanel' id='gmodx-part' aria-labelledby={`gmodx-tab-${part}`} key={part} className='gmodx-part'>
                    <Part go={go} />
                </div>
            </div>
        </ServerContentBlock>
    );
}
