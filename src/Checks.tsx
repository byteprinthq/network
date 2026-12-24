import { Button, Card, cn } from '@pterodactyl/sdk';
import type { Check } from './api';
import { Trouble } from './Page';
import { useWords } from './words';

interface Props {
    all: Check[] | undefined;
    /** The proxy itself does not run. */
    off: boolean;
    /** No server is behind it yet. */
    empty: boolean;
    error: unknown;
    may: boolean;
    busy: boolean;
    onAgain: () => void;
    onRepair: (repair: NonNullable<Check['repair']>) => void;
}

/** What keeps people out or lets the wrong ones in. Nothing found takes one quiet line. */
export function Checks({ all, off, empty, error, may, busy, onAgain, onRepair }: Props) {
    const { t, problem } = useWords();
    if (error && !all) {
        return (
            <Card className='netw-checks'>
                <Trouble text={problem(error)} again={onAgain} />
            </Card>
        );
    }
    // Nobody asked for a verdict on a network that does not exist yet; that it cannot be joined is worth a line.
    if (all?.length === 0 && empty && !off) return null;
    if (!all || all.length === 0) {
        return (
            <p role='status' className='netw-checks-good netw:flex netw:items-center netw:gap-2.5 netw:text-sm netw:text-muted-foreground'>
                <span aria-hidden className={cn('netw-dot', all && !off ? 'netw-dot-running' : 'netw-dot-unknown')} />
                {!all ? t('checks.looking') : !off ? t('checks.good') : empty ? t('checks.off') : t('checks.off_good')}
            </p>
        );
    }
    return (
        <Card className='netw-checks' title={t('checks.title')}>
            <ul className='netw:divide-y netw:divide-border'>
                {all.map((check) => {
                    const names = { name: check.name, ...check.names };
                    return (
                        <li key={check.word + check.name} className={cn('netw-check netw:flex netw:flex-wrap netw:items-center netw:gap-x-4 netw:gap-y-2 netw:py-3 netw:first:pt-0 netw:last:pb-0', `netw-check-${check.level}`)}>
                            <span aria-hidden className={cn('netw-dot netw:self-start netw:mt-[0.45em]', `netw-dot-${check.level}`)} />
                            <div className='netw:min-w-0 netw:flex-1 netw:basis-64'>
                                <p className='netw:font-medium netw:break-words'>
                                    {check.level === 'danger' && <span className='netw-alarm'>{t('checks.danger')} </span>}
                                    {t(`checks.${check.word}.title`, names)}
                                </p>
                                <p className='netw:mt-0.5 netw:max-w-prose netw:text-sm netw:text-muted-foreground netw:break-words'>{t(`checks.${check.word}.about`, names)}</p>
                            </div>
                            {may && check.repair && (
                                <Button className='netw-repair' isSecondary={check.level === 'note'} disabled={busy} onClick={() => onRepair(check.repair!)}>
                                    {'start' in check.repair ? t('checks.start') : 'private' in check.repair ? t('checks.move') : t('checks.repair')}
                                </Button>
                            )}
                        </li>
                    );
                })}
            </ul>
        </Card>
    );
}
