<?php
// The servers of tests/run.sh, made on the panel and its node, and taken away again with "clean". Everything that begins with "network run" or "networkrun-" is ours.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\{CreatesServers, DeletesServers};
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{Allocation, Egg, Node, Server, User};

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (Server::query()->where('name', 'like', 'network run %')->get() as $old) {
    app(DeletesServers::class)->withForce()->delete($old);
}
Egg::query()->where('name', 'like', 'network run %')->get()->each->delete();
User::query()->where('username', 'like', 'networkrun-%')->delete();
Allocation::query()->where('ip_alias', 'networkrun')->delete();
if (($argv[1] ?? '') === 'clean') {
    exit("Cleaned.\n");
}

$admin = User::query()->where('root_admin', true)->orderBy('id')->firstOrFail();
User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => 'networkrun-person', 'email' => 'networkrun-person@example.test', 'name_first' => 'Test', 'name_last' => 'Person', 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
$egg = function (string $name, array $more): Egg {
    $egg = Egg::query()->where('name', 'Test game')->firstOrFail()->replicate();
    $egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => "network run $name", 'docker_images' => ['Test' => '~byteprint-game:1'], 'script_install' => "#!/bin/bash\n",
        'config_startup' => '{"done": "Done ("}', 'config_stop' => 'stop', 'config_files' => '{}', 'features' => [], ...$more])->save();

    return $egg;
};
$place = fn (string $ip, int $port): Allocation => Allocation::query()->forceCreate(['node_id' => Node::query()->orderBy('id')->value('id'), 'ip' => $ip, 'ip_alias' => 'networkrun', 'port' => $port]);
$make = function (string $name, Egg $egg, Allocation $at, int $disk = 1000) use ($admin): Server {
    $server = app(CreatesServers::class)->create(['name' => "network run $name", 'description' => '', 'owner_id' => $admin->id, 'egg_id' => $egg->id, 'image' => '~byteprint-game:1', 'startup' => $egg->startup,
        'environment' => [], 'memory' => 512, 'swap' => 0, 'disk' => $disk, 'io' => 500, 'cpu' => 200, 'database_limit' => 0, 'allocation_limit' => 2, 'backup_limit' => 3, 'allocation_id' => $at->id, 'skip_scripts' => true]);
    for ($end = time() + 120; $server->fresh()->status !== null && time() < $end; usleep(500_000)) {
    }
    if ($server->fresh()->status !== null) {
        throw new RuntimeException("$name was not installed by the node: {$server->fresh()->status}");
    }

    return $server->fresh();
};

$proxy = $make('proxy', $egg('Velocity', ['startup' => 'java -jar velocity.jar', 'config_files' => '{"velocity.toml": {"parser": "file", "find": {}}}']), $place('0.0.0.0', 47821));
$game = $make('paper', $egg('Paper', ['startup' => 'java -jar server.jar', 'config_files' => '{"server.properties": {"parser": "properties", "find": {}}}', 'features' => ['eula']]), $place('0.0.0.0', 47822));
$place('127.0.0.1', 47830);
Daemon::server($proxy)->files()->putContent('/velocity.toml', <<<'T'
config-version = "2.7"
motd = "<#09add3>A Velocity Server"
show-max-players = 500
online-mode = true
player-info-forwarding-mode = "NONE"
forwarding-secret-file = "forwarding.secret"

[servers]
try = []

[forced-hosts]

[advanced]
compression-threshold = 256
T);
$files = Daemon::server($game)->files();
$files->putContent('/server.properties', "online-mode=true\nserver-port=47822\nserver-ip=\nmotd=A Minecraft Server\n");
$files->createDirectory('config', '/');
$files->putContent('/config/paper-global.yml', "proxies:\n  velocity:\n    enabled: false\n    online-mode: true\n    secret: ''\n");
$files->putContent('/spigot.yml', "settings:\n  bungeecord: false\n");
echo "Made.\n";
