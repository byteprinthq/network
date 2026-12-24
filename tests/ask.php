<?php
// Asks every route as administrator, as a person with and without the rights, as a stranger, as nobody, and with wrong input.
// The database is rolled back and nothing is written to a server. Usage, inside a panel with the extension:
// php ask.php <name of a proxy that has started once> <name of a server that is not in its network>
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Queue};
use Pterodactyl\Models\{Server, Subuser, User};

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$proxy = Server::query()->where('name', $argv[1] ?? '')->firstOrFail();
$game = Server::query()->where('name', $argv[2] ?? '')->firstOrFail();
$admin = User::query()->where('root_admin', true)->firstOrFail();
$person = User::query()->where('root_admin', false)->firstOrFail();
DB::beginTransaction();
Queue::fake();
config(['cache.limiter' => 'array']);

$last = null;
$ask = function (?User $user, string $how, string $path, array $body = [], ?Server $server = null) use ($app, $kernel, $proxy, &$last): string {
    $r = Request::create('/api/client/servers/'.($server ?? $proxy)->uuid."/extensions/network$path", $how, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $how === 'GET' ? null : json_encode((object) $body));
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    // A real request starts with a new controller, which has not looked at any rights yet.
    foreach ($app['router']->getRoutes() as $route) { $route->flushController(); }
    if ($user) { $app['auth']->guard('web')->setUser($user->fresh()); }
    $a = $kernel->handle($r);
    $last = json_decode($a->getContent(), true);

    return $a->getStatusCode().' '.substr($a->getContent(), 0, 300);
};
$wrong = $asked = 0;
$see = function (string $name, string $want, string $got) use (&$wrong, &$asked): void {
    $asked++;
    if (! str_starts_with($got, $want)) { $wrong++; echo "WRONG $name: wanted $want, got $got\n"; }
};
$fact = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$add = ['do' => 'add', 'server' => $game->uuid, 'name' => 'asked', 'join' => true];
$icon = 'data:image/png;base64,'.base64_encode((function (): string { ob_start(); imagepng(imagecreatetruecolor(64, 64)); return ob_get_clean(); })());
$reads = ['/', '/live', '/checks', '/icon'];
$writes = [['GET', '/servers', []], ['POST', '/plan', ['steps' => [$add]]], ['POST', '/apply', ['steps' => [$add], 'print' => str_repeat('0', 64)]], ['POST', '/undo', ['id' => 0]], ['POST', '/restart', []], ['POST', '/private', ['name' => 'x']], ['POST', '/icon', ['icon' => $icon]], ['DELETE', '/icon', []]];

foreach ($reads as $path) { $see("nobody $path", '401', $ask(null, 'GET', $path)); $see("stranger $path", '404', $ask($person, 'GET', $path)); $see("admin $path", '200', $ask($admin, 'GET', $path)); }
foreach ($writes as [$how, $path, $body]) { $see("nobody $how $path", '401', $ask(null, $how, $path, $body)); $see("stranger $how $path", '404', $ask($person, $how, $path, $body)); }

$sub = Subuser::query()->forceCreate(['user_id' => $person->id, 'server_id' => $proxy->id, 'permissions' => ['websocket.connect']]);
$with = function (string ...$rights) use ($sub): void { $sub->forceFill(['permissions' => ['websocket.connect', ...$rights]])->save(); };
foreach ($reads as $path) { $see("without the right $path", '403', $ask($person, 'GET', $path)); }
$with('ext.network.view');
foreach ($reads as $path) { $see("right without files $path", '403', $ask($person, 'GET', $path)); }
$with('ext.network.view', 'file.read', 'file.read-content');
foreach ($reads as $path) { $see("may look $path", '200', $ask($person, 'GET', $path)); }
foreach ($writes as [$how, $path, $body]) { $see("may only look $how $path", '403', $ask($person, $how, $path, $body)); }
$with('ext.network.view', 'ext.network.change', 'file.read', 'file.read-content');
foreach (array_slice($writes, 1, 3) as [$how, $path, $body]) { $see("change without writing files $how $path", '403', $ask($person, $how, $path, $body)); }
$with('ext.network.view', 'ext.network.change', ...Network\Mine::FILES);
$see('list for the person', '200', $ask($person, 'GET', '/servers'));
$fact('no servers of others', false, in_array($game->uuid, array_column($last['servers'], 'uuid'), true));
$see('adding a server of others', '404 {"stop":"not_yours"', $ask($person, 'POST', '/plan', ['steps' => [$add]]));
$ask($person, 'GET', '/');
$names = array_filter(array_map(fn (array $node): ?string => $node['server']['name'] ?? null, $last['network']['nodes']));
$fact('names of others stay away', [], array_values(array_diff($names, $person->accessibleServers()->pluck('name')->all())));
$see('undo needs the right to delete', '403', $ask($person, 'POST', '/undo', ['id' => 0]));
$see('private port only for administrators', '403', $ask($person, 'POST', '/private', ['name' => 'x']));
$behind = Subuser::query()->forceCreate(['user_id' => $person->id, 'server_id' => $game->id, 'permissions' => ['websocket.connect', 'file.read']]);
$see('adding without file rights behind', '404 {"stop":"not_yours"', $ask($person, 'POST', '/plan', ['steps' => [$add]]));
$ask($person, 'GET', '/servers'); $mine = array_column($last['servers'], 'may', 'uuid');
$fact('shown as locked', false, $mine[$game->uuid] ?? null);
$behind->forceFill(['permissions' => ['websocket.connect', ...Network\Mine::FILES]])->save();
$see('adding with file rights', '200', $ask($person, 'POST', '/plan', ['steps' => [$add]]));
$fact('no secret in the plan', 0, preg_match('/secret: (?!.*••••|\'\')/', json_encode($last, JSON_UNESCAPED_UNICODE)));

