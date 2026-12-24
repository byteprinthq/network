<?php
// Everything here that reads, writes or calculates. Needs symfony/yaml of the panel: php units.php <folder of the extension>
use Network\{Behind, Difference, Draft, Ping, Reach, Refused, Roles};
use Network\Config\{Bungee, Properties, Toml, Velocity, Yaml};

require '/app/vendor/autoload.php';
$home = rtrim($argv[1] ?? dirname(__DIR__), '/');
spl_autoload_register(fn (string $class) => is_file($file = $home.'/php/'.str_replace('\\', '/', substr($class, 8)).'.php') && str_starts_with($class, 'Network\\') ? require $file : null);

$asked = $wrong = 0;
$same = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name\n  wanted ".json_encode($want)."\n  got    ".json_encode($got)."\n"; }
};
$stops = function (string $name, string $word, callable $do) use ($same): void {
    try { $do(); $same($name, $word, 'nothing'); } catch (Refused $no) { $same($name, $word, $no->getMessage()); }
};

$toml = <<<'T'
# Config version. Do not change this
config-version = "2.9"
motd = "<#09add3>A \"Velocity\" Server" # shown to people
show-max-players = 500
online-mode = true
player-info-forwarding-mode = "NONE"
forwarding-secret-file = "forwarding.secret"

[servers]
# Configure your servers here.
lobby = "127.0.0.1:30066"
"old name" = '10.0.0.1:1' # kept

# In what order
try = [
    "lobby", # first
    "old name"
]

[forced-hosts]
# Configure your forced hosts here.
"lobby.example.com" = [
    "lobby"
]

[advanced]
compression-threshold = 256
T;
$v = new Velocity($toml);
// The port it listens on: a server whose software became Velocity still has the one Velocity writes by itself.
$port = new Velocity("bind = \"0.0.0.0:25565\"\n");
$same('the port it listens on', 25565, $port->listens());
$same('none written', null, (new Velocity($toml))->listens());
$port->putSettings(['bind' => 59329]);
$same('the port of the server is written', 59329, (new Velocity($port->text()))->listens());
$same('servers', ['lobby' => '127.0.0.1:30066', 'old name' => '10.0.0.1:1'], $v->servers());
$same('order', ['lobby', 'old name'], $v->order());
$same('hosts', ['lobby.example.com' => ['lobby']], $v->hosts());
$same('mode', 'none', $v->forwarding());
$same('settings', ['motd' => '<#09add3>A "Velocity" Server', 'max' => 500, 'announce' => true, 'log' => false], $v->settings());
$same('untouched', $toml, $v->text());
$v->putForwarding('modern'); $v->putServer('lobby', 'a:2'); $v->putServer('creative', 'b:3');
$v->putSettings(['motd' => "Two\nlines \\ \"x\"", 'max' => 0, 'log' => true]);
$v->renameServer('old name', 'old'); $v->putOrder(['creative']); $v->putHosts(['play.example.com' => ['creative', 'lobby']]);
$text = $v->text();
$same('all changes', <<<'T'
# Config version. Do not change this
config-version = "2.9"
motd = "Two\nlines \\ \"x\"" # shown to people
show-max-players = 0
online-mode = true
player-info-forwarding-mode = "modern"
forwarding-secret-file = "forwarding.secret"

[servers]
# Configure your servers here.
lobby = "a:2"
old = '10.0.0.1:1' # kept
creative = "b:3"

# In what order
try = ["creative"]

[forced-hosts]
# Configure your forced hosts here.
"play.example.com" = [
    "creative",
    "lobby"
]

[advanced]
compression-threshold = 256
log-command-executions = true

T, $text);
$same('read again', "Two\nlines \\ \"x\"", (new Velocity($text))->settings()['motd']);
$v->dropServer('creative'); $same('dropped', false, str_contains($v->text(), 'b:3'));
$t = new Toml("a = 1\r\n[x]\r\nb = [1, [\"c#\", '''d''']] # e\r\nc.d = { e = \"f\", g = 1.5 }\r\n");
$same('nested', [1, ['c#', 'd']], $t->get('x', 'b')); $same('dotted', ['e' => 'f', 'g' => '1.5'], $t->get('x.c', 'd'));
$t->set('', 'z', true); $t->set('new', 'k', 'v'); $same('windows lines', "a = 1\r\nz = true\r\n[x]\r\nb = [1, [\"c#\", '''d''']] # e\r\nc.d = { e = \"f\", g = 1.5 }\r\n\r\n[new]\r\nk = \"v\"\r\n", $t->text());
$t = new Toml("a = \"\"\"\nx \"y\" \\\n   z\"\"\"\nb = \"\\u00e9\"\nc = ''"); $same('long text', 'x "y" z', $t->get('', 'a')); $same('escaped sign', 'é', $t->get('', 'b')); $same('empty text', '', $t->get('', 'c'));
$t = new Toml(''); $t->set('servers', 'try', []); $same('from nothing', "[servers]\ntry = []\n", $t->text());
foreach (['no value' => "a =\n", 'open text' => "a = \"b\n", 'open list' => "a = [1, 2\n", 'two on a line' => "a = 1 b = 2\n", 'word' => "hello\n", 'open head' => "[a\n"] as $name => $x) $stops("toml, $name", 'unreadable', fn () => new Toml($x));

