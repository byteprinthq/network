import type { ReactNode } from 'react';
import { Button, Dialog } from '@pterodactyl/sdk';
import { useWords } from './words';

interface Props {
    title: string;
    yes: string;
    busy: boolean;
    children: ReactNode;
    onClose: () => void;
    onYes: () => void;
}

/** One question before something that others notice. The question of the panel itself only knows an English "Cancel". */
export function Ask({ title, yes, busy, children, onClose, onYes }: Props) {
    const { t, dir } = useWords();
    return (
        <Dialog open onClose={busy ? () => undefined : onClose} title={title}>
            <div dir={dir} className='netw-dialog netw:text-start'>
                {children}
            </div>
            <Dialog.Footer>
                <Button isSecondary color='grey' disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button className='netw-yes' isLoading={busy} onClick={onYes}>
                    {yes}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
