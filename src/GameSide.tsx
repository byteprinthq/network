import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, PageHeading, PanelLink, useCurrentServerRequired } from '@pterodactyl/sdk';
import type { GamePage, Step } from './api';
import { ChangeDialog } from './ChangeDialog';
import { short } from './names';
import { useWords } from './words';

/** The page on a server that is no proxy: which network it is in, or how it gets into one. */
export function GameSide({ data, server }: { data: GamePage; server: string }) {
    const { t } = useWords();
    const { name } = useCurrentServerRequired().attributes;
    const client = useQueryClient();
    const [open, setOpen] = useState<{ proxy: string; steps: Step[] } | null>(null);
    const ins = data.proxies.filter((one) => one.as !== null);
    const outs = data.proxies.filter((one) => one.as === null);
    const link = (id: string) => ({ extension: 'network', screen: 'main', params: { id } });

    return (
        <>
            <PageHeading title={t('title')} description={t('about')} />
            {data.proxies.length === 0 ? (
                <Card className='netw-no-proxy'>
                    <p className='netw:font-medium'>{t('game.no_proxy')}</p>
                    <p className='netw:mt-1 netw:max-w-prose netw:text-muted-foreground'>{t('game.no_proxy_about')}</p>
                </Card>
            ) : (
                <Card className='netw-game'>
                    <ul className='netw:divide-y netw:divide-border'>
                        {[...ins, ...outs].map((one) => (
                            <li key={one.uuid} className='netw-network netw:flex netw:flex-wrap netw:items-center netw:justify-between netw:gap-x-4 netw:gap-y-2 netw:py-3 netw:first:pt-0 netw:last:pb-0'>
                                <div className='netw:min-w-0 netw:flex-1 netw:basis-56'>
                                    <p className='netw:font-medium netw:break-words'>{one.name}</p>
                                    <p className='netw:text-sm netw:text-muted-foreground netw:break-words'>{one.as !== null ? t('game.in', { name: one.as }) : one.full ? t('of_full', { num: one.full, most: one.full }) : t(one.ready ? (one.can && data.can.change ? 'game.out' : 'game.locked') : 'game.not_started')}</p>
                                </div>
                                {one.as === null && one.ready && one.can && data.can.change && ins.length === 0 && (
                                    <Button disabled={one.full > 0} onClick={() => setOpen({ proxy: one.uuid, steps: [{ do: 'add', server, name: short(name, []), join: true }] })}>{t('game.join')}</Button>
                                )}
                                <PanelLink className='netw-link' destination={link(one.id)}>
                                    {t('game.open')}
                                </PanelLink>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {open && (
                <ChangeDialog
                    server={open.proxy}
                    steps={open.steps}
                    onClose={() => setOpen(null)}
                    onDone={() => {
                        setOpen(null);
                        void client.invalidateQueries({ queryKey: ['network', server] });
                    }}
                />
            )}
        </>
    );
}
