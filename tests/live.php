<?php
// Changes real files and ports, and puts everything back. Only for a test panel. The proxy has to run Velocity without a server behind it.
// php live.php <name of the proxy> <name of a Paper server on the same node, both of one owner> <user name of somebody who is neither owner nor administrator>
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Event};
use Network\{Change, Restarts, Work, Writer};
use Network\Config\Properties;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{Allocation, Server, Subuser, User};

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
config(['cache.limiter' => 'array']);
$proxy = Server::query()->where('name', $argv[1] ?? '')->firstOrFail();
$game = Server::query()->where('name', $argv[2] ?? '')->firstOrFail();
$other = User::query()->where('username', $argv[3] ?? '')->firstOrFail();
$admin = User::query()->where('root_admin', true)->firstOrFail();
$raw = function (User $user, string $how, string $url, array|string $body = []) use ($app, $kernel): array {
    $r = Request::create($url, $how, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => is_string($body) ? 'text/plain' : 'application/json'], content: $how === 'GET' ? null : (is_string($body) ? $body : json_encode((object) $body)));
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    foreach ($app['router']->getRoutes() as $route) { $route->flushController(); }
    $app['auth']->guard('web')->setUser($user->fresh());
    $a = $kernel->handle($r);

    return [$a->getStatusCode(), json_decode($a->getContent(), true) ?? $a->getContent()];
};
$ask = fn (string $how, string $path, array $body = [], ?User $user = null): array => $raw($user ?? $admin, $how, "/api/client/servers/$proxy->uuid/extensions/network$path", $body);
$apply = function (array $steps) use ($ask): array { [$code, $plan] = $ask('POST', '/plan', ['steps' => $steps]); return $code === 200 ? $ask('POST', '/apply', ['steps' => $steps, 'print' => $plan['print']]) : [$code, $plan]; };
$undo = fn (?User $user = null): array => $ask('POST', '/undo', ['id' => Change::query()->where('server_id', $proxy->id)->latest('id')->value('id')], $user);
$disk = fn (Server $server) => Daemon::server($server)->files();
$names = fn (Server $server, string $in = '/'): array => array_column($disk($server)->getDirectory($in), 'name');
$all = fn (): array => [$disk($proxy)->getContent('velocity.toml'), $disk($game)->getContent('server.properties'), $disk($game)->getContent('config/paper-global.yml'), $disk($game)->getContent('spigot.yml')];
$port = fn (): int => (int) $game->fresh()->allocation_id;
$asked = $wrong = 0;
$fact = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".substr(json_encode($want), 0, 300).', got '.substr(json_encode($got), 0, 300)."\n"; }
};

// The node answers a question about something that is not there with an error and logs it. None may be asked.
$errors = [];
Event::listen(Illuminate\Http\Client\Events\ResponseReceived::class, function ($event) use (&$errors): void { if ($event->response->status() >= 400) { $errors[] = $event->request->method().' '.$event->request->url(); } });

$before = $all();
$secret = in_array('forwarding.secret', $names($proxy), true) ? $disk($proxy)->getContent('forwarding.secret') : null;
$public = $port();
$add = ['do' => 'add', 'server' => $game->uuid, 'name' => 'tried', 'join' => true];

