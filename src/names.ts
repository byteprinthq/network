/** Names inside a network: short, without spaces, because people type them after /server. */
export const fits = (name: string) => /^[a-z0-9][a-z0-9_-]{0,29}$/i.test(name) && name.toLowerCase() !== 'try';

export function short(name: string, taken: string[]): string {
    const plain = name.normalize('NFKD').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 24).replace(/-+$/, '');
    const base = fits(plain) ? plain : 'server';
    for (let number = 1; ; number++) {
        const one = number === 1 ? base : `${base}-${number}`;
        if (!taken.includes(one)) return one;
    }
}

export const isHost = (host: string) => /^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9][a-z0-9-]{0,61}[a-z0-9]$/.test(host);