$paper = <<<'Y'
# This is the global configuration file for Paper.
_version: 31
messages:
  kick:
    connection-throttle: Connection throttled! Please wait before reconnecting.
proxies:
  bungee-cord:
    online-mode: true
  proxy-protocol: false
  velocity:
    enabled: false # not yet
    online-mode: true
    secret: ''
scoreboards:
  save-empty-scoreboard-teams: true
Y;
$y = new Yaml($paper);
$y->set(['proxies', 'velocity', 'enabled'], true); $y->set(['proxies', 'velocity', 'secret'], "12: 3#'4");
$same('paper', strtr($paper, ["enabled: false" => 'enabled: true', "secret: ''" => "secret: \"12: 3#'4\""]), $y->text());
$y = new Yaml("a:\n  b: 1\n\nc: 2\n"); $y->set(['a', 'x', 'y'], true); $same('new branch', ['a' => ['b' => 1, 'x' => ['y' => true]], 'c' => 2], Symfony\Component\Yaml\Yaml::parse($y->text()));
$stops('broken yaml', 'unreadable', fn () => new Yaml("a: b: c\n  - d"));
$bungee = <<<'Y'
server_connect_timeout: 5000
listeners:
- query_port: 25577
  motd: '&1Another Bungee server'
  priorities:
  - lobby
  bind_local_address: true
  host: 0.0.0.0:25577
  forced_hosts:
    pvp.md-5.net: pvp
  max_players: 1
ip_forward: false
online_mode: true
servers:
  lobby:
    motd: '&1Just another BungeeCord - Forced Host'
    address: localhost:25565
    restricted: false
Y;
$b = new Bungee($bungee);
$same('bungee servers', ['lobby' => 'localhost:25565'], $b->servers()); $same('bungee order', ['lobby'], $b->order()); $same('bungee examples', [[], true, false], [$b->hosts(), $b->isExample('lobby'), $b->isExample('pvp')]);
$b->putServer('lobby', 'x:1'); $b->putServer('survival', 'y:2'); $b->putOrder(['survival', 'lobby']); $b->putForwarding('legacy'); $b->putHosts([]); $b->putSettings(['motd' => "&aHi: #1\n&bthere", 'max' => 50, 'log' => true]); $b->renameServer('lobby', 'hub');
$b = new Bungee($b->text());
$b->putServer('lobby', 'real:25566'); $same('no example any more', false, $b->isExample('lobby')); $b->dropServer('lobby');
$same('bungee changed', [['hub' => 'x:1', 'survival' => 'y:2'], ['survival', 'lobby'], [], 'legacy', ['motd' => "&aHi: #1\n&bthere", 'max' => 50, 'announce' => null, 'log' => true]], [$b->servers(), $b->order(), $b->hosts(), $b->forwarding(), $b->settings()]);
$same('bungee rest', true, str_contains($b->text(), "  bind_local_address: true\n  host: 0.0.0.0:25577"));
$b->putHosts(['a.example.com' => ['hub']]); $b->dropServer('survival'); $b->dropServer('hub'); $b->putServer('new', 'z:1'); $same('bungee emptied and filled', [['new' => 'z:1'], ['a.example.com' => ['hub']]], [$b->servers(), $b->hosts()]);

$p = "#Minecraft\r\nonline-mode=true\r\nmotd=a=b\r\n";
$same('property', 'a=b', Properties::get($p, 'motd')); $same('set property', "#Minecraft\r\nonline-mode=false\r\nmotd=a=b\r\n", Properties::set($p, 'online-mode', 'false')); $same('dollar', "a=\$1\\0\n", Properties::set("a=b\n", 'a', '$1\\0')); $same('add property', "a=b\nc=d\n", Properties::set('a=b', 'c', 'd'));

$same('difference', [['same', 1, 'a'], ['same', 2, 'b'], ['out', 3, 'c'], ['in', 3, 'x'], ['same', 4, 'd'], ['same', 5, 'e'], ['gap', 0, ''], ['same', 8, 'h'], ['same', 9, 'i'], ['in', 10, 'j']], Difference::between("a\nb\nc\nd\ne\nf\ng\nh\ni\n", "a\nb\nx\nd\ne\nf\ng\nh\ni\nj\n"));
$same('no difference', [], Difference::between("a\n", "a\n")); $same('from nothing', [['in', 1, 'a']], Difference::between('', 'a'));