// A web page saved instead of the program, as an egg's download does that does not follow a redirect. Such a proxy never starts.
$startup = $proxy->startup;
$proxy->forceFill(['startup' => 'java -jar velocity.jar'])->save();
$config = $disk($proxy)->getContent('velocity.toml');
$disk($proxy)->putContent('velocity.jar', "<html>\r\n<head><title>301 Moved Permanently</title></head>\r\n</html>\r\n");
$words = function () use ($ask): array { [, $answer] = $ask('GET', '/checks'); return array_values(array_intersect(array_column($answer['checks'] ?? [], 'word'), ['web_page', 'web_page_alone'])); };
$fact('a web page instead of the program is a finding', 1, count($words()));
$disk($proxy)->deleteFiles('/', ['velocity.toml']);
[, $page] = $ask('GET', '');
$fact('and said where the proxy has no settings yet', [null, 'velocity.jar'], [$page['network'] ?? null, $page['web'] ?? null]);
$disk($proxy)->putContent('velocity.jar', "PK\x03\x04");
[, $page] = $ask('GET', '');
$fact('a program is not one', null, $page['web'] ?? null);
$disk($proxy)->putContent('velocity.toml', $config);
$fact('nor a finding', [], $words());
$disk($proxy)->deleteFiles('/', ['velocity.jar']);
$proxy->forceFill(['startup' => $startup])->save();

// The head of the page follows the server live. The drawing must not say something else: the panel's memory of a state is up to 20 seconds old.
$node = json_decode((string) json_encode(Daemon::server($proxy)->details()), true)['state'];
Illuminate\Support\Facades\Cache::put("resources:$proxy->uuid", ['state' => $node === 'starting' ? 'stopping' : 'starting', 'utilization' => []], 20);
[, $now] = $ask('GET', '/live');
$fact('the state in the drawing is what the node says now', $node, $now['servers'][$proxy->uuid]['state'] ?? null);


if ($secret !== null) { $disk($proxy)->deleteFiles('/', ['forwarding.secret']); }
$fact('first use: no secret file', false, in_array('forwarding.secret', $names($proxy), true));
[$code, $plan] = $ask('POST', '/plan', ['steps' => [$add]]);
$fact('first use: plan', 200, $code);
$fact('first use: a new file is announced', ['forwarding.secret'], array_values(array_column(array_filter($plan['files'] ?? [], fn (array $file): bool => $file['new']), 'path')));
$fact('first use: told where the secret goes', [['word' => 'secret', 'name' => $game->name, 'count' => $game->owner_id === $admin->id ? 0 : 1]], $plan['notes'] ?? null);
$fact('first use: written', [200, ['done' => true]], $apply([$add]));
$fresh = $disk($proxy)->getContent('forwarding.secret');
$fact('first use: a long secret', 32, strlen($fresh));
$fact('first use: the same on the other side', true, str_contains($disk($game)->getContent('config/paper-global.yml'), $fresh));
$fact('first use: undone', [200, ['done' => true]], $undo());
$fact('first use: every file as before', $before, $all());
$fact('first use: the new file is gone again', false, in_array('forwarding.secret', $names($proxy), true));
if ($secret !== null) { $disk($proxy)->putContent('forwarding.secret', $secret); }

// Paper writes server.properties anew at every start, with another date in its head, and in an order of its own. The restart this page
// asks for must not take the way back away.
$original = $disk($game)->getContent('server.properties');
$fact('before the restart: added', [200, ['done' => true]], $apply([$add]));
$lines = array_values(array_filter(explode("\n", rtrim($disk($game)->getContent('server.properties'))), fn (string $line): bool => ! str_starts_with($line, '#')));
sort($lines);
$disk($game)->putContent('server.properties', "#Minecraft server properties\n#Thu Dec 24 18:56:57 UTC 2026\n".implode("\n", $lines)."\nadded-by-the-server=true\n");
$fact('after the restart: undo still works', [200, ['done' => true]], $undo());
$now = $disk($game)->getContent('server.properties');
foreach (['online-mode', 'enforce-secure-profile', 'server-port'] as $key) {
    $fact("after the restart: $key is as before", Properties::get($original, $key), Properties::get($now, $key));
}
$fact('after the restart: what the server added stays', 'true', Properties::get($now, 'added-by-the-server'));
$disk($game)->putContent('server.properties', $original);

