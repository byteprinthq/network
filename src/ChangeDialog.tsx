import { useMutation, useQuery } from '@tanstack/react-query';
import { Button, Dialog, Spinner, cn } from '@pterodactyl/sdk';
import { api, type Plan, type Step } from './api';
import { Trouble, Wrong } from './Page';
import { useWords } from './words';

/** Every line that will change, before it does. */
export function ChangeDialog({ server, steps, onClose, onDone }: { server: string; steps: Step[]; onClose: () => void; onDone: () => void }) {
    const { t, dir, problem } = useWords();
    const plan = useQuery({ queryKey: ['network-plan', server, steps], queryFn: () => api.plan(server, steps), gcTime: 0, staleTime: Infinity, retry: false, refetchOnWindowFocus: false });
    const write = useMutation({ mutationFn: (print: string) => api.apply(server, steps, print), onSuccess: onDone });
    const nothing = plan.data?.files.length === 0;
    return (
        <Dialog open onClose={write.isPending ? () => undefined : onClose} title={plan.error ? t('change.refused') : t('change.title')} description={plan.data && !nothing ? t('change.about') : undefined}>
            {plan.error ? (
                <div dir={dir} className='netw-dialog netw:text-start'>
                    <Trouble text={problem(plan.error)} again={() => void plan.refetch()} />
                </div>
            ) : !plan.data ? (
                <div className='netw-dialog'>
                    <Spinner size='large' centered />
                </div>
            ) : (
                <div dir={dir} className='netw-dialog netw-change netw:flex netw:flex-col netw:gap-4 netw:text-start'>
                    {plan.data.notes.map((note) => (
                        <p key={note.word + note.name} className='netw-note netw:text-sm netw:break-words'>
                            {t(`notes.${note.word}`, { name: note.name })}
                            {!!note.count && ` ${t('add.readers', { count: note.count })}`}
                        </p>
                    ))}
                    {nothing && <p>{t('change.nothing')}</p>}
                    {plan.data.files.map((file) => (
                        <File key={file.server + file.path} file={file} />
                    ))}
                    {write.error && <Wrong text={problem(write.error)} />}
                </div>
            )}
            <Dialog.Footer>
                <Button isSecondary color='grey' disabled={write.isPending} onClick={onClose}>
                    {t(nothing ? 'close' : 'cancel')}
                </Button>
                {plan.data && !nothing && (
                    <Button className='netw-write' isLoading={write.isPending} onClick={() => write.mutate(plan.data.print)}>
                        {t('change.write')}
                    </Button>
                )}
            </Dialog.Footer>
        </Dialog>
    );
}

function File({ file }: { file: Plan['files'][number] }) {
    const { t } = useWords();
    const signs = { in: '+', out: '-', same: ' ', gap: ' ' };
    return (
        <section className='netw-changed'>
            <h3 className='netw:flex netw:flex-wrap netw:justify-between netw:gap-x-3 netw:text-sm'>
                <span className='netw:font-medium netw:break-all'>{file.server}</span>
                <span className='netw:text-muted-foreground netw:break-all' dir='ltr'>
                    {file.path}
                </span>
            </h3>
            {file.new && <p className='netw:text-sm netw:text-muted-foreground'>{t('change.new_file')}</p>}
            <div dir='ltr' tabIndex={0} className='netw-lines netw:mt-1.5 netw:overflow-x-auto netw:rounded-lg netw:border netw:border-border netw:py-1.5 netw:font-mono netw:text-xs netw:leading-5'>
                <div className='netw:w-max netw:min-w-full'>
                    {file.lines.map(([kind, number, text], index) =>
                        kind === 'gap' ? (
                            <div key={index} aria-hidden className='netw-line-gap netw:my-1 netw:border-t netw:border-dashed netw:border-border' />
                        ) : (
                            <div key={index} className={cn('netw:flex netw:whitespace-pre netw:pe-3', `netw-line-${kind}`)}>
                                <span aria-hidden className='netw:w-10 netw:shrink-0 netw:pe-2 netw:text-end netw:tabular-nums netw:text-muted-foreground netw:select-none'>{number}</span>
                                <span className='netw:w-4 netw:shrink-0'>{signs[kind]}</span>
                                <span>{text}</span>
                            </div>
                        ),
                    )}
                </div>
            </div>
        </section>
    );
}
