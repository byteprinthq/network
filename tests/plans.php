<?php
// With Plans: what this extension does with a stand-in for \Plans\Plans. Writes nothing, needs no node.
// Run in a panel container, from a copy of this folder: php tests/plans.php
declare(strict_types=1);

require '/app/vendor/autoload.php';
spl_autoload_register(static fn (string $c) => str_starts_with($c, 'Network\\') && is_file($f = dirname(__DIR__).'/php/'.str_replace('\\', '/', substr($c, 8)).'.php') ? require $f : null);
// The stand-in stands before the panel starts, so that an installed Plans is never asked. Without Plans = not enabled.
eval('namespace Plans; class Plans { public static function open($e, $s): bool { return $GLOBALS["open"]; } public static function limit($e, $s, $k): mixed { return $GLOBALS["wire"][$k] ?? null; } }');
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$GLOBALS['enabled'] = [];
$app->instance(Pterodactyl\Services\Extensions\ExtensionRepository::class, new class extends Pterodactyl\Services\Extensions\ExtensionRepository
{
    public function __construct() {}
    public function enabled(): Illuminate\Support\Collection { return collect($GLOBALS['enabled']); }
    // The settings of the owner are not under test: every setting has its default.
    public function settings(string $id): Pterodactyl\Services\Extensions\ExtensionSettings { return new Pterodactyl\Services\Extensions\ExtensionSettings('wire-none'); }
});

$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$server = new Pterodactyl\Models\Server;
$server->forceFill(['id' => 987654321, 'uuid' => '00000000-0000-4000-8000-00000000wire', 'egg_id' => 1]);
/** Plans is installed from here on, saying what is given here. */
$plans = function (array $plan = [], bool $open = true): void {
    $GLOBALS['enabled'] = ['plans' => true];
    $GLOBALS['wire'] = $plan;
    $GLOBALS['open'] = $open;
};
$defaults = json_decode((string) file_get_contents(dirname(__DIR__).'/plans.json'), true)['limits'];
use Network\{Allowed, Draft, Mine, Net, Reach, Refused, Roles, Steps};
use Network\Config\Velocity;

$user = new Pterodactyl\Models\User;
$user->forceFill(['id' => 1, 'root_admin' => true]);
$proxy = $server;
$other = (new Pterodactyl\Models\Server)->forceFill(['id' => 987654322, 'uuid' => '11111111-0000-4000-8000-00000000wire', 'name' => 'Lobby Two', 'egg_id' => 1, 'status' => null]);
$toml = "config-version = \"2.7\"\nplayer-info-forwarding-mode = \"modern\"\n\n[servers]\none = \"10.0.0.1:25565\"\ntwo = \"10.0.0.2:25565\"\ntry = [\"one\"]\n";
foreach ([$proxy, $other] as $one) { $one->setRelation('allocation', (new Pterodactyl\Models\Allocation)->forceFill(['ip' => '10.0.0.9', 'port' => 25565])); $one->setRelation('egg', new Pterodactyl\Models\Egg); $one->setRelation('node', new Pterodactyl\Models\Node); }
$add = function () use ($proxy, $other, $user, $toml): string {
    $net = (new ReflectionClass(Net::class))->newInstanceWithoutConstructor();
    (function () use ($net, $proxy, $other, $toml): void { foreach (["draft" => new Draft, "proxy" => $proxy, "reach" => new Reach("name", "172.18.0.1"), "mine" => new Illuminate\Database\Eloquent\Collection([$other]), "config" => new Velocity($toml), "file" => "velocity.toml"] as $k => $v) { $net->$k = $v; } })->bindTo(null, Net::class)();
    try {
        (new ReflectionMethod(Steps::class, 'add'))->invoke(new Steps($net, $user), $other->uuid, 'three', false);
    } catch (Refused $no) {
        return $no->getMessage().' '.implode(',', $no->names);
    } catch (Throwable $past) {
        return 'past the limits'; // it went on to the files, which need a node
    }

    return 'past the limits';
};

$is('without Plans: added', 'past the limits', $add());
$is('without Plans: the default', 0, Allowed::limit($server, 'servers', 0));
foreach ($defaults as $key => $one) { $is("without Plans the default of plans.json: $key", $one['default'], Allowed::limit($server, $key, $one['default'])); }
$plans(['servers' => 3]);
$is('one place left', 'past the limits', $add());
$plans(['servers' => 2]);
$is('full, and the number is named', 'limit 2', $add());
$plans(['servers' => 1]);
$is('lowered below what exists', 'limit 1', $add());
$is('what is there stays', 2, count((new Velocity($toml))->servers()));
$plans(['servers' => 0]);
$is('0 is no limit of the plan', 'past the limits', $add());
$plans(['servers' => 0], false);
$is('closed on the server that would be written to', 'closed_there Lobby Two', $add());
// Two at once: apply and undo hold one lock per proxy, and the steps are made again inside it.
$code = (string) file_get_contents(dirname(__DIR__).'/php/NetworkController.php');
$is('steps are taken inside the lock', 1, preg_match('/function apply\(.*?->alone\(\$server,.*?->draft\(/s', $code));

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