// Nothing is kept on the servers, and nothing readable in the database.
$fact('added', [200, ['done' => true]], $apply([$add]));
$fact('no folder on the servers', [false, false], [in_array('.network', $names($game), true), in_array('.network', $names($proxy), true)]);
$rows = json_encode(DB::table('network_changes')->where('server_id', $proxy->id)->get());
$fact('no secret and no setting readable in the database', [false, false], [str_contains($rows, trim($disk($proxy)->getContent('forwarding.secret'))), str_contains($rows, 'online-mode')]);
$ways = fn (): int => Change::query()->where('server_id', $proxy->id)->get()->filter(fn (Change $change): bool => $change->files !== [])->count();
$fact('only the last change keeps a way back', 1, $ways());

// A month later the daily job forgets it. Nothing older than the change of this test is touched, so other networks stay as they are.
$last = Change::query()->where('server_id', $proxy->id)->latest('id')->first();
$kept = $last->files;
$last->forceFill(['created_at' => now()->subDays(31)])->save();
Illuminate\Support\Facades\Artisan::call('network:tidy');
$fact('a month later: no way back', 0, $ways());
$fact('a month later: undo says no', true, $undo()[0] >= 400);
$fact('a file changed by hand: undo refuses', [409, 'changed_since'], (function () use ($last, $kept, $undo, $disk, $game): array {
    $last->fresh()->forceFill(['files' => $kept, 'created_at' => now()])->save();
    $text = $disk($game)->getContent('server.properties');
    // A line the change had set, not only a comment of the file.
    $disk($game)->putContent('server.properties', Properties::set($text, 'online-mode', 'true'));
    $answer = $undo();
    $disk($game)->putContent('server.properties', $text);

    return [$answer[0], $answer[1]['stop'] ?? null];
})());

// A private port and the way back.
$linked = $all();
$fact('private port', [200, ['done' => true]], $ask('POST', '/private', ['name' => 'tried']));
$private = $port();
$fact('private port: moved', [true, '127.0.0.1'], [$private !== $public, Allocation::query()->find($private)->ip]);
$page = $ask('GET', '/')[1];
$fact('private port: the page names the port that comes back', $game->name, $page['undo']['port']['server'] ?? null);
$fact('private port: the proxy reads again, the server restarts', ['reload', 'restart'], array_values(Change::query()->where('server_id', $proxy->id)->latest('id')->first()->needs));
Allocation::query()->whereKey($public)->update(['server_id' => $proxy->id]);
$fact('undo: the old port was given away', [409, 'port_gone'], [($a = $undo())[0], $a[1]['stop'] ?? null]);
$fact('undo: nothing was touched then', [$private, false], [$port(), $all() === $linked]);
Allocation::query()->whereKey($public)->update(['server_id' => null]);
$fact('undo: port and files', [200, ['done' => true]], $undo());
$fact('undo: the old port is back', $public, $port());
$fact('undo: the private one is free', null, Allocation::query()->find($private)->server_id);
$fact('undo: files as before', $linked, $all());

// Something fails after the port was taken.
$fail = true;
Change::creating(function () use (&$fail): void { if ($fail) { throw new RuntimeException('tried: the note cannot be kept'); } });
$fact('failure: told', 500, $ask('POST', '/private', ['name' => 'tried'])[0]);
$fact('failure: port and files as before', [$public, true], [$port(), $all() === $linked]);
$fail = false;
$ask('POST', '/private', ['name' => 'tried']); $moved = $all(); $private = $port(); $fail = true;
$fact('failed undo: told', 500, $undo()[0]);
$fact('failed undo: still moved, files too', [$private, true], [$port(), $all() === $moved]);
$fail = false;
$fact('undo after all', [200, $public, true], [$undo()[0], $port(), $all() === $linked]);

