import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert, Button, Card, Dialog, PageHeading, PanelLink, ServerContentBlock, Spinner, toast, useCurrentServerRequired } from '@pterodactyl/sdk';
import { Ask } from './Ask';
import { AddDialog } from './AddDialog';
import { api, type Node, type ProxyPage, type Step } from './api';
import { ChangeDialog } from './ChangeDialog';
import { Checks } from './Checks';
import { GameSide } from './GameSide';
import { Drawing } from './Drawing';
import { Restart } from './Restart';
import { SettingsCard } from './SettingsCard';
import { EditDialog, RemoveDialog } from './ServerDialogs';
import { moment, useWords } from './words';

export default function Page() {
    const { uuid } = useCurrentServerRequired().attributes;
    const { t, silent, dir, problem } = useWords();
    const page = useQuery({ queryKey: ['network', uuid, 'page'], queryFn: () => api.page(uuid), refetchInterval: 30_000 });

    if (silent) return <ServerContentBlock title=''><Spinner size='large' centered /></ServerContentBlock>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='netw-root'>
                {page.error && !page.data ? (
                    <>
                        <PageHeading title={t('title')} />
                        <Card className='netw-failed'>
                            <Trouble text={problem(page.error)} again={() => void page.refetch()} />
                        </Card>
                    </>
                ) : !page.data ? (
                    <Spinner size='large' centered />
                ) : page.data.role === 'proxy' ? (
                    <Proxy key={uuid} data={page.data} server={uuid} />
                ) : page.data.role === 'server' ? (
                    <GameSide data={page.data} server={uuid} />
                ) : (
                    <>
                        <PageHeading title={t('title')} />
                        <Card className='netw-none'>{t('none')}</Card>
                    </>
                )}
            </div>
        </ServerContentBlock>
    );
}

type Open = { kind: 'add' } | { kind: 'edit' | 'remove'; node: Node } | { kind: 'change'; steps: Step[] } | { kind: 'move'; name: string } | { kind: 'undo' } | null;