$body = json_encode(['version' => ['name' => '§aPaper 26.4.1', 'protocol' => 800], 'players' => ['online' => 3, 'max' => 20]]);
$num = function (int $n): string { $o = ''; do { $l = $n & 127; $n >>= 7; $o .= chr($l | ($n ? 128 : 0)); } while ($n); return $o; };
$packet = "\0".$num(strlen($body)).$body; $packet = $num(strlen($packet)).$packet;
$same('answer', ['online' => 3, 'max' => 20, 'version' => 'Paper 26.4.1', 'protocol' => 800], Ping::answer($packet));
foreach (['half' => substr($packet, 0, 20), 'nothing' => '', 'web page' => "HTTP/1.1 400 Bad Request\r\n\r\n", 'huge' => "\xff\xff\xff\xff\x07x", 'other packet' => "\x02\x05\x00"] as $name => $x) $same("answer, $name", null, Ping::answer($x));
$same('strange numbers', ['online' => 0, 'max' => 0, 'version' => '', 'protocol' => 0], Ping::answer(($x = "\0".$num(48).'{"players":{"online":-5,"max":"x"},"version":[]}') ? $num(strlen($x)).$x : ''));

// Paper 26 keeps the switch for the BungeeCord way in config/paper-global.yml and writes no spigot.yml. Older ones have it in spigot.yml.
$behind = function (array $files) {
    $server = new Pterodactyl\Models\Server;
    $server->uuid = 'x';
    $draft = new Draft;
    $disk = (new ReflectionClass(Network\ServerFiles::class))->newInstanceWithoutConstructor();
    $root = array_values(array_unique(array_map(fn (string $path): string => explode('/', $path)[0], array_keys($files))));
    (new ReflectionProperty($disk, 'seen'))->setValue($disk, ['/' => $root, '/config' => isset($files['config/paper-global.yml']) ? ['paper-global.yml'] : []]);
    (new ReflectionProperty($draft, 'disks'))->setValue($draft, ['x' => $disk]);
    (new ReflectionProperty($draft, 'files'))->setValue($draft, array_combine(array_map(fn (string $path): string => "x/$path", array_keys($files)),
        array_map(fn (string $path, string $text): array => ['server' => $server, 'path' => $path, 'was' => $text, 'now' => $text], array_keys($files), $files)));

    return [Behind::of($draft, $server), fn (string $path): string => (string) $draft->read($server, $path)];
};
$global = "proxies:\n  bungee-cord:\n    enabled: false\n    online-mode: true\n  velocity:\n    enabled: false\n    online-mode: true\n    secret: ''\n";
[$paper, $now] = $behind(['server.properties' => "online-mode=true\n", 'config/paper-global.yml' => $global]);
$same('Paper 26: not yet', 'none', $paper->forwarding());
$paper->link('legacy', '', false);
$same('Paper 26: the BungeeCord way is on', 'legacy', $paper->forwarding());
$same('Paper 26: written into paper-global.yml', ['bungee-cord' => ['enabled' => true, 'online-mode' => false]], ['bungee-cord' => Symfony\Component\Yaml\Yaml::parse($now('config/paper-global.yml'))['proxies']['bungee-cord']]);
$paper->free();
$same('Paper 26: and off again', [false, 'none'], [Symfony\Component\Yaml\Yaml::parse($now('config/paper-global.yml'))['proxies']['bungee-cord']['enabled'], $paper->forwarding()]);
[$older, $now] = $behind(['server.properties' => "online-mode=true\n", 'config/paper-global.yml' => "proxies:\n  bungee-cord:\n    online-mode: true\n  velocity:\n    enabled: false\n", 'spigot.yml' => "settings:\n  bungeecord: false\n"]);
$older->link('legacy', '', true);
$same('Paper before 26: spigot.yml', ['legacy', true], [$older->forwarding(), Symfony\Component\Yaml\Yaml::parse($now('spigot.yml'))['settings']['bungeecord']]);
$same('Paper before 26: no new key written', false, str_contains($now('config/paper-global.yml'), 'enabled: true'));