// Rights that go away, and what others may see.
$rights = ['websocket.connect', 'ext.network.view', 'ext.network.change', ...Network\Mine::FILES, 'file.delete', 'control.restart', 'control.start', 'control.console'];
$on = fn (Server $server, array $rights): Subuser => Subuser::query()->forceCreate(['user_id' => $other->id, 'server_id' => $server->id, 'permissions' => $rights]);
$a = $on($proxy, $rights); $b = $on($game, $rights);
try {
    $fact('subuser: may add, and is told of the others', [200, null], [($p = $ask('POST', '/plan', ['steps' => [['do' => 'remove', 'name' => 'tried', 'direct' => true], ['name' => 'again'] + $add]], $other))[0], $p[1]['notes'][0]['count'] ?? null]);
    $count = array_column($ask('GET', '/servers')[1]['servers'], 'readers', 'name');
    $fact('readers are counted for those who may know', false, in_array(null, $count, true) && $admin->root_admin);
    $ask('POST', '/private', ['name' => 'tried']);
    $fact('subuser: no undo of a port', [403, 'no_ports', $private], [($x = $undo($other))[0], $x[1]['stop'] ?? null, $port()]);
    $fact('subuser: undo is not offered', false, $ask('GET', '/', [], $other)[1]['undo']['may'] ?? null);
    $fact('administrator: undo is offered', true, $ask('GET', '/')[1]['undo']['may'] ?? null);
    $undo();
    // The job starts with the right and loses it before the next server.
    $queue = Illuminate\Support\Facades\Queue::getFacadeRoot();
    Illuminate\Support\Facades\Queue::fake();
    $job = app(Restarts::class)->start($proxy, $other, [['uuid' => $game->uuid, 'how' => 'restart']]);
    $b->forceFill(['permissions' => array_values(array_diff($rights, ['control.restart']))])->save();
    $power = new class implements Pterodactyl\Contracts\Servers\SendsServerPower { public int $sent = 0; public function send(Server $server, string $signal): void { $this->sent++; } };
    $app->instance(Pterodactyl\Contracts\Servers\SendsServerPower::class, $power);
    $run = fn (string $job) => $app->call([new Work($job, $proxy->id, $other->id, [['uuid' => $game->uuid, 'how' => 'restart']], 0, null), 'handle']);
    $run($job);
    $state = app(Pterodactyl\Services\Extensions\ExtensionJobProgress::class)->find('network', $job);
    $fact('restart: the right was taken away', ['failed', 'right', 0], [$state->status, json_decode($state->message, true)['why'] ?? null, $power->sent]);
    $b->forceFill(['permissions' => $rights])->save();
    $job = app(Restarts::class)->start($proxy, $other, [['uuid' => $game->uuid, 'how' => 'restart']]);
    $run($job);
    $fact('restart: with the right', ['running', 1], [app(Pterodactyl\Services\Extensions\ExtensionJobProgress::class)->find('network', $job)->status, $power->sent]);
    app(Pterodactyl\Services\Extensions\ExtensionJobProgress::class)->update('network', $job, 100, '{}', 'completed');
} finally {
    $a->delete(); $b->delete();
}