function Proxy({ data, server }: { data: ProxyPage; server: string }) {
    const { t, problem } = useWords();
    const { id, name } = { id: useCurrentServerRequired().attributes.identifier, name: useCurrentServerRequired().attributes.name };
    const client = useQueryClient();
    const [open, setOpen] = useState<Open>(null);
    const [job, setJob] = useState<string | null>(data.job ?? null);
    useEffect(() => {
        if (data.job) setJob(data.job);
    }, [data.job]);
    const net = data.network;
    const live = useQuery({ queryKey: ['network', server, 'live', net?.nodes.map((node) => node.server?.uuid)], queryFn: () => api.live(server), refetchInterval: (query) => (job || Object.values(query.state.data ?? {}).some((one) => one.state === 'starting' || one.state === 'stopping') ? 2_000 : 5_000), enabled: !!net, placeholderData: (old) => old });
    const checks = useQuery({ queryKey: ['network', server, 'checks'], queryFn: () => api.checks(server), refetchInterval: 60_000, enabled: !!net });
    const refresh = () => client.invalidateQueries({ queryKey: ['network', server] });
    const close = () => setOpen(null);
    const change = (...steps: Step[]) => setOpen({ kind: 'change', steps });
    const start = useMutation({ mutationFn: (uuid: string) => api.restart(server, uuid), onSuccess: setJob, onError: (error) => toast.error(problem(error)) });
    const [stopping, setStopping] = useState(false);
    const all = useMutation({
        mutationFn: (how: 'start' | 'stop') => api.all(server, how),
        onSuccess: (job) => {
            setStopping(false);
            setJob(job);
        },
        onError: (error) => toast.error(problem(error)),
    });
    const hide = useMutation({ mutationFn: (one: string) => api.hide(server, one), onSuccess: () => toast.success(t('checks.moved')), onSettled: refresh });

    if (!net) {
        return (
            <>
                <PageHeading title={t('title')} />
                <Card className='netw-new'>
                    <p className='netw:font-medium'>{data.web ? t('new.web_title', { file: data.web }) : t('new.title')}</p>
                    <p className='netw:mt-1 netw:max-w-prose netw:text-muted-foreground'>{t(!data.web ? 'new.about' : data.versions ? 'new.web_about' : 'new.web_about_alone')}</p>
                    <PanelLink className='netw-link' destination={{ to: '/server/$id', params: { id } }}>
                        {t('new.console')}
                    </PanelLink>
                </Card>
            </>
        );
    }
    const may = data.can.change && !job;
    const states = [server, ...(net?.nodes.map((node) => node.server?.uuid) ?? [])].map((uuid) => (uuid ? live.data?.[uuid]?.state : undefined));
    const full = data.most > 0 && net.nodes.length >= data.most;
    return (
        <>
            <PageHeading title={t('title')} description={t('about')} actions={may && net.nodes.length > 0 && (
                <div className='netw:flex netw:flex-wrap netw:gap-2'>
                    {states.includes('offline') && <Button className='netw-start-all' isSecondary isLoading={all.isPending && all.variables === 'start'} disabled={all.isPending} onClick={() => all.mutate('start')}>{t('all.start')}</Button>}
                    {states.some((one) => one === 'running' || one === 'starting') && <Button className='netw-stop-all' isSecondary disabled={all.isPending} onClick={() => setStopping(true)}>{t('all.stop')}</Button>}
                    <Button className='netw-add' disabled={full} onClick={() => setOpen({ kind: 'add' })}>{t('add.button')}</Button>
                </div>
            )} />
            {stopping && (
                <Ask title={t('all.ask')} yes={t('all.stop')} busy={all.isPending} onClose={() => setStopping(false)} onYes={() => all.mutate('stop')}>
                    <p>{t('all.ask_about')}</p>
                </Ask>
            )}
            <div className='netw-page netw:flex netw:flex-col netw:gap-4'>
                {data.most > 0 && <p className={full ? 'netw-limit netw:text-sm' : 'netw-limit netw:text-sm netw:text-muted-foreground'}>{t(full ? 'of_full' : 'of_limit', { num: net.nodes.length, most: data.most })}</p>}
                {!data.can.change && <Alert type='info'>{t('read_only')}</Alert>}
                <Restart
                    server={server}
                    waiting={data.waiting ?? []}
                    job={job}
                    may={data.can.change && !!data.may_restart}
                    onJob={setJob}
                    onDone={() => {
                        setJob(null);
                        void refresh();
                    }}
                />
                <Checks
                    all={checks.data}
                    off={live.data?.[server]?.state === 'offline'}
                    empty={net.nodes.length === 0}
                    error={checks.error}
                    may={may}
                    busy={start.isPending || hide.isPending}
                    onAgain={() => void checks.refetch()}
                    onRepair={(repair) => ('steps' in repair ? change(...repair.steps) : 'start' in repair ? start.mutate(repair.start) : setOpen({ kind: 'move', name: repair.private }))}
                />
                <Drawing
                    full={full}
                    net={net}
                    proxy={{ uuid: server, name, address: data.address }}
                    live={live.data}
                    checks={checks.data}
                    may={may}
                    onAdd={() => setOpen({ kind: 'add' })}
                    onEdit={(node) => setOpen({ kind: 'edit', node })}
                    onRemove={(node) => setOpen({ kind: 'remove', node })}
                    onOrder={(names) => change({ do: 'order', names })}
                />
                <SettingsCard server={server} net={net} name={name} live={live.data?.[server]} may={may} mayIcon={data.can.icon && !job} onSave={change} onIcon={refresh} />
                {data.undo && data.can.change && !job && <LastChange undo={data.undo} onUndo={() => setOpen({ kind: 'undo' })} />}
            </div>
            {open?.kind === 'add' && <AddDialog server={server} net={net} onClose={close} onNext={change} />}
            {open?.kind === 'edit' && <EditDialog node={open.node} nodes={net.nodes} program={net.program} onClose={close} onNext={change} />}
            {open?.kind === 'remove' && <RemoveDialog node={open.node} onClose={close} onNext={change} />}
            {open?.kind === 'change' && (
                <ChangeDialog
                    server={server}
                    steps={open.steps}
                    onClose={close}
                    onDone={() => {
                        close();
                        void refresh();
                    }}
                />
            )}
            {open?.kind === 'move' && (
                <Ask title={t('checks.ask_move', { name: open.name })} yes={t('checks.move')} busy={hide.isPending} onClose={close} onYes={() => hide.mutate(open.name, { onSuccess: close })}>
                    <p>{t('checks.ask_move_about')}</p>
                    {hide.error && <Wrong text={problem(hide.error)} />}
                </Ask>
            )}
            {open?.kind === 'undo' && data.undo && <UndoDialog server={server} undo={data.undo} onClose={close} onDone={() => { close(); void refresh(); }} />}
        </>
    );
}