foreach (['git-Paper-794 (MC: 1.20.1)' => '1.20.1', '26.4.1-12-abc (MC: 26.4.1)' => '26.4.1', 'Paper 1.21.4' => '1.21.4', '26.4.1' => '26.4.1', 'Velocity' => null] as $x => $want) $same("version $x", $want, Behind::versionIn($x));
foreach (['a:1' => ['a', 1], 'a' => ['a', 25565], '[::1]:5' => ['::1', 5], '10.0.0.1:70' => ['10.0.0.1', 70]] as $x => $want) $same("address $x", $want, Reach::parts((string) $x));
$same('roles', ['proxy', 'proxy', 'server', 'server', 'none'], [Roles::guess('My proxy', '{"velocity.toml":{}}', 'java', []), Roles::guess('Bungeecord', '{}', 'java', ['eula']), Roles::guess('Paper', '{"server.properties":{}}', 'java', []), Roles::guess('Forge', '{}', 'java @args', ['eula']), Roles::guess('Rust', '{}', './Rust', [])]);
// Addresses between two servers. Nothing is saved: the servers exist only here.
$server = function (string $uuid, int $node, string $ip, ?string $alias = null, bool $own = false): Pterodactyl\Models\Server {
    $one = new Pterodactyl\Models\Server; $one->forceFill(['uuid' => $uuid, 'name' => $uuid, 'node_id' => $node]);
    $one->setRelation('allocation', (new Pterodactyl\Models\Allocation)->forceFill(['ip' => $ip, 'ip_alias' => $alias, 'port' => 25570]));
    $one->setRelation('node', (new Pterodactyl\Models\Node)->forceFill(['fqdn' => "node$node.example.com"]));

    return $one->setRelation('egg', (new Pterodactyl\Models\Egg)->forceFill(['force_outgoing_ip' => $own]));
};
$proxy = $server('p', 1, '0.0.0.0'); $by = new Reach; $port = new Reach('port', '172.18.0.1');
$same('same node, by name', 's:25570', $by->address($proxy, $server('s', 1, '203.0.113.5')));
$same('same node, by port', '203.0.113.5:25570', $port->address($proxy, $server('s', 1, '203.0.113.5')));
$same('same node, private port, by name', 's:25570', $by->address($proxy, $server('s', 1, '127.0.0.1')));
$same('same node, private port, by port', '172.18.0.1:25570', $port->address($proxy, $server('s', 1, '127.0.0.1')));
$same('own network of an egg', '172.18.0.1:25570', $by->address($proxy, $server('s', 1, '0.0.0.0', null, true)));
$same('other node, public address', '203.0.113.5:25570', $by->address($proxy, $server('s', 2, '203.0.113.5', 'play.example.com')));
$same('other node, every address', 'node2.example.com:25570', $by->address($proxy, $server('s', 2, '0.0.0.0')));
$same('other node, behind a router', 'play.example.com:25570', $by->address($proxy, $server('s', 2, '10.0.0.5', 'play.example.com')));
$stops('other node, private port', 'closed_elsewhere', fn () => $by->address($proxy, $server('s', 2, '127.0.0.1')));
$same('leads there, and not to another port', [true, true, false], [$by->leads('S:25570', $proxy, $server('s', 1, '203.0.113.5')), $by->leads('203.0.113.5:25570', $proxy, $server('s', 1, '203.0.113.5')), $by->leads('s:25571', $proxy, $server('s', 1, '203.0.113.5'))]);
foreach (['    secret: abc' => '    secret: ••••••••', "    secret: ''" => "    secret: ''", 'secret = "a b"' => 'secret = ••••••••', 'rcon.password=x' => 'rcon.password=••••••••', 'rcon.password=' => 'rcon.password=', 'forwarding-secret-file = "f"' => 'forwarding-secret-file = "f"', 'motd=secret' => 'motd=secret'] as $x => $want) $same("covered $x", $want, Draft::cover($x));
// The way back: only what was taken out, unreadable, and byte by byte the same again.
$app = new Illuminate\Container\Container; Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$app->instance('encrypter', new Illuminate\Encryption\Encrypter(str_repeat('k', 32), 'aes-256-cbc'));
$many = implode("\n", range(1, 900));
foreach ([["a\nb\nc\n", "a\nX\nc\n"], ['', "new\n"], ["a\r\nb\r\n", "a\r\nc\r\n"], ["a\n", ''], ["a\nb", "a\nb\n"], ["\xff\xfe\nb\n", "\xff\xfe\nc\n"], ["1\n2\n3\n4\n5", "0\n1\n3\nx\n5\n6"], [$many, strrev($many)], ["same", "same"]] as $n => [$was, $now]) $same("way back $n", $was, Network\Back::take(Network\Back::keep($was, $now), $now));
$kept = Network\Back::keep("rcon.password=hush\nonline-mode=true\nsecret=stays\n", "rcon.password=hush\nonline-mode=false\nsecret=stays\n");
$plain = Illuminate\Support\Facades\Crypt::decryptString($kept);
$same('way back, unreadable', false, str_contains(base64_decode($kept), 'online-mode'));
$same('way back, no secret nobody changed', [true, false, false], [str_contains($plain, 'online-mode=true'), str_contains($plain, 'hush'), str_contains($plain, 'stays')]);
$app->instance('encrypter', new Illuminate\Encryption\Encrypter(str_repeat('x', 32), 'aes-256-cbc')); Illuminate\Support\Facades\Facade::clearResolvedInstances();
$same('way back, another key', null, Network\Back::take($kept, 'x'));
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