$fact('taken out again', [200, ['done' => true]], $apply([['do' => 'remove', 'name' => 'tried', 'direct' => true]]));
[$toml, $properties, $paper, $spigot] = $before;
foreach ([[$proxy, 'velocity.toml', $toml], [$game, 'server.properties', $properties], [$game, 'config/paper-global.yml', $paper], [$game, 'spigot.yml', $spigot]] as [$server, $path, $text]) { $disk($server)->putContent($path, $text); }
// A new secret: a random one for each renewal, the proxy and the server behind it get the same. What was previewed is what is written.
$fact('for the new secret: added', [200, ['done' => true]], $apply([$add]));
$keys = fn (): array => [trim($disk($proxy)->getContent('forwarding.secret')), Symfony\Component\Yaml\Yaml::parse($disk($game)->getContent('config/paper-global.yml'))['proxies']['velocity']['secret']];
$renew = [['do' => 'secret']];
$plan = fn (): array => $ask('POST', '/plan', ['steps' => $renew]);
$put = fn (array $p, ?User $user = null): array => $ask('POST', '/apply', ['steps' => $renew, 'print' => $p[1]['print'] ?? str_repeat('0', 64)], $user);
$old = $keys();
$seen = $plan();
$fact('a new secret: previewed', 200, $seen[0]);
$fact('a new secret: nothing written by the preview', $old, $keys());
$second = $plan();
$fact('two plans at once: not the same secret', false, ($seen[1]['print'] ?? '') === ($second[1]['print'] ?? ''));
$put_rights = fn (Server $server): Subuser => Subuser::query()->forceCreate(['user_id' => $other->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'ext.network.view', 'ext.network.change', ...Network\Mine::FILES]]);
$sa = $put_rights($proxy); $sb = $put_rights($game);
try {
    $no = $put($seen, $other);
    $fact('another person cannot apply my preview', [409, 'look_again'], [$no[0], $no[1]['stop'] ?? null]);
} finally {
    $sa->delete(); $sb->delete();
}
$done = $put($seen);
$fact('a new secret: applied as previewed', 200, $done[0]);
$first = $keys();
$fact('a new secret: proxy and server have the same one', $first[0], $first[1]);
$fact('a new secret: it is another one', true, $first[0] !== $old[0] && strlen($first[0]) === 32);
$fact('a new secret: never in an answer', false, str_contains(json_encode([$seen[1], $done[1], $ask('GET', '/')[1]]), $first[0]));
$fact('applying twice', [409, 'look_again'], [($no = $put($seen))[0], $no[1]['stop'] ?? null]);
$fact('the other preview is of the files before', 409, $put($second)[0]);
$fact('the page knows that undo brings the old secret back', true, $ask('GET', '/')[1]['undo']['renewed'] ?? null);
$undo();
$fact('undo: the old one is valid again', $old, $keys());
$apply($renew);
$again = $keys();
$fact('renew, undo, renew: not the same secret again', false, $again[0] === $first[0] || $again[0] === $old[0]);
$undo();
$seen = $plan();
Illuminate\Support\Facades\Cache::forget("network:renew:$admin->id:$proxy->id:".($seen[1]['print'] ?? ''));
$fact('expired: look again, nothing written', [409, 'look_again', $old], [($no = $put($seen))[0], $no[1]['stop'] ?? null, $keys()]);

// An earlier part played the queue. The jobs of this part have to reach the worker.
Illuminate\Support\Facades\Queue::swap($queue);
// The whole network with one press: the server behind it, then the proxy; to stop, the proxy first. Without the right to stop, nothing happens.
$until = function (string $want) use ($ask, $proxy, $game): array {
    for ($i = 0; $i < 90; $i++) {
        sleep(2);
        [, $now] = $ask('GET', '/live');
        $states = [$now['servers'][$game->uuid]['state'] ?? null, $now['servers'][$proxy->uuid]['state'] ?? null];
        if ($states === [$want, $want] && app(Network\Restarts::class)->running($proxy) === null) {
            return $states;
        }
    }

    return $states;
};
$fact('somebody without the right: no start of everything', 404, $ask('POST', '/restart', ['all' => 'start'], $other)[0]);
[$code, $body] = $ask('POST', '/restart', ['all' => 'start']);
$last_job = $body['job'] ?? '';
$fact('start all: taken', 200, $code);
$fact('start all: both run', ['running', 'running'], $got = $until('running'));
if ($got !== ['running', 'running']) { echo 'WRONG job: ', json_encode(app(Pterodactyl\Services\Extensions\ExtensionJobProgress::class)->find('network', (string) $last_job)), "\n"; }
$fact('start all again: nothing to do', 409, $ask('POST', '/restart', ['all' => 'start'])[0]);
[$code] = $ask('POST', '/restart', ['all' => 'stop']);
$fact('stop all: taken', 200, $code);
$fact('stop all: both off', ['offline', 'offline'], $until('offline'));

$fact('the node was asked for nothing that is not there', [], $errors);
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
