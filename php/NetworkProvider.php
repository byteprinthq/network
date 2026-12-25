<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Egg;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class NetworkProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $this->registerPermissions('Permissions for a network of several Minecraft servers behind a proxy.', [
            'view' => 'Allows a user to see the network of a proxy. They also need the permissions to list and read its files.',
            'change' => 'Allows a user to add, arrange and remove servers and to change the settings of the proxy. They also need the file permissions on the proxy and on each server they connect, and those for power to restart them.',
        ]);
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('way', 'way', 'name', ['in:name,port'])->field('select', [
                ['value' => 'name', 'label' => 'By the name of the container (recommended)'],
                ['value' => 'port', 'label' => 'By the port on the node'],
            ])->label('How a proxy reaches servers on the same node')
                ->help('The first way works with the network Wings creates by itself. Choose the second when "enable_icc" is off in the settings of Wings, or when it uses a network of your own.'),
            Setting::make('gateway', 'gateway', '172.18.0.1', ['required', 'ip'])
                ->label('Address of the node inside the network of Wings')
                ->help('"docker.network.interface" in the config.yml of Wings. Ports on 127.0.0.1 are reached there. It has to be the same on all nodes with proxies.'),
            Setting::make('ask', 'ask', true, ['boolean'])->field('toggle')
                ->label('Show how many people are on')
                ->help('The panel asks the running servers at their game port, like the server list of the game does.'),
            Setting::make('private', 'private', false, ['boolean'])->field('toggle')
                ->label('People may move a server behind their proxy to a private port')
                ->help('It gets a free allocation with the address 127.0.0.1 from the same node and gives its public one back. Administrators may always do this.'),
        ]));
        $this->registerFields(Egg::class, EggFields::class);
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerCommands([TidyCommand::class]);
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->command('network:tidy')->daily()->withoutOverlapping(60)->runInBackground());
        // The files are gone by then: nothing of this extension can be loaded any more in here.
        Event::listen(static function (ExtensionRemoved $removed): void {
            if ($removed->identifier !== 'network') {
                return;
            }
            // While a table waits to be dropped, everybody else waits behind it. So it gives up soon, and then at least nothing is left inside.
            $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
            try {
                $mysql && DB::statement('SET SESSION lock_wait_timeout = 5');
                Schema::dropIfExists('network_changes');
                DB::table('migrations')->where('migration', '2026_12_23_000000_create_network_changes_table')->delete();
            } catch (QueryException) {
                DB::table('network_changes')->delete();
            } finally {
                $mysql && DB::statement('SET SESSION lock_wait_timeout = @@GLOBAL.lock_wait_timeout');
            }
        });
    }
}
