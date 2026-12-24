import { useRef, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Bold, Italic, Underline } from 'lucide-react';
import { Button, Card, Label, NumberInput, Switch, TextArea, cn } from '@pterodactyl/sdk';
import { api, type Live, type Net, type Step } from './api';
import { colors, read, wrap, type Style } from './motd';
import { Wrong } from './Page';
import { useWords } from './words';

interface Props {
    server: string;
    net: Net;
    name: string;
    live: Live | undefined;
    may: boolean;
    mayIcon: boolean;
    onSave: (step: Step) => void;
    onIcon: () => void;
}

/** What people see of the network in their server list, and how the proxy treats commands. */
export function SettingsCard({ server, net, name, live, may, mayIcon, onSave, onIcon }: Props) {
    const { t, problem } = useWords();
    const style: Style = net.program === 'velocity' ? 'mini' : 'codes';
    const old = net.settings;
    const [now, setNow] = useState(old);
    const base = useRef(JSON.stringify(old));
    if (base.current !== JSON.stringify(old)) {
        base.current = JSON.stringify(old);
        setNow(old);
    }
    const field = useRef<HTMLTextAreaElement>(null);
    const client = useQueryClient();
    const icon = useQuery({ queryKey: ['network', server, 'icon'], queryFn: () => api.icon(server), staleTime: 60_000 });
    const done = () => {
        void client.invalidateQueries({ queryKey: ['network', server, 'icon'] });
        onIcon();
    };
    const put = useMutation({ mutationFn: async (file: File) => api.putIcon(server, await smaller(file).catch(() => Promise.reject(new Error(t('icon.bad'))))), onSuccess: done });
    const drop = useMutation({ mutationFn: () => api.dropIcon(server), onSuccess: done });
    const changed = Object.fromEntries(Object.entries(now).filter(([key, value]) => value !== null && value !== old[key as keyof typeof old]));
    const lines = now.motd.split('\n').length;
    const paint = (look: string) => {
        const area = field.current;
        if (!area) return;
        const next = wrap(now.motd, area.selectionStart, area.selectionEnd, look, style);
        setNow({ ...now, motd: next.text });
        requestAnimationFrame(() => {
            area.focus();
            area.setSelectionRange(next.from, next.to);
        });
    };
    const save = (event: FormEvent) => {
        event.preventDefault();
        if (may && Object.keys(changed).length && lines < 3) onSave({ do: 'settings', ...changed });
    };
    const badge = put.error ?? drop.error;

    return (
        <Card className='netw-settings' title={t('settings.title')}>
            <form className='netw:flex netw:flex-col netw:gap-6' onSubmit={save}>
                <div dir='ltr' className='netw-preview netw:flex netw:items-center netw:gap-3 netw:rounded-lg netw:border netw:border-border netw:p-3' role='img' aria-label={t('settings.preview', { text: read(now.motd, style).map((line) => line.map((piece) => piece.text).join('')).join(' ') })}>
                    {icon.data ? <img src={icon.data} alt='' width={64} height={64} className='netw-icon netw:shrink-0 netw:rounded-md' /> : <span className='netw-icon netw-icon-none netw:size-16 netw:shrink-0 netw:rounded-md' />}
                    <div className='netw:min-w-0 netw:flex-1 netw:text-sm'>
                        <p className='netw:flex netw:justify-between netw:gap-3'>
                            <span className='netw-preview-name netw:truncate'>{name}</span>
                            <span className='netw-preview-count netw:shrink-0 netw:tabular-nums' dir='ltr'>
                                {live?.online ?? 0}/{now.max}
                            </span>
                        </p>
                        {read(now.motd, style).map((line, index) => (
                            <p key={index} className='netw-motd netw:min-h-5 netw:overflow-hidden netw:whitespace-pre netw:text-ellipsis'>
                                {line.map((piece, at) => (
                                    <span key={at} style={{ color: piece.color, fontWeight: piece.bold ? 700 : undefined, fontStyle: piece.italic ? 'italic' : undefined, textDecoration: cn(piece.underlined && 'underline', piece.strikethrough && 'line-through') || undefined }}>
                                        {piece.text}
                                    </span>
                                ))}
                            </p>
                        ))}
                    </div>
                </div>
                {mayIcon && <div className='netw-icon-choice'>
                    <Label as='p'>{t('icon.label')}</Label>
                    <div className='netw:flex netw:flex-wrap netw:items-center netw:gap-3'>
                        <label className='netw-file netw:rounded-lg netw:border netw:border-border netw:px-3'>
                            {t(put.isPending ? 'icon.sending' : 'icon.choose')}
                            <input type='file' accept='image/png,image/jpeg,image/webp' className='netw:sr-only' disabled={put.isPending} onChange={(event) => { const file = event.currentTarget.files?.[0]; event.currentTarget.value = ''; if (file) put.mutate(file); }} />
                        </label>
                        {icon.data && (
                            <button type='button' className='netw-link' disabled={drop.isPending} onClick={() => drop.mutate()}>
                                {t('icon.drop')}
                            </button>
                        )}
                        <p className='netw:text-sm netw:text-muted-foreground'>{t('icon.help')}</p>
                    </div>
                    {badge && <Wrong text={badge.message === t('icon.bad') ? badge.message : problem(badge)} />}
                </div>}
                <div>
                    <Label htmlFor='netw-motd'>{t('settings.motd')}</Label>
                    {may && <div className='netw-looks netw:mb-2 netw:flex netw:flex-wrap' role='group' aria-label={t('settings.looks')}>
                        {Object.entries(colors).map(([key, [, value]]) => (
                            <button key={key} type='button' className='netw-color' aria-label={t(`colors.${key}`)} title={t(`colors.${key}`)} onClick={() => paint(key)}>
                                <span aria-hidden style={{ background: value }} />
                            </button>
                        ))}
                        {([['bold', Bold], ['italic', Italic], ['underlined', Underline]] as const).map(([key, Sign]) => (
                            <button key={key} type='button' className='netw-color' aria-label={t(`colors.${key}`)} title={t(`colors.${key}`)} onClick={() => paint(key)}>
                                <Sign aria-hidden size={16} />
                            </button>
                        ))}
                    </div>}
                    <TextArea ref={field} id='netw-motd' dir='ltr' rows={2} maxLength={1000} spellCheck={false} disabled={!may} value={now.motd} $hasError={lines > 2} aria-invalid={lines > 2} aria-describedby='netw-motd-help' onChange={(event) => setNow({ ...now, motd: event.currentTarget.value })} />
                    {may && (
                        <p id='netw-motd-help' className={lines > 2 ? 'input-help error' : 'input-help'}>
                            {t(lines > 2 ? 'settings.motd_long' : 'settings.motd_help')}
                        </p>
                    )}
                </div>
                <div className='netw:max-w-64'>
                    <Label htmlFor='netw-max'>{t('settings.max')}</Label>
                    <NumberInput id='netw-max' min={0} max={1_000_000} disabled={!may} value={now.max} aria-describedby='netw-max-help' onValueChange={(max) => setNow({ ...now, max: max ?? 0 })} />
                </div>
                <p id='netw-max-help' className='input-help netw:-mt-5'>
                    {t(net.program === 'velocity' ? 'settings.max_help' : 'settings.max_bungee')}
                </p>
                {now.announce !== null && <Switch checked={now.announce} disabled={!may} onChange={(announce) => setNow({ ...now, announce })} label={t('settings.announce')} description={t('settings.announce_help')} controlPosition='end' />}
                <Switch checked={now.log} disabled={!may} onChange={(log) => setNow({ ...now, log })} label={t('settings.log')} description={t('settings.log_help')} controlPosition='end' />
                {may && net.program === 'velocity' && net.forwarding === 'modern' && (
                    <div className='netw-renew netw:flex netw:flex-wrap netw:items-center netw:justify-between netw:gap-3'>
                        <div className='netw:min-w-0 netw:flex-1'>
                            <Label as='p'>{t('secret.title')}</Label>
                            <p className='netw:text-sm netw:text-muted-foreground'>{t('secret.about')}</p>
                        </div>
                        <Button isSecondary color='grey' onClick={() => onSave({ do: 'secret' })}>
                            {t('secret.button')}
                        </Button>
                    </div>
                )}
                {may && (
                    <div className='netw:flex netw:justify-end netw:gap-3'>
                        {Object.keys(changed).length > 0 && (
                            <Button isSecondary color='grey' onClick={() => setNow(old)}>
                                {t('map.discard')}
                            </Button>
                        )}
                        <Button type='submit' disabled={Object.keys(changed).length === 0 || lines > 2}>
                            {t('settings.save')}
                        </Button>
                    </div>
                )}
            </form>
        </Card>
    );
}

/** The game only takes 64 by 64. Any picture is cut to a square and drawn in that size here. */
async function smaller(file: File): Promise<string> {
    const picture = await createImageBitmap(file);
    const canvas = Object.assign(document.createElement('canvas'), { width: 64, height: 64 });
    const side = Math.min(picture.width, picture.height);
    const pen = canvas.getContext('2d')!;
    pen.imageSmoothingQuality = 'high';
    pen.drawImage(picture, (picture.width - side) / 2, (picture.height - side) / 2, side, side, 0, 0, 64, 64);
    return canvas.toDataURL('image/png');
}
