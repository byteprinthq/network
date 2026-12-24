import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Button, Checkbox, Dialog, Input, Spinner, Switch, cn } from '@pterodactyl/sdk';
import { api, type Candidate, type Net, type Step } from './api';
import { Trouble } from './Page';
import { fits, short } from './names';
import { useWords } from './words';

/** Choose your servers, look at the names, done. */
export function AddDialog({ server, net, onClose, onNext }: { server: string; net: Net; onClose: () => void; onNext: (...steps: Step[]) => void }) {
    const { t, dir, problem } = useWords();
    const all = useQuery({ queryKey: ['network', server, 'servers'], queryFn: () => api.servers(server), staleTime: 0 });
    const [names, setNames] = useState<Record<string, string>>({});
    const [join, setJoin] = useState(true);
    const [search, setSearch] = useState('');
    const taken = net.nodes.map((node) => node.name.toLowerCase());
    const chosen = Object.entries(names);
    const wrong = (uuid: string) => {
        const name = names[uuid];
        if (!fits(name)) return t('names.bad');
        return taken.includes(name.toLowerCase()) || chosen.some(([one, other]) => one !== uuid && other.toLowerCase() === name.toLowerCase()) ? t('names.taken') : null;
    };
    const toggle = (one: Candidate) =>
        setNames(({ [one.uuid]: old, ...rest }) => (old !== undefined ? rest : { ...rest, [one.uuid]: short(one.name, [...taken, ...Object.values(rest)]) }));
    const shown = all.data?.servers.filter((one) => one.name.toLowerCase().includes(search.trim().toLowerCase()));

    return (
        <Dialog open onClose={onClose} title={t('add.title')} description={t('add.about')}>
            {all.error ? (
                <div dir={dir} className='netw-dialog netw:text-start'>
                    <Trouble text={problem(all.error)} again={() => void all.refetch()} />
                </div>
            ) : !all.data || !shown ? (
                <div className='netw-dialog'>
                    <Spinner size='large' centered />
                </div>
            ) : all.data.servers.length === 0 ? (
                <p dir={dir} className='netw-dialog netw-add-none netw:text-start'>{t('add.none')}</p>
            ) : (
                <div dir={dir} className='netw-dialog netw-choose netw:flex netw:flex-col netw:gap-4 netw:text-start'>
                    {all.data.servers.length > 8 && <Input type='search' value={search} aria-label={t('add.search')} placeholder={t('add.search')} onChange={(event) => setSearch(event.currentTarget.value)} />}
                    {all.data.servers.every((one) => one.closed) && <p className='netw-all-closed netw:text-sm'>{t('add_all_closed')}</p>}
                    <ul className='netw:flex netw:flex-col netw:gap-2'>
                        {shown.map((one) => {
                            const on = names[one.uuid] !== undefined;
                            const no = on ? wrong(one.uuid) : null;
                            return (
                                <li key={one.uuid} className={cn('netw-choice netw:rounded-lg netw:border netw:px-3', on ? 'netw:border-primary' : 'netw:border-border')}>
                                    <label className={cn('netw:flex netw:min-h-12 netw:items-center netw:gap-3 netw:py-2', one.may && 'netw:cursor-pointer')}>
                                        <Checkbox checked={on} disabled={!one.may} onChange={() => toggle(one)} />
                                        <span className='netw:min-w-0 netw:flex-1'>
                                            <span className='netw:block netw:font-medium netw:break-words'>{one.name}</span>
                                            <span className='netw:block netw:text-sm netw:text-muted-foreground netw:break-words'>{one.closed ? t('add_closed') : one.may ? (one.near ? one.egg : t('add.far', { egg: one.egg })) : t('add.locked')}</span>
                                        </span>
                                    </label>
                                    {on && all.data.secret && !!one.readers && <p className='netw-readers netw:pb-2 netw:ps-8 netw:text-sm'>{t('add.readers', { count: one.readers })}</p>}
                                    {on && (
                                        <div className='netw-name-in netw:pb-3 netw:ps-8'>
                                            <label className='netw:block netw:text-sm' htmlFor={`netw-${one.uuid}`}>
                                                {t('names.label')}
                                            </label>
                                            <Input id={`netw-${one.uuid}`} dir='ltr' value={names[one.uuid]} maxLength={30} $hasError={!!no} aria-invalid={!!no} aria-describedby={`netw-${one.uuid}-help`} onChange={(event) => { const value = event.currentTarget.value; setNames((old) => ({ ...old, [one.uuid]: value })); }} />
                                            <p id={`netw-${one.uuid}-help`} className={cn('netw:mt-1 netw:text-sm', no ? 'netw-alarm' : 'netw:text-muted-foreground')}>
                                                {no ?? t('names.help', { name: names[one.uuid] })}
                                            </p>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                        {shown.length === 0 && <li>{t('add.not_found')}</li>}
                    </ul>
                    <Switch checked={join} onChange={setJoin} label={t('add.join')} description={t('add.join_about')} controlPosition='end' />
                    {all.data.secret && <p className='netw-secret netw:text-sm netw:text-muted-foreground'>{t('add.secret')}</p>}
                </div>
            )}
            <Dialog.Footer>
                <Button isSecondary color='grey' onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button disabled={chosen.length === 0 || chosen.some(([uuid]) => wrong(uuid))} onClick={() => onNext(...chosen.map(([uuid, name]) => ({ do: 'add' as const, server: uuid, name, join })))}>
                    {t('next')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