type Undo = NonNullable<ProxyPage['undo']>;

function LastChange({ undo, onUndo }: { undo: Undo; onUndo: () => void }) {
    const { t, locale } = useWords();
    const at = moment(undo.at, locale);
    return (
        <div className='netw-last netw:flex netw:flex-wrap netw:items-center netw:justify-between netw:gap-x-4 netw:text-sm netw:text-muted-foreground'>
            <p>{undo.by ? t('undo.last_by', { at, by: undo.by }) : t('undo.last', { at })}</p>
            {undo.may && (
                <button type='button' className='netw-link' onClick={onUndo}>
                    {t('undo.button')}
                </button>
            )}
        </div>
    );
}

function UndoDialog({ server, undo, onClose, onDone }: { server: string; undo: Undo; onClose: () => void; onDone: () => void }) {
    const { t, problem } = useWords();
    const back = useMutation({
        mutationFn: () => api.undo(server, undo.id),
        onSuccess: () => {
            if (undo.renewed) toast.success(t('undo.secret_done'));
            onDone();
        },
    });
    return (
        <Ask title={t('undo.title')} yes={t('undo.button')} busy={back.isPending} onClose={onClose} onYes={() => back.mutate()}>
            <p>{t('undo.about')}</p>
            {undo.renewed && <p className='netw:mt-2'>{t('undo.secret')}</p>}
            <ul className='netw:mt-2 netw:text-sm'>
                {undo.files.map((file) => (
                    <li key={file.server + file.path} className='netw:break-words'>
                        <bdi>{file.server}</bdi>, <bdi dir='ltr'>{file.path}</bdi>
                    </li>
                ))}
            </ul>
            {undo.port && <p className='netw:mt-3 netw:break-words'>{t('undo.port', { name: undo.port.server, address: undo.port.address })}</p>}
            {back.error && <Wrong text={problem(back.error)} />}
        </Ask>
    );
}

export function Trouble({ text, again }: { text: string; again: () => void }) {
    const { t } = useWords();
    return (
        <div role='alert' className='netw-problem netw:flex netw:flex-wrap netw:items-center netw:justify-between netw:gap-4'>
            <p className='netw:min-w-0 netw:flex-1 netw:basis-60'>{text}</p>
            <Button isSecondary onClick={again}>
                {t('again')}
            </Button>
        </div>
    );
}

/** Brought into sight, because on a phone it would stand below the edge. */
export function Wrong({ text }: { text: string }) {
    const here = useRef<HTMLParagraphElement>(null);
    useEffect(() => void here.current?.scrollIntoView({ block: 'nearest' }), [text]);
    return (
        <p ref={here} role='alert' className='netw-problem netw:mt-3 netw:text-sm netw-alarm'>
            {text}
        </p>
    );
}
