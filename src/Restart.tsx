import { useEffect, useRef, useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Button, Card, ProgressBar, toast, useExtensionJobProgress } from '@pterodactyl/sdk';
import { api, type Waiting } from './api';
import { Ask } from './Ask';
import { Wrong } from './Page';
import { listed, useWords } from './words';

interface Props {
    server: string;
    waiting: Waiting[];
    job: string | null;
    may: boolean;
    onJob: (job: string) => void;
    onDone: () => void;
}

/** What still runs with the old settings, and the work of starting it again one after the other. */
export function Restart({ server, waiting, job, may, onJob, onDone }: Props) {
    const { t, locale, problem } = useWords();
    const [asking, setAsking] = useState(false);
    const go = useMutation({ mutationFn: () => api.restart(server), onSuccess: onJob });
    if (job) return <Running server={server} job={job} onDone={onDone} />;
    if (waiting.length === 0) return null;
    const servers = waiting.filter((one) => one.how === 'restart').map((one) => one.name);
    const soft = waiting.length === 1 && waiting[0].how === 'reload';
    return (
        <Card className='netw-restart'>
            <div className='netw:flex netw:flex-wrap netw:items-center netw:justify-between netw:gap-x-6 netw:gap-y-3'>
                <div className='netw:min-w-0 netw:flex-1 netw:basis-64'>
                    <p className='netw:font-medium'>{t(soft ? 'restart.reload_title' : 'restart.title')}</p>
                    <p className='netw:mt-0.5 netw:max-w-prose netw:text-sm netw:text-muted-foreground netw:break-words'>{soft ? t('restart.reload_about') : t('restart.about', { list: listed(servers, locale) })}</p>
                </div>
                {may && (
                    <Button isLoading={go.isPending} onClick={() => (soft ? go.mutate() : setAsking(true))}>
                        {t(soft ? 'restart.reload' : 'restart.button')}
                    </Button>
                )}
            </div>
            {go.error && !asking && <Wrong text={problem(go.error)} />}
            {asking && (
                <Ask title={t('restart.ask')} yes={t('restart.button')} busy={go.isPending} onClose={() => setAsking(false)} onYes={() => go.mutate()}>
                    <p>{t('restart.ask_about')}</p>
                    <ul className='netw:mt-2'>
                        {waiting.map((one) => (
                            <li key={one.uuid} className='netw:break-words'>
                                <bdi>{one.name}</bdi>
                            </li>
                        ))}
                    </ul>
                    {go.error && <Wrong text={problem(go.error)} />}
                </Ask>
            )}
        </Card>
    );
}

function Running({ server, job, onDone }: { server: string; job: string; onDone: () => void }) {
    const { t } = useWords();
    const { data, error } = useExtensionJobProgress(job, { serverUuid: server });
    const said = useRef(false);
    const now = tell(data?.message);
    const over = !!error || (data && data.status !== 'running');
    useEffect(() => {
        if (!over || said.current) return;
        said.current = true;
        if (data?.status === 'completed') toast.success(t(now.how === 'stop' ? 'restart.done_stop' : now.how === 'start' ? 'restart.done_start' : 'restart.done'));
        else toast.error(now.name ? t(now.why === 'right' ? 'restart.no_right' : now.how === 'reload' ? 'restart.reload_failed' : now.how === 'stop' ? 'restart.stop_failed' : 'restart.failed', { name: now.name }) : t('restart.lost'), { duration: 15_000 });
        onDone();
    }, [over]);
    const title = now.name ? t(`restart.now_${now.how}`, { name: now.name }) : t('restart.begin');
    return (
        <Card className='netw-restart'>
            <p role='status' className='netw:font-medium netw:break-words'>
                {title}
            </p>
            <p className='netw:mt-0.5 netw:mb-3 netw:text-sm netw:text-muted-foreground netw:tabular-nums'>{t('restart.of', { done: Math.min(now.done + 1, now.of), of: now.of })}</p>
            <ProgressBar value={data?.percent ?? 0} label={title} />
        </Card>
    );
}

function tell(message: string | undefined): { name: string; how: 'reload' | 'restart' | 'start' | 'stop'; why?: string; done: number; of: number } {
    try {
        if (message) return JSON.parse(message);
    } catch {
        // The first answer has no message yet.
    }
    return { name: '', how: 'restart', done: 0, of: 1 };
}
