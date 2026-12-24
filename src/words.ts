import { http, httpErrorToHuman, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { stopOf } from './api';

type Say = (key: string, values?: Record<string, string | number>) => string;
type Words = { [key: string]: string | Words };

const GROUP = 'ext-network::ui';

async function load(language: string): Promise<Words> {
    const { data } = await http.get<Record<string, Record<string, Words>>>('/locales/locale.json', { params: { locale: language, namespace: GROUP } });
    return data[language]?.[GROUP] ?? {};
}

function find(words: Words | undefined, key: string): string | undefined {
    const found = key.split('.').reduce<string | Words | undefined>((from, part) => (typeof from === 'object' ? from[part] : undefined), words);
    return typeof found === 'string' ? found : undefined;
}

/** The form of a sentence for a number, "players_few", when the language has one; else the sentence itself. */
const read = (words: Words | undefined, key: string, count: string | number | undefined, language: string) =>
    (typeof count === 'number' ? find(words, `${key}_${new Intl.PluralRules(language).select(count)}`) : undefined) ?? find(words, key);

/** "Hub, Survival", with the comma of the language. */
export const listed = (all: string[], locale: string) => all.map((one) => `\u2068${one}\u2069`).join(locale.startsWith('ar') ? '، ' : locale.startsWith('zh') ? '、' : ', ');

/** "10 Dec 2026, 14:05": the American order can be read in two ways. */
export const moment = (date: string, locale: string) =>
    new Intl.DateTimeFormat(locale.startsWith('en') ? 'en-GB' : locale, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(date));

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code.
 *
 * For any language but English the panel asks its own route for two at once ("ar+en"), and that route refuses. Then people
 * would read the names of the words, so in that case each language is asked for by itself.
 */
export function useWords() {
    const { t: panel, locale, ready } = useExtensionTranslation('ui');
    const missing = panel('title') === 'title';
    const languages = [...new Set([locale, locale.slice(0, 2).toLowerCase(), 'en'])];
    const { data } = useQuery({
        queryKey: ['network', 'words', locale],
        queryFn: async () => {
            const all = await Promise.all(languages.map((one) => load(one).catch(() => ({}) as Words)));
            if (!all.some((one) => find(one, 'title'))) throw new Error('No words');
            return all;
        },
        // Not before the panel has tried: until then nothing is said rather than the names of the words.
        enabled: ready && missing,
        // Until they are here the page waits. It never shows the names of the words.
        retry: true,
        retryDelay: 2500,
        staleTime: Infinity,
        gcTime: Infinity,
    });
    const own: Say = (key, values = {}) => {
        if (!data) return '';
        const words = data.map((one, at) => read(one, key, values.count, languages[at])).find((one) => one !== undefined) ?? key;
        return words.replace(/\{\{([\w.-]+)\}\}/g, (all, name: string) => String(values[name] ?? all));
    };
    // The panel itself knows no direction, so the parts of this extension say their own.
    const dir = /^(ar|fa|he|ur)\b/i.test(locale) ? ('rtl' as const) : undefined;
    const say: Say = missing ? own : panel;
    // Names, addresses and numbers keep their own direction inside a sentence that runs from right to left.
    const t: Say = dir ? (key, values = {}) => say(key, Object.fromEntries(Object.entries(values).map(([name, value]) => [name, typeof value === 'string' ? `\u2068${value}\u2069` : value]))) : say;
    const problem = (error: unknown) => {
        const no = stopOf(error);
        return no ? t(`stops.${no.stop}`, no.names) : httpErrorToHuman(error);
    };
    return { t, silent: missing && !data, locale, dir, problem };
}