$see('plan', '200', $ask($admin, 'POST', '/plan', ['steps' => [$add]]));
$servers = array_unique(array_column($last['files'], 'server')); sort($servers); $both = [$proxy->name, $game->name]; sort($both);
$fact('files of both sides', $both, array_values($servers));
$print = $last['print']; $ask($admin, 'POST', '/plan', ['steps' => [$add]]); $fact('the same plan twice', $print, $last['print']);
$see('another plan than seen', '409 {"stop":"changed_meanwhile"', $ask($admin, 'POST', '/apply', ['steps' => [$add], 'print' => str_repeat('0', 64)]));
$bad = [
    'no steps' => [], 'steps as text' => 'x', 'unknown step' => [['do' => 'explode']], 'no server' => [['server' => null] + $add], 'path as server' => [['server' => '../x'] + $add], 'name with a line' => [['name' => "a\nb = 1"] + $add],
    'name with a space' => [['name' => 'a b'] + $add], 'name try' => [['name' => 'try'] + $add], 'long name' => [['name' => str_repeat('a', 31)] + $add], 'join as text' => [['join' => 'yes'] + $add], 'order as text' => [['do' => 'order', 'names' => 'a']],
    'same name twice' => [['do' => 'order', 'names' => ['a', 'a']]], 'mode' => [['do' => 'forwarding', 'mode' => 'none']], 'motd with signs' => [['do' => 'settings', 'motd' => "a\x07"]], 'three lines' => [['do' => 'settings', 'motd' => "a\nb\nc"]],
    'players below zero' => [['do' => 'settings', 'max' => -1]], 'players as text' => [['do' => 'settings', 'max' => '5']], 'switch as text' => [['do' => 'settings', 'online' => 'false']],
];
foreach ($bad as $name => $steps) { $see("plan, $name", '422', $ask($admin, 'POST', '/plan', ['steps' => $steps])); $see("apply, $name", '422', $ask($admin, 'POST', '/apply', ['steps' => $steps, 'print' => $print])); }
$see('apply without a plan', '422', $ask($admin, 'POST', '/apply', ['steps' => [$add]]));
foreach (['order' => ['do' => 'order', 'names' => ['nobody']], 'remove' => ['do' => 'remove', 'name' => 'nobody', 'direct' => true], 'rename' => ['do' => 'rename', 'name' => 'nobody', 'to' => 'x'], 'link' => ['do' => 'link', 'name' => 'nobody'], 'address' => ['do' => 'address', 'name' => 'nobody']] as $name => $step) { $see("$name of nobody", '409 {"stop":"not_there"', $ask($admin, 'POST', '/plan', ['steps' => [$step]])); }
$see('the same server twice', '409 {"stop":"twice"', $ask($admin, 'POST', '/plan', ['steps' => [$add, ['name' => 'other'] + $add]]));
$see('the proxy behind itself', '404 {"stop":"not_yours"', $ask($admin, 'POST', '/plan', ['steps' => [['server' => $proxy->uuid] + $add]]));
foreach (['host' => 'no host', 'host with a path' => 'a.b/c', 'one word' => 'localhost', 'capital' => 'A.example.com'] as $name => $host) { $see("hosts, $name", '422', $ask($admin, 'POST', '/plan', ['steps' => [$add, ['do' => 'hosts', 'name' => 'asked', 'hosts' => [$host]]]])); }
foreach (['text' => 'x', 'svg' => 'data:image/svg+xml;base64,PHN2Zz4=', 'nothing' => null, 'large' => 'data:image/png;base64,'.str_repeat('A', 100_001)] as $name => $x) { $see("icon, $name", '422', $ask($admin, 'POST', '/icon', ['icon' => $x])); }
$see('icon, broken', '422 {"stop":"no_icon"', $ask($admin, 'POST', '/icon', ['icon' => 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nrest")]));
$see('undo of nothing', '409 {"stop":"changed_meanwhile"', $ask($admin, 'POST', '/undo', ['id' => 999999]));
$see('start of a server elsewhere', '409 {"stop":"nothing_to_do"', $ask($admin, 'POST', '/restart', ['start' => '00000000-0000-4000-8000-000000000000']));
$see('page of a game server', '200 {"role":"server"', $ask($admin, 'GET', '/', [], $game));
foreach (['/live', '/checks', '/servers'] as $path) { $see("game server is no proxy $path", '404 {"stop":"no_proxy"', $ask($admin, 'GET', $path, [], $game)); }
$see('plan on a game server', '404 {"stop":"no_proxy"', $ask($admin, 'POST', '/plan', ['steps' => [$add]], $game));
DB::rollBack();
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
