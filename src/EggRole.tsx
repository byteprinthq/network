import { Label, Select, type FormExtension } from '@pterodactyl/sdk';
import { useWords } from './words';

/** On the page of an egg: what its servers are in a network. */
export const EggRole: FormExtension<{ role: string | null }, 'admin.egg'> = ({ field }) => {
    const { t, silent } = useWords();
    const one = field('role');
    if (silent) return null;
    return (
        <div className='netw-egg'>
            <Label htmlFor={one.id}>{t('egg.role')}</Label>
            <Select
                id={one.id}
                value={one.value ?? 'auto'}
                options={(['auto', 'proxy', 'server', 'none'] as const).map((value) => ({ value, label: t(`egg.${value}`) }))}
                hasError={!!one.error}
                aria-describedby={`${one.id}-help`}
                onChange={(value) => one.setValue(value === 'auto' ? null : String(value))}
            />
            <p id={`${one.id}-help`} className={one.error ? 'input-help error' : 'input-help'}>
                {one.error ?? t('egg.help')}
            </p>
        </div>
    );
};
