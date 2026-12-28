import { Button, cn, Dialog, Spinner } from '@pterodactyl/sdk';
import { isValidElement, type ReactNode } from 'react';
import { useWords } from './words';
import { mark } from './mark';

/** Loading and "did not work", the same everywhere. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t, problem } = useWords();
    return error ? (
        <div role='alert' className='gmodx-problem'>
            <p>{problem(error)}</p>
            <Button isSecondary color='grey' className='gmodx-text' onClick={again}>
                {t('again')}
            </Button>
        </div>
    ) : (
        <div className='gmodx-waiting'>
            <Spinner />
        </div>
    );
}

/** A small dot in front of a word. The word says it, the colour only helps. */
export const Dot = ({ tone }: { tone: 'good' | 'bad' | 'warn' | 'off' }) => <span aria-hidden className={cn('gmodx-dot', `gmodx-dot-${tone}`)} />;

export const Quiet = ({ children, className }: { children: ReactNode; className?: string }) => <p className={cn('gmodx-quiet', className)}>{children}</p>;

/** A name or folder from outside keeps its own direction. */
export const Name = ({ children }: { children: ReactNode }) => <bdi dir='auto'>{children}</bdi>;

export const Small = ({ children, className, ...rest }: { children: ReactNode } & React.ButtonHTMLAttributes<HTMLButtonElement>) => (
    <button type='button' className={cn('gmodx-small', className)} {...rest}>
        {children}
    </button>
);

/** A question before something that changes or stops things. It shows what will happen. */
export function Ask({ open, title, go, danger, pending, error, disabled, onClose, onGo, children }: {
    open: boolean;
    title: string;
    go: string;
    danger?: boolean;
    pending?: boolean;
    error?: unknown;
    disabled?: boolean;
    onClose: () => void;
    onGo: () => void;
    children: ReactNode;
}) {
    const { t, problem, dir } = useWords();
    return (
        <Dialog hideCloseIcon open={open} title={title} preventExternalClose={pending} onClose={onClose}>
            <div ref={mark} className='gmodx-ask' dir={dir}>
                {children}
                {!!error && (
                    <p role='alert' className='gmodx-wrong'>
                        {problem(error)}
                    </p>
                )}
            </div>
            <Dialog.Footer>
                <Button isSecondary color='grey' className='gmodx-text' disabled={pending} onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button color={danger ? 'red' : 'primary'} isLoading={pending} disabled={disabled} onClick={onGo}>
                    {go}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

/** One line of a list: what it is, what is known about it, and what can be done with it. "exact": it begins with a name, which keeps its small letter. */
export const Row = ({ title, about, children, tone, below, exact }: { title: ReactNode; exact?: boolean; below?: ReactNode; about?: ReactNode; children?: ReactNode; tone?: 'good' | 'bad' | 'warn' | 'off' }) => (
    <li className='gmodx-row'>
        {tone && <Dot tone={tone} />}
        <div className='gmodx-grow'>
            <div className='gmodx-title'>{title}</div>
            {about && <Quiet className={exact || (isValidElement(about) && about.type === 'bdi') ? undefined : 'gmodx-cap'}>{about}</Quiet>}
        </div>
        {children && <div className='gmodx-doing'>{children}</div>}
        {below}
    </li>
);

/** A label, its field and a line of help, the same in every box. */
export const Line = ({ id, label, help, children }: { id: string; label: string; help?: string; children: ReactNode }) => (
    <div className='gmodx-line'>
        <label htmlFor={id}>{label}</label>
        {children}
        {help && <Quiet>{help}</Quiet>}
    </div>
);

/** One of a few, side by side. The chosen one has the border of the theme. */
export function Picks<T extends string | number>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: string }[]; onChange: (value: T) => void }) {
    return (
        <div className='gmodx-picks' role='group' aria-label={label}>
            {options.map((one) => (
                <button key={one.value} type='button' aria-pressed={value === one.value} onClick={() => onChange(one.value)}>
                    {one.label}
                </button>
            ))}
        </div>
    );
}
