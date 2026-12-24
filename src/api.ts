import { http } from '@pterodactyl/sdk';

export interface Node {
    name: string;
    address: string;
    /** Null: an address that belongs to none of your servers. */
    server: { uuid: string; id: string; name: string } | null;
    locked: boolean;
    hosts: string[];
}

export interface Settings {
    motd: string;
    max: number;
    announce: boolean | null;
    log: boolean;
}

export interface Net {
    program: 'velocity' | 'bungee';
    nodes: Node[];
    order: string[];
    forwarding: 'none' | 'legacy' | 'bungeeguard' | 'modern';
    online: boolean;
    settings: Settings;
}

export interface Waiting {
    uuid: string;
    name: string;
    how: 'reload' | 'restart';
    proxy: boolean;
}

export interface ProxyPage {
    role: 'proxy';
    /** Without settings yet: the program the proxy starts when it is a web page saved by mistake. */
    web?: string | null;
    versions?: boolean;
    /** How many servers Plans allows behind this proxy; 0 is no limit of the plan. */
    most: number;
    can: { change: boolean; icon: boolean };
    address: string;
    network: Net | null;
    undo?: { id: number; by: string | null; at: string; files: { server: string; path: string }[]; port: { server: string; address: string } | null; may: boolean; renewed: boolean } | null;
    waiting?: Waiting[];
    may_restart?: boolean;
    job?: string | null;
}

export interface GamePage {
    role: 'server';
    can: { change: boolean };
    proxies: { uuid: string; id: string; name: string; as: string | null; ready: boolean; full: number; can: boolean }[];
}

export type PageData = ProxyPage | GamePage | { role: 'none' };

export interface Live {
    state: string;
    online: number | null;
    max: number | null;
    version: string | null;
}

export type Step =
    | { do: 'add'; server: string; name: string; join: boolean }
    | { do: 'remove'; name: string; direct: boolean }
    | { do: 'rename'; name: string; to: string }
    | { do: 'order'; names: string[] }
    | { do: 'hosts'; name: string; hosts: string[] }
    | { do: 'forwarding'; mode: 'modern' | 'legacy' }
    | { do: 'secret' }
    | { do: 'link' | 'address'; name: string }
    | { do: 'clean' }
    | ({ do: 'settings' } & Partial<Omit<Settings, 'announce'> & { announce: boolean; online: boolean }>);

export interface Check {
    word: string;
    level: 'danger' | 'wrong' | 'note';
    name: string;
    names: Record<string, string>;
    repair: { steps: Step[] } | { start: string } | { private: string } | null;
}

export interface Candidate {
    uuid: string;
    name: string;
    egg: string;
    near: boolean;
    may: boolean;
    /** Plans does not leave Network open on it: listed, not to be chosen. */
    closed: boolean;
    /** How many others may read its files; null when that is not for this person to know. */
    readers: number | null;
}

export type Line = ['same' | 'out' | 'in' | 'gap', number, string];

export interface Plan {
    files: { server: string; path: string; new: boolean; lines: Line[] }[];
    notes: { word: string; name: string; count?: number | null }[];
    print: string;
}

const at = (server: string, path = '') => `/api/client/servers/${server}/extensions/network${path}`;
/** Several files on several servers are read for these. */
const slow = { timeout: 90_000 };

export const api = {
    page: async (server: string) => (await http.get<PageData>(at(server), slow)).data,
    live: async (server: string) => (await http.get<{ servers: Record<string, Live> }>(at(server, '/live'), slow)).data.servers,
    checks: async (server: string) => (await http.get<{ checks: Check[] }>(at(server, '/checks'), slow)).data.checks,
    servers: async (server: string) => (await http.get<{ secret: boolean; servers: Candidate[] }>(at(server, '/servers'), slow)).data,
    plan: async (server: string, steps: Step[]) => (await http.post<Plan>(at(server, '/plan'), { steps }, slow)).data,
    apply: async (server: string, steps: Step[], print: string) => (await http.post(at(server, '/apply'), { steps, print }, slow)).data,
    undo: async (server: string, id: number) => (await http.post(at(server, '/undo'), { id }, slow)).data,
    restart: async (server: string, start?: string) => (await http.post<{ job: string }>(at(server, '/restart'), start ? { start } : {}, slow)).data.job,
    all: async (server: string, all: 'start' | 'stop') => (await http.post<{ job: string }>(at(server, '/restart'), { all }, slow)).data.job,
    hide: async (server: string, name: string) => (await http.post(at(server, '/private'), { name }, slow)).data,
    icon: async (server: string) => (await http.get<{ icon: string | null }>(at(server, '/icon'))).data.icon,
    putIcon: async (server: string, icon: string) => (await http.post(at(server, '/icon'), { icon })).data,
    dropIcon: async (server: string) => (await http.delete(at(server, '/icon'))).data,
};

/** Our own answers carry a word when something cannot be done; the languages have a sentence for each. */
export function stopOf(error: unknown): { stop: string; names: Record<string, string> } | null {
    const data = (error as { response?: { data?: { stop?: unknown; names?: Record<string, string> } } } | null)?.response?.data;
    return typeof data?.stop === 'string' ? { stop: data.stop, names: data.names ?? {} } : null;
}
