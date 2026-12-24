/** The two lines of the server list. Velocity writes colours as <red>, BungeeCord as &c. This reads both, for the preview. */
export type Style = 'mini' | 'codes';

export interface Piece {
    text: string;
    color: string;
    bold?: boolean;
    italic?: boolean;
    underlined?: boolean;
    strikethrough?: boolean;
}

/** The sixteen colours of the game, with the sign BungeeCord uses for them. */
export const colors = {
    black: ['0', '#000000'],
    dark_blue: ['1', '#0000aa'],
    dark_green: ['2', '#00aa00'],
    dark_aqua: ['3', '#00aaaa'],
    dark_red: ['4', '#aa0000'],
    dark_purple: ['5', '#aa00aa'],
    gold: ['6', '#ffaa00'],
    gray: ['7', '#aaaaaa'],
    dark_gray: ['8', '#555555'],
    blue: ['9', '#5555ff'],
    green: ['a', '#55ff55'],
    aqua: ['b', '#55ffff'],
    red: ['c', '#ff5555'],
    light_purple: ['d', '#ff55ff'],
    yellow: ['e', '#ffff55'],
    white: ['f', '#ffffff'],
} as const;

type Look = Omit<Piece, 'text' | 'color'> & { color?: string; fade?: string[] };

const plain = '#aaaaaa';
const looks: Record<string, Look> = {
    bold: { bold: true }, b: { bold: true }, italic: { italic: true }, i: { italic: true }, em: { italic: true },
    underlined: { underlined: true }, u: { underlined: true }, strikethrough: { strikethrough: true }, st: { strikethrough: true },
};
const codes: Record<string, Look> = { l: { bold: true }, o: { italic: true }, n: { underlined: true }, m: { strikethrough: true } };
const named = (name: string): string | undefined => (/^#[0-9a-f]{6}$/i.test(name) ? name.toLowerCase() : colors[name.replace('grey', 'gray') as keyof typeof colors]?.[1]);

export function read(text: string, style: Style): Piece[][] {
    const pieces = style === 'mini' ? mini(text) : coded(text);
    const lines: Piece[][] = [[]];
    for (const piece of pieces) {
        piece.text.split('\n').forEach((part, index) => {
            if (index > 0) lines.push([]);
            if (part) lines[lines.length - 1].push({ ...piece, text: part });
        });
    }
    return lines.slice(0, 2);
}

function coded(text: string): Piece[] {
    const pieces: Piece[] = [];
    let look: Look = {};
    let rest = text;
    while (rest) {
        const code = rest.match(/^[&§](?:#([0-9a-f]{6})|([0-9a-fk-or]))/i);
        if (code) {
            const sign = code[2]?.toLowerCase();
            const color = code[1] ? `#${code[1].toLowerCase()}` : Object.values(colors).find(([one]) => one === sign)?.[1];
            if (color) look = { color };
            else if (sign === 'r') look = {};
            else look = { ...look, ...codes[sign!] };
            rest = rest.slice(code[0].length);
        } else {
            const next = rest.slice(1).search(/[&§]/);
            const part = next < 0 ? rest : rest.slice(0, next + 1);
            pieces.push({ ...look, text: part, color: look.color ?? plain });
            rest = rest.slice(part.length);
        }
    }
    return pieces;
}

function mini(text: string): Piece[] {
    const pieces: Piece[] = [];
    const open: { name: string; look: Look; from: number }[] = [];
    const write = (part: string) => {
        if (!part) return;
        const { fade: _, ...look } = Object.assign({}, ...open.map((one) => one.look)) as Look;
        pieces.push({ ...look, text: part, color: look.color ?? plain });
    };
    const close = (at: number) => {
        for (const one of open.splice(at).reverse()) if (one.look.fade) spread(pieces, one.from, one.look.fade);
    };
    for (const part of text.split(/(\\<|<[^<>]*>)/)) {
        const tag = part.match(/^<(\/?)([!?#\w-]+)((?::[^>]*)?)\/?>$/);
        if (part === '\\<') write('<');
        else if (!tag) write(part);
        else {
            const [, end, raw, more] = tag;
            const name = raw.toLowerCase();
            const values = more.split(':').slice(1);
            const color = named(['color', 'colour', 'c'].includes(name) ? (values[0] ?? '') : name);
            if (end) {
                const at = open.findLastIndex((one) => one.name === name);
                if (at >= 0) close(at);
            } else if (name === 'newline' || name === 'br') write('\n');
            else if (name === 'reset') close(0);
            else if (color) open.push({ name, look: { color }, from: pieces.length });
            else if (looks[name]) open.push({ name, look: looks[name], from: pieces.length });
            else if (name === 'gradient' || name === 'rainbow') {
                const fade = values.map(named).filter((one): one is string => !!one);
                open.push({ name, from: pieces.length, look: { fade: name === 'rainbow' ? ['#ff5555', '#ffff55', '#55ff55', '#55ffff', '#5555ff', '#ff55ff'] : fade.length > 1 ? fade : ['#ffffff', '#000000'] } });
            } else write(part);
        }
    }
    close(0);
    return pieces;
}

/** Gives every letter from a place on its own colour between the given ones. */
function spread(pieces: Piece[], from: number, fade: string[]) {
    const parts = pieces.splice(from);
    const count = parts.reduce((sum, one) => sum + [...one.text].length, 0);
    let at = 0;
    for (const part of parts) {
        for (const letter of part.text) {
            const place = count < 2 ? 0 : (at++ / (count - 1)) * (fade.length - 1);
            const first = Math.min(Math.floor(place), fade.length - 2);
            pieces.push({ ...part, text: letter, color: part.color === plain ? mix(fade[first], fade[first + 1], place - first) : part.color });
        }
    }
}

function mix(a: string, b: string, share: number): string {
    const part = (color: string, at: number) => parseInt(color.slice(at, at + 2), 16);
    return `#${[1, 3, 5].map((at) => Math.round(part(a, at) + (part(b, at) - part(a, at)) * share).toString(16).padStart(2, '0')).join('')}`;
}

/** Puts a colour or a look around what is selected. */
export function wrap(text: string, from: number, to: number, look: string, style: Style): { text: string; from: number; to: number } {
    const inside = text.slice(from, to);
    const code = look in colors ? colors[look as keyof typeof colors][0] : { bold: 'l', italic: 'o', underlined: 'n' }[look];
    const [before, after] = style === 'mini' ? [`<${look}>`, `</${look}>`] : [`&${code}`, inside ? '&r' : ''];
    return { text: text.slice(0, from) + before + inside + after + text.slice(to), from: from + before.length, to: to + before.length };
}
