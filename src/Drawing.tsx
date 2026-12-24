import { useEffect, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from 'react';
import { ArrowDown, ArrowUp, EllipsisVertical, ExternalLink, GripVertical, Pencil, Unlink } from 'lucide-react';
import { Button, Card, CopyOnClick, DropdownMenu, cn, usePanelNavigate } from '@pterodactyl/sdk';
import type { Check, Live, Net, Node } from './api';
import { useWords } from './words';

/** Stands in the list between the servers people are sent to and the others. */
const line = '|';
const calm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const move = (rows: string[], from: number, to: number) => {
    const next = rows.filter((_, index) => index !== from);
    next.splice(to, 0, rows[from]);
    // Somebody has to be first: the proxy needs one place to send people to.
    return next[0] === line ? rows : next;
};
const arrange = (net: Net) => [...net.order, line, ...net.nodes.map((node) => node.name).filter((name) => !net.order.includes(name))];

interface Props {
    net: Net;
    proxy: { uuid: string; name: string; address: string };
    live: Record<string, Live> | undefined;
    checks: Check[] | undefined;
    may: boolean;
    full: boolean;
    onAdd: () => void;
    onEdit: (node: Node) => void;
    onRemove: (node: Node) => void;
    onOrder: (names: string[]) => void;
}

export function Drawing({ net, proxy, live, checks, may, full, onAdd, onEdit, onRemove, onOrder }: Props) {
    const { t } = useWords();
    const [rows, setRows] = useState(() => arrange(net));
    const [said, setSaid] = useState('');
    const saved = arrange(net).join();
    // What the files say now counts, unless somebody is just arranging.
    const base = useRef(saved);
    if (base.current !== saved) {
        base.current = saved;
        setRows(arrange(net));
    }
    const order = rows.slice(0, rows.indexOf(line));
    const changed = order.join() !== net.order.join();

    const area = useRef<HTMLDivElement>(null);
    const hub = useRef<HTMLDivElement>(null);
    const items = useRef<Record<string, HTMLElement | null>>({});
    const wires = useRef<Record<string, SVGPathElement | null>>({});
    const tops = useRef<Record<string, number> | null>(null);
    const drag = useRef<{ name: string; y: number; from: number; to: number; tops: number[]; heights: number[] } | null>(null);
    const rest = useRef<number>(undefined);
    const [held, setHeld] = useState<string | null>(null);

    const draw = () => {
        const box = area.current?.getBoundingClientRect();
        const start = hub.current?.getBoundingClientRect();
        if (!box || !start) return;
        const rtl = getComputedStyle(area.current!).direction === 'rtl';
        for (const [name, wire] of Object.entries(wires.current)) {
            const end = items.current[name]?.getBoundingClientRect();
            if (!wire || !end) continue;
            const x2 = (rtl ? end.right : end.left) - box.left;
            const y2 = end.top + end.height / 2 - box.top;
            if (end.top >= start.bottom - 1) {
                // Below each other: down along the edge, then into the server.
                const turn = rtl ? 1 : -1;
                const x1 = x2 + turn * 12;
                wire.setAttribute('d', `M${x1} ${start.bottom - box.top}V${y2 - 8}Q${x1} ${y2} ${x1 - turn * 8} ${y2}H${x2}`);
            } else {
                const x1 = (rtl ? start.left : start.right) - box.left;
                const y1 = start.top + start.height / 2 - box.top;
                const middle = (x1 + x2) / 2;
                wire.setAttribute('d', `M${x1} ${y1}C${middle} ${y1} ${middle} ${y2} ${x2} ${y2}`);
            }
        }
    };
    /** The lines follow for as long as the servers move. */
    const follow = () => {
        const until = performance.now() + 260;
        const step = () => {
            draw();
            if (performance.now() < until) requestAnimationFrame(step);
        };
        step();
        // A page in the background gets no frames: be right once everything stands still.
        clearTimeout(rest.current);
        rest.current = window.setTimeout(draw, 320);
    };
    useEffect(() => {
        const watch = new ResizeObserver(draw);
        if (area.current) watch.observe(area.current);
        return () => {
            watch.disconnect();
            clearTimeout(rest.current);
        };
    }, []);
    useLayoutEffect(() => {
        const old = tops.current;
        tops.current = null;
        if (old && !calm()) {
            for (const [name, item] of Object.entries(items.current)) {
                const by = item && old[name] !== undefined ? old[name] - item.getBoundingClientRect().top : 0;
                if (item && Math.abs(by) > 1) item.animate([{ transform: `translateY(${by}px)` }, { transform: 'none' }], { duration: 200, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' });
            }
            follow();
        } else draw();
    });
    const remember = () => {
        tops.current = Object.fromEntries(Object.entries(items.current).flatMap(([name, item]) => (item ? [[name, item.getBoundingClientRect().top]] : [])));
    };
    const place = (next: string[], name: string) => {
        if (next === rows) return;
        remember();
        setRows(next);
        const at = next.indexOf(name);
        setSaid(at < next.indexOf(line) ? t('map.now_at', { name, place: at + 1 }) : t('map.now_out', { name }));
    };

    const grab = (event: PointerEvent<HTMLButtonElement>, name: string) => {
        if (event.button !== 0) return;
        event.currentTarget.setPointerCapture(event.pointerId);
        const boxes = rows.map((row) => items.current[row]!.getBoundingClientRect());
        const from = rows.indexOf(name);
        drag.current = { name, y: event.clientY + window.scrollY, from, to: from, tops: boxes.map((box) => box.top), heights: boxes.map((box) => box.height) };
        setHeld(name);
    };
    const pull = (event: PointerEvent) => {
        const now = drag.current;
        if (!now) return;
        const by = event.clientY + window.scrollY - now.y;
        const center = now.tops[now.from] + by + now.heights[now.from] / 2;
        let to = now.tops.filter((top, index) => index !== now.from && top + now.heights[index] / 2 < center).length;
        if (rows[now.from] !== line && move(rows, now.from, to) === rows && to !== now.from) to = now.to;
        now.to = to;
        const gap = now.tops.length > 1 ? now.tops[1] - now.tops[0] - now.heights[0] : 0;
        rows.forEach((row, index) => {
            const item = items.current[row];
            if (!item) return;
            if (index === now.from) item.style.transform = `translateY(${by}px)`;
            else {
                const shift = index > now.from && index <= to ? -1 : index < now.from && index >= to ? 1 : 0;
                item.style.transform = shift ? `translateY(${shift * (now.heights[now.from] + gap)}px)` : '';
            }
        });
        follow();
    };
    const drop = (keep: boolean) => {
        const now = drag.current;
        if (!now) return;
        drag.current = null;
        remember();
        for (const row of rows) if (items.current[row]) items.current[row]!.style.transform = '';
        setHeld(null);
        if (keep && now.to !== now.from) {
            const next = move(rows, now.from, now.to);
            setRows(next);
            const at = next.indexOf(now.name);
            setSaid(at < next.indexOf(line) ? t('map.now_at', { name: now.name, place: at + 1 }) : t('map.now_out', { name: now.name }));
        }
    };
    const key = (event: KeyboardEvent, name: string) => {
        const by = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
        if (event.key === 'Escape' && drag.current) drop(false);
        if (!by) return;
        event.preventDefault();
        step(name, by);
    };
    const step = (name: string, by: number) => {
        const from = rows.indexOf(name);
        if (from + by >= 0 && from + by < rows.length) place(move(rows, from, from + by), name);
    };

    const hubLive = live?.[proxy.uuid];
    const nodes = Object.fromEntries(net.nodes.map((node) => [node.name, node]));
    const levels = Object.fromEntries((checks ?? []).toReversed().filter((check) => check.level !== 'note').map((check) => [check.name, check.level]));
    const last = rows.length - 1;

    return (
        <Card className='netw-map'>
            <div ref={area} className='netw-drawing netw:relative netw:grid netw:gap-y-6 netw:md:grid-cols-[minmax(0,17rem)_minmax(0,1fr)] netw:md:gap-x-20'>
                <svg aria-hidden className='netw-wires netw:pointer-events-none netw:absolute netw:inset-0 netw:size-full netw:overflow-visible'>
                    {rows.filter((row) => row !== line).map((name) => (
                        <path key={name} ref={(path) => { wires.current[name] = path; }} fill='none' className={cn('netw-wire', order[0] === name && 'netw-wire-first', !order.includes(name) && 'netw-wire-loose', held === name && 'netw-wire-held')} />
                    ))}
                </svg>
                <div className='netw:flex netw:min-w-0 netw:items-center'>
                    <div ref={hub} className='netw-proxy netw:relative netw:w-full netw:rounded-xl netw:border-2 netw:border-primary netw:bg-card netw:px-4 netw:py-3.5'>
                        <p className='netw:text-sm netw:text-muted-foreground'>{net.program === 'velocity' ? 'Velocity' : 'BungeeCord'}</p>
                        <p className='netw:text-lg netw:font-semibold netw:break-words'>{proxy.name}</p>
                        <State live={hubLive} />
                        <p className='netw:mt-3 netw:text-sm netw:text-muted-foreground'>{t('map.join_at')}</p>
                        <CopyOnClick text={proxy.address}>
                            <button type='button' dir='ltr' className='netw-link netw:max-w-full netw:break-all netw:text-start' aria-label={t('map.copy', { address: proxy.address })}>
                                {proxy.address}
                            </button>
                        </CopyOnClick>
                    </div>
                </div>
                {net.nodes.length === 0 ? (
                    <div className='netw-empty netw:rounded-xl netw:border netw:border-dashed netw:border-border netw:px-5 netw:py-8'>
                        <p className='netw:font-medium'>{t('empty.title')}</p>
                        <p className='netw:mt-1 netw:mb-4 netw:max-w-prose netw:text-sm netw:text-muted-foreground'>{t('empty.about')}</p>
                        {may && (
                            <Button className='netw-add' disabled={full} onClick={onAdd}>
                                {t('add.button')}
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className='netw:min-w-0 netw:ps-6 netw:md:ps-0'>
                        <h2 className='netw:mb-2 netw:text-sm netw:text-muted-foreground'>{t('map.order')}</h2>
                        <ol className='netw-servers netw:flex netw:flex-col netw:gap-2'>
                            {rows.map((row, index) =>
                                row === line ? (
                                    <li key={line} ref={(item) => { items.current[line] = item; }} className='netw-line netw:pt-3 netw:pb-1 netw:text-sm netw:text-muted-foreground'>
                                        {index === last ? may && t('map.others_none') : t('map.others')}
                                    </li>
                                ) : (
                                    <Row
                                        key={row}
                                        node={nodes[row]}
                                        place={index < order.length ? index + 1 : null}
                                        live={nodes[row]?.server ? live?.[nodes[row].server!.uuid] : undefined}
                                        level={levels[row]}
                                        held={held === row}
                                        hold={(item) => { items.current[row] = item; }}
                                        handle={
                                            may && net.nodes.length > 1 ? (
                                                <button type='button' className='netw-handle' aria-label={t('map.pull', { name: row })} onPointerDown={(event) => grab(event, row)} onPointerMove={pull} onPointerUp={() => drop(true)} onPointerCancel={() => drop(false)} onKeyDown={(event) => key(event, row)}>
                                                    <GripVertical aria-hidden size={18} />
                                                </button>
                                            ) : null
                                        }
                                        may={may}
                                        up={index > 0 ? () => step(row, -1) : undefined}
                                        down={index < last && !(index === 0 && rows[1] === line) ? () => step(row, 1) : undefined}
                                        onEdit={onEdit}
                                        onRemove={onRemove}
                                    />
                                ),
                            )}
                        </ol>
                    </div>
                )}
            </div>
            <p aria-live='polite' className='netw:sr-only'>
                {said}
            </p>
            {changed && (
                <div className='netw-unsaved netw:mt-5 netw:flex netw:flex-wrap netw:items-center netw:justify-end netw:gap-3 netw:border-t netw:border-border netw:pt-4'>
                    <p className='netw:me-auto'>{t('map.changed')}</p>
                    <Button isSecondary color='grey' onClick={() => { remember(); setRows(arrange(net)); }}>
                        {t('map.discard')}
                    </Button>
                    <Button onClick={() => onOrder(order)}>{t('map.save')}</Button>
                </div>
            )}
        </Card>
    );
}

interface RowProps {
    node: Node | undefined;
    place: number | null;
    live: Live | undefined;
    level: 'danger' | 'wrong' | undefined | string;
    held: boolean;
    hold: (item: HTMLElement | null) => void;
    handle: ReactNode;
    may: boolean;
    up?: () => void;
    down?: () => void;
    onEdit: (node: Node) => void;
    onRemove: (node: Node) => void;
}

function Row({ node, place, live, level, held, hold, handle, may, up, down, onEdit, onRemove }: RowProps) {
    const { t } = useWords();
    const go = usePanelNavigate();
    if (!node) return null;
    return (
        <li ref={hold} className={cn('netw-server netw:relative netw:flex netw:items-center netw:gap-2 netw:rounded-xl netw:border netw:bg-card netw:py-2 netw:pe-1', handle ? 'netw:ps-1' : 'netw:ps-3', level === 'danger' ? 'netw:border-destructive' : level ? 'netw:border-warning' : 'netw:border-border', held && 'netw-server-held')}>
            {handle}
            <span className='netw-place netw:w-5 netw:shrink-0 netw:text-center netw:tabular-nums netw:text-muted-foreground'>{place}</span>
            <div className='netw:min-w-0 netw:flex-1'>
                <p className='netw:flex netw:flex-wrap netw:items-baseline netw:gap-x-2'>
                    <span dir='ltr' className='netw:font-medium netw:break-all'>
                        {node.name}
                    </span>
                    {place === 1 && <span className='netw-lobby netw:text-sm netw-lead'>{t('map.lobby')}</span>}
                </p>
                <p className='netw:text-sm netw:text-muted-foreground netw:break-words'>{node.server ? node.server.name : t('map.foreign', { address: node.address })}</p>
                {node.hosts.length > 0 && (
                    <p className='netw-hosts netw:truncate netw:text-sm netw:text-muted-foreground' title={node.hosts.join('\n')}>
                        <bdi dir='ltr'>{node.hosts.join(', ')}</bdi>
                    </p>
                )}
                {node.server && <State live={live} />}
            </div>
            {(may || node.server) && (
                <DropdownMenu triggerContent={<><EllipsisVertical aria-hidden size={18} /><span className='netw:sr-only'>{t('map.more', { name: node.name })}</span></>} triggerClassName='netw-handle netw-more'>
                    {may && up && <DropdownMenu.Item icon={ArrowUp} onClick={up}>{t('map.up')}</DropdownMenu.Item>}
                    {may && down && <DropdownMenu.Item icon={ArrowDown} onClick={down}>{t('map.down')}</DropdownMenu.Item>}
                    {may && <DropdownMenu.Item icon={Pencil} onClick={() => onEdit(node)}>{t('map.edit')}</DropdownMenu.Item>}
                    {node.server && <DropdownMenu.Item icon={ExternalLink} onClick={() => void go({ to: '/server/$id', params: { id: node.server!.id } })}>{t('map.open')}</DropdownMenu.Item>}
                    {may && <DropdownMenu.Item icon={Unlink} danger onClick={() => onRemove(node)}>{t('map.remove')}</DropdownMenu.Item>}
                </DropdownMenu>
            )}
        </li>
    );
}

/** A dot and words: what the server does, how many people are on, which version runs. */
export function State({ live }: { live: Live | undefined }) {
    const { t, locale } = useWords();
    const state = live?.state ?? 'looking';
    const known = ['running', 'starting', 'stopping', 'offline', 'looking'].includes(state) ? state : 'unknown';
    const count = (number: number) => number.toLocaleString(locale);
    return (
        <p className='netw-state netw:mt-0.5 netw:flex netw:flex-wrap netw:items-center netw:gap-x-3 netw:text-sm netw:tabular-nums'>
            <span className='netw:inline-flex netw:items-center netw:gap-2'>
                <span aria-hidden className={cn('netw-dot', `netw-dot-${known}`)} />
                {t(`state.${known}`)}
            </span>
            {live?.online != null && <span className='netw-players'>{t('map.players', { count: live.max ?? 0, online: count(live.online), max: count(live.max ?? 0) })}</span>}
            {live?.version && <span className='netw:text-muted-foreground netw:break-words'>{live.version}</span>}
        </p>
    );
}
