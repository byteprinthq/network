import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { EggRole } from './EggRole';
import { useOpen } from './plans';

export default definePterodactylExtension({
    setup({ screens, forms }) {
        screens.register('main', () => import('./Page'), {
            // Minecraft eggs carry the feature "eula", proxies start with Java. Other games do not see the entry.
            // And only where Plans leaves it open. The hook first: it is not to be skipped.
            visible: function useHere({ server }) {
                const open = useOpen('network', server);
                return open && !!server && (/(^|[\s/])java\s/.test(server.attributes.invocation) || !!server.attributes.egg_features?.includes('eula'));
            },
        });
        forms.extend('admin.egg', EggRole);
    },
});
