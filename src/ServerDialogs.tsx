import { useState, type FormEvent } from 'react';
import { Button, Dialog, Input, Label, Switch, TextArea } from '@pterodactyl/sdk';
import type { Net, Node, Step } from './api';
import { fits, isHost } from './names';
import { useWords } from './words';

interface Props {
    node: Node;
    onClose: () => void;
    onNext: (...steps: Step[]) => void;
}

/** The name in the network and the addresses that lead straight to one server. */
export function EditDialog({ node, nodes, program, onClose, onNext }: Props & { nodes: Node[]; program: Net['program'] }) {
    const { t, dir } = useWords();
    const [name, setName] = useState(node.name);
    const [text, setText] = useState(node.hosts.join('\n'));
    const hosts = [...new Set(text.toLowerCase().split(/[\s,]+/).filter(Boolean))];
    const badHost = hosts.find((host) => !isHost(host));
    const other = nodes.find((one) => one.name !== node.name && one.hosts.some((host) => hosts.includes(host)));
    const badName = name === node.name ? null : !fits(name) ? t('names.bad') : nodes.some((one) => one.name !== node.name && one.name.toLowerCase() === name.toLowerCase()) ? t('names.taken') : null;
    const steps: Step[] = [];
    if (name !== node.name) steps.push({ do: 'rename', name: node.name, to: name });
    if (hosts.join() !== node.hosts.join()) steps.push({ do: 'hosts', name, hosts });
    const save = (event: FormEvent) => {
        event.preventDefault();
        if (steps.length && !badName && !badHost) onNext(...steps);
    };
    return (
        <Dialog open onClose={onClose} title={node.name}>
            <form id='netw-edit' dir={dir} className='netw-dialog netw-edit netw:flex netw:flex-col netw:gap-5 netw:text-start' onSubmit={save}>
                <div>
                    <Label htmlFor='netw-edit-name'>{t('names.label')}</Label>
                    <Input id='netw-edit-name' dir='ltr' value={name} maxLength={30} $hasError={!!badName} aria-invalid={!!badName} aria-describedby='netw-edit-name-help' onChange={(event) => setName(event.currentTarget.value)} />
                    <p id='netw-edit-name-help' className={badName ? 'input-help error' : 'input-help'}>
                        {badName ?? t('names.help', { name })}
                    </p>
                </div>
                <div>
                    <Label htmlFor='netw-edit-hosts'>{t('hosts.label')}</Label>
                    <TextArea id='netw-edit-hosts' dir='ltr' rows={3} spellCheck={false} placeholder={`${node.name.toLowerCase()}.example.com`} value={text} $hasError={!!badHost} aria-invalid={!!badHost} aria-describedby='netw-edit-hosts-help' onChange={(event) => setText(event.currentTarget.value)} />
                    <p id='netw-edit-hosts-help' className={badHost ? 'input-help error' : 'input-help'}>
                        {badHost ? t('hosts.bad', { host: badHost }) : other ? t('hosts.other', { name: other.name }) : t('hosts.help')}
                    </p>
                </div>
                <dl className='netw:text-sm'>
                    <dt className='netw:text-muted-foreground'>{t('edit.address', { program: program === 'velocity' ? 'Velocity' : 'BungeeCord' })}</dt>
                    <dd className='netw:break-all'>
                        <bdi dir='ltr'>{node.address}</bdi>
                    </dd>
                </dl>
            </form>
            <Dialog.Footer>
                <Button isSecondary color='grey' onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button type='submit' form='netw-edit' disabled={!steps.length || !!badName || !!badHost}>
                    {t('next')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

export function RemoveDialog({ node, onClose, onNext }: Props) {
    const { t, dir } = useWords();
    const mine = !!node.server && !node.locked;
    const [direct, setDirect] = useState(mine);
    return (
        <Dialog open onClose={onClose} title={t('remove.title', { name: node.name })} description={t('remove.about')}>
            <div dir={dir} className='netw-dialog netw:text-start'>
                {mine && (
                    <Switch checked={direct} onChange={setDirect} label={t('remove.direct')} description={t(direct ? 'remove.direct_on' : 'remove.direct_off')} controlPosition='end' />
                )}
            </div>
            <Dialog.Footer>
                <Button isSecondary color='grey' onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button onClick={() => onNext({ do: 'remove', name: node.name, direct })}>{t('next')}</Button>
            </Dialog.Footer>
        </Dialog>
    );
}
