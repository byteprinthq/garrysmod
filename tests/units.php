<?php

// What needs no server: accounts, the answers of the game, ULib's files, Lua errors, archives, the Workshop, times of restarts. php units.php inside the panel.
declare(strict_types=1);

use GarrysMod\Bans;
use GarrysMod\Cfg;
use GarrysMod\Db;
use GarrysMod\Errors;
use GarrysMod\Game;
use GarrysMod\Keep;
use GarrysMod\Natives;
use GarrysMod\Pack;
use GarrysMod\Refused;
use GarrysMod\Release;
use GarrysMod\Settings;
use GarrysMod\Start;
use GarrysMod\Status;
use GarrysMod\Steam;
use GarrysMod\SteamId;
use GarrysMod\Ulib;
use GarrysMod\Workshop;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'GarrysMod\\') && is_file($file = __DIR__.'/../php/'.substr($class, 10).'.php')) {
        require $file;
    }
}, true, true);

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".var_export($want, true).', got '.var_export($got, true)."\n";
    }
};
$stop = function (Closure $try): string {
    try {
        $try();
    } catch (Refused $problem) {
        return $problem->getMessage();
    }

    return 'nothing';
};
$one = '76561197960310133';

// Accounts
foreach (['STEAM_0:1:22202', 'steam_1:1:22202', '[U:1:44405]', $one, " $one "] as $way) {
    $is("account $way", $one, SteamId::long($way));
}
foreach (['', 'BOT', 'STEAM_0:1:22202; quit', "STEAM_0:1:22202\n", '7656119796031013', '[U:1:0]', '12345678901234567'] as $at => $bad) {
    $is("no account $at", $at === 3 ? $one : null, SteamId::long($bad));
}
$is('as the game writes it', 'STEAM_0:1:22202', SteamId::game($one));
$is('address of a profile', $one, SteamId::typed("https://steamcommunity.com/profiles/$one/"));
$is('another host', 'steam', $stop(fn () => SteamId::typed("https://steamcommunity.com.evil.example/profiles/$one")));

// The answer to "status"
$status = ['hostname: My "server"', 'version : 2026.10.01/24 9500 secure', 'udp/ip  : 0.0.0.0:27015  (public ip: 10.1.2.3)', 'map     : gm_construct at: 0 x, 0 y, 0 z', 'players : 2 humans, 1 bots (16 max)', '', '# userid name uniqueid connected ping loss state adr',
    '#      2 "A "quoted"; name" STEAM_0:1:22202 01:23 35 0 active 10.1.2.3:27005', '#      3 "'."\u{202e}".'لاعب" STEAM_0:0:5 1:02:03 40 2 spawning 10.1.2.4:27005', '#      4 "Bot01" BOT active'];
$read = Status::read($status);
$is('status', ['gm_construct', 'My "server"', '2026.10.01', 2, 1, 16, true], [$read['map'], $read['name'], $read['version'], $read['humans'], $read['bots'], $read['most'], $read['ended']]);
$is('people', [[2, 'A "quoted"; name', $one, false, '01:23', 35], [3, 'لاعب', '76561197960265738', false, '1:02:03', 40], [4, 'Bot01', null, true, null, null]], array_map(fn (array $p): array => [$p['id'], $p['name'], $p['steam'], $p['bot'], $p['time'], $p['ping']], $read['players']));
$is('not whole yet', false, Status::read(array_slice($status, 0, 8))['ended']);
$is('the last of two answers', 'gm_flatgrass', Status::read([...$status, ...str_replace('gm_construct', 'gm_flatgrass', $status)])['map']);
$is('the older words', [3, 32], (fn (array $r): array => [$r['humans'], $r['most']])(Status::read(['hostname: x', 'players : 3 (32 max)'])));
$is('no answer', null, Status::read(['Unknown command "status"', 'players are here']));
$is('no addresses of people', false, str_contains(Status::plain($status), '10.1.2'));

// Words for the console
$is('nothing gets out of the quotes', "a' , quit /", Game::clean('a" ; quit \\'));
$is('no second line', 'a quit', Game::clean("a\r\nquit"));
$is('no hidden line either', 'a quit', Game::clean("a\u{2028}quit"));
$is('not longer', 200, mb_strlen(Game::clean(str_repeat('ص', 900))));
$is('a name of a group', 'helper', Ulib::name(' helper ', 'group'));
foreach (['', 'a"b', 'a;b', "a\nb", 'a\\b', str_repeat('a', 61)] as $at => $bad) {
    $is("no name of a group $at", 'group', $stop(fn () => Ulib::name($bad, 'group')));
}

// Bans
$listed = Bans::listed(['x', 'ID filter list: 2 entries', '1 STEAM_0:1:22202 : permanent', '2 STEAM_0:0:5 : 30.000 min', 'other']);
$is('listid', [[$one, true], ['76561197960265738', false]], array_map(fn (array $b): array => [$b['steam'], $b['until'] === null], $listed));
$is('its end', true, abs($listed[1]['until'] - time() - 1800) < 5);
$is('nobody', [], Bans::listed(['ID filter list: empty']));
$is('no list', null, Bans::listed(['Unknown command']));
$file = "banid 0 STEAM_0:0:5\r\nbanid 30 STEAM_0:0:6\r\n";
$is('from the file, only for ever', ['76561197960265738'], array_column(Bans::written($file), 'steam'));
$with = Bans::write($file, $one, true);
$is('one more', "banid 0 STEAM_0:0:5\nbanid 30 STEAM_0:0:6\nbanid 0 STEAM_0:1:22202\n", $with);
$is('not twice', $with, Bans::write($with, $one, true));
$is('out again', "banid 0 STEAM_0:0:5\nbanid 30 STEAM_0:0:6\n", Bans::write($with, $one, false));
$is('a new file', "banid 0 STEAM_0:1:22202\n", Bans::write(null, $one, true));
$is('of ULib, without those that are over', [['x', 'Cheats', null], ['y', null, null]], array_map(fn (array $b): array => [$b['name'], $b['reason'], $b['until']], Bans::ulib([['steamid' => 'STEAM_0:1:22202', 'time' => '5', 'unban' => '0', 'reason' => 'Cheats', 'name' => 'x', 'admin' => 'NULL'],
    ['steamid' => 'STEAM_0:0:5', 'time' => 5, 'unban' => 10, 'reason' => 'old', 'name' => 'z', 'admin' => 'a'], ['steamid' => '76561197960265738', 'time' => 5, 'unban' => 0, 'reason' => '', 'name' => 'y', 'admin' => null]])));

// Files of ULib
$groups = "/* Groups */\n\"operator\"\n{\n\t\"allow\"\n\t{\n\t\t\"ulx kick\"\n\t\t\"ulx ban\"\t\"* 0:60\"\n\t}\n\t\"inherit_from\"\t\"user\"\n\t\"can_target\"\t\"!%admin\"\n}\n\"user\"\n{\n\t\"allow\"\n\t{\n\t}\n}\n";
$is('groups', [['name' => 'operator', 'inherit' => 'user', 'target' => '!%admin', 'allow' => ['ulx ban', 'ulx kick']], ['name' => 'user', 'inherit' => null, 'target' => null, 'allow' => []]], Ulib::groups($groups));
$is('a bracket is missing', null, Ulib::groups(substr($groups, 0, 60)));
$is('quotes inside', ['a "b"' => 'c'], Ulib::read('"a \\"b\\"" "c"'));
$is('no file yet', [], Ulib::groups(null));
$is('people from the table', [['admin', 'A', $one, ['ulx ban'], []]], array_map(fn (array $p): array => [$p['group'], $p['name'], $p['steam'], $p['allow'], $p['deny']], Ulib::people([['steamid' => 'STEAM_0:1:22202', 'name' => 'A', 'usergroup' => 'admin', 'allow' => '{"1":"ulx ban"}', 'deny' => '[]']], null)));
$is('people from the old file', [['superadmin', 'Boss', ['ulx rcon']]], array_map(fn (array $p): array => [$p['group'], $p['name'], $p['allow']], Ulib::people(null, "\"STEAM_0:1:22202\"\n{\n\t\"group\"\t\"superadmin\"\n\t\"name\"\t\"Boss\"\n\t\"allow\"\n\t{\n\t\t\"ulx rcon\"\n\t}\n}\n")));

// The database, whatever is in it
$path = sys_get_temp_dir().'/gmtest-units.db';
@unlink($path);
$db = new PDO("sqlite:$path");
$db->exec('CREATE TABLE ulib_users (steamid TEXT PRIMARY KEY, name TEXT, usergroup TEXT, allow TEXT, deny TEXT)');
$db->exec("INSERT INTO ulib_users VALUES ('STEAM_0:1:22202', 'A', 'admin', NULL, NULL)");
$is('a table', ['ulib_users' => [['steamid' => 'STEAM_0:1:22202', 'name' => 'A', 'usergroup' => 'admin', 'allow' => null, 'deny' => null]], 'ulib_bans' => null], Db::rows($path));
$db->exec('CREATE VIEW ulib_bans AS SELECT 1 AS steamid');
$is('a view is no table', null, Db::rows($path)['ulib_bans']);
$db = null;
file_put_contents($path, str_repeat('no database ', 100));
$is('no database', 'db', $stop(fn () => Db::rows($path)));
unlink($path);

// Lua errors
$found = Errors::read(["[ERROR] addons/broken/lua/autorun/x.lua:12: attempt to index global 'foo' (a nil value)\n  1. unknown - addons/broken/lua/autorun/x.lua:12\n[ERROR] addons/broken/lua/autorun/x.lua:12: attempt to index global 'foo' (a nil value)\n[Cool Addon] lua/autorun/cool.lua:3: unexpected symbol near '='\n"
    ."[DarkRP] gamemodes/darkrp/gamemode/init.lua:9: attempt to call field 'Bar' (a nil value) 10.1.2.3:27005\n[ERROR] lua/own/y.lua:1: bad argument #1 to 'pairs'\nplain words\n[Workshop] Downloading\n"]);
$is('errors by whose they are', [['addon', 'broken', 2], ['workshop', 'Cool Addon', 1], ['mode', 'darkrp', 1], ['unknown', 'lua/own', 1]], array_map(fn (array $g): array => [$g['kind'], $g['name'], $g['count']], $found));
$is('one line for the same', [1, 2, 12], [count($found[0]['errors']), $found[0]['errors'][0]['count'], $found[0]['errors'][0]['line']]);
$is('in plain words', ['nothing_there', 'typing', 'missing_part', 'wrong_kind'], array_map(fn (array $g): ?string => $g['errors'][0]['why'], $found));
$is('no address in it', false, str_contains((string) json_encode($found), '10.1.2.3'));
foreach (["Couldn't include file 'x.lua' (File not found)" => 'missing_file', 'not enough memory' => 'memory', 'sql.Query failed: no such table' => 'database', 'something else' => null] as $words => $why) {
    $is("why: $words", $why, Errors::why($words));
}

// settings/users.txt
$new = Natives::put(null, $one, 'Boss', 'superadmin');
$is('a new list', [['steam' => $one, 'id' => 'STEAM_0:1:22202', 'name' => 'Boss', 'group' => 'superadmin']], Natives::read($new));
$is('in another group', ['admin'], array_column(Natives::read(Natives::put($new, $one, 'Boss', 'admin')), 'group'));
$is('out', [], Natives::read(Natives::put($new, $one, '', null)));
$own = "// mine\r\n\"Users\"\r\n{\r\n\t\"superadmin\"\r\n\t{\r\n\t\t\"Garry\"\t\"STEAM_0:0:5\" // the first\r\n\t}\r\n\t\"vip\"\r\n\t{\r\n\t\t\"x\"\t\"STEAM_0:0:9\"\r\n\t}\r\n}\r\n";
$more = Natives::put($own, $one, 'Garry', 'superadmin');
$is('the same name twice becomes another', ['Garry', 'Garry 2'], array_values(array_column(array_filter(Natives::read($more), fn (array $p): bool => $p['group'] === 'superadmin'), 'name')));
$is('the rest stays', [true, true, true], [str_starts_with($more, "// mine\r\n"), str_contains($more, '// the first'), str_contains($more, '"vip"')]);
$is('and back', $own, Natives::put($more, $one, '', null));
$is('a group that is missing', 'admin', Natives::read(Natives::put($own, $one, 'B', 'admin'))[2]['group'] ?? null);
$is('a cut file', 'unreadable', $stop(fn () => Natives::put(substr($own, 0, 60), $one, 'B', 'admin')));

// Times of restarts
$utc = fn (string $time): int => (new DateTimeImmutable($time, new DateTimeZone('UTC')))->getTimestamp();
$every = [1, 2, 3, 4, 5, 6, 7];
$is('today', $utc('2026-12-28 20:00'), Keep::next(['05:00', '20:00'], $every, 'UTC', $utc('2026-12-28 12:00')));
$is('tomorrow', $utc('2026-12-29 05:00'), Keep::next(['20:00', '05:00'], $every, 'UTC', $utc('2026-12-28 20:00')));
$is('only on Fridays', $utc('2027-01-01 05:00'), Keep::next(['05:00'], [5], 'UTC', $utc('2026-12-28 12:00')));
$is('the warning is due before', $utc('2026-12-28 19:30'), Keep::due(['times' => ['20:00'], 'days' => $every, 'zone' => 'UTC', 'minutes' => 30], $utc('2026-12-28 12:00')));
$is('five in the morning stays five', [$utc('2026-03-28 04:00'), $utc('2026-03-29 03:00')], [Keep::next(['05:00'], $every, 'Europe/Berlin', $utc('2026-03-27 12:00')), Keep::next(['05:00'], $every, 'Europe/Berlin', $utc('2026-03-28 12:00'))]);

// The Workshop
foreach (['248302805', 'https://steamcommunity.com/sharedfiles/filedetails/?id=248302805', 'https://steamcommunity.com/workshop/filedetails/?searchtext=a&id=248302805#x'] as $typed) {
    $is("number of $typed", '248302805', Workshop::number($typed));
}
foreach (['12', 'http://steamcommunity.com/sharedfiles/filedetails/?id=248302805', 'https://evil.example/sharedfiles/filedetails/?id=248302805', '248302805; quit', "248302805\")os.exit(\""] as $typed) {
    $is("no number: $typed", null, Workshop::number($typed));
}
$is('single ones', ['248302805', '104603291'], Workshop::singles(Workshop::writeSingles(['248302805', '104603291'])));
$is('a list nobody understands', [null, null, []], [Workshop::singles('"a" { "1" { "other" "5" } }'), Workshop::singles('"a" {'), Workshop::singles(null)]);
$is('the list for players', ['248302805', '104603291'], Workshop::downloads(Workshop::writeDownloads(['248302805', '104603291'])));
$is('a file of somebody else', [null, []], [Workshop::downloads('resource.AddWorkshop("248302805")'), Workshop::downloads(null)]);
$is('what other files hand out', ['248302805', '104603291'], Workshop::named("resource.AddWorkshop('248302805')\n-- resource.AddWorkshop('111111111')\n--[[ resource.AddWorkshop('222222222') ]] resource.AddWorkshop( 104603291 )\n// resource.AddWorkshop('333333333')"));
$gma = fn (array $names, string $needs = ''): string => 'GMAD'.chr(3).str_repeat("\0", 16).$needs."\0"."Name\0Words\0Author\0".pack('V', 1).implode('', array_map(fn (int $at, string $name): string => pack('V', $at + 1).$name."\0".str_repeat("\1", 12), array_keys($names), $names)).pack('V', 0).'rest';
$is('a gma with content', ['whole' => true, 'content' => true, 'maps' => ['gm_big']], Workshop::gma($gma(['lua/autorun/x.lua', 'maps/gm_big.bsp', 'materials/a.vmt'])));
$is('only Lua', ['whole' => true, 'content' => false, 'maps' => []], Workshop::gma($gma(['lua/autorun/x.lua'])));
$is('content of a game mode', true, Workshop::gma($gma(['gamemodes/x/content/models/a.mdl']))['content']);
$is('cut in the middle', false, Workshop::gma(substr($gma(['lua/autorun/x.lua', 'lua/y.lua']), 0, 60))['whole']);
$is('no gma', null, Workshop::gma('PK'));
$is('words of a page', 'Hello world', Steam::plain("[h1]Hello[/h1] [img]https://x/y.png[/img]\n[b]world[/b] https://x.example"));

// Archives: how makers pack
$plan = fn (array $files, string $said = 'Project-master.zip', ?string $as = null): array => Pack::plan(array_fill_keys($files, 1), $said, $as);
$is('a folder around it', ['ulib-0123456789012345678901234567890123456789' => 'addons/ulib'], $plan(['ulib-0123456789012345678901234567890123456789/lua/a.lua', 'ulib-0123456789012345678901234567890123456789/addon.json'], 'ulib.zip')['put']);
$is('nothing around it', ['' => 'addons/project'], $plan(['lua/a.lua'])['put']);
$is('several', ['Pack/One' => 'addons/one', 'Pack/Two' => 'addons/two'], $plan(['Pack/One/lua/a.lua', 'Pack/Two/models/a.mdl', 'Pack/readme.txt'])['put']);
$is('what is left out is counted', 1, $plan(['Pack/One/lua/a.lua', 'Pack/Two/models/a.mdl', 'Pack/readme.txt'])['left']);
$is('a game mode', [['DarkRP-master' => 'gamemodes/darkrp'], ['darkrp']], (fn (array $p): array => [$p['put'], $p['modes']])($plan(['DarkRP-master/darkrp.txt', 'DarkRP-master/LICENSE.txt', 'DarkRP-master/gamemode/init.lua', 'DarkRP-master/entities/a/init.lua'])));
$is('its name from its file', 'gamemodes/murder', current($plan(['x/murder.txt', 'x/gamemode/init.lua'])['put']));
$is('from the game on', 'addons/thing', $plan(['garrysmod/addons/thing/lua/a.lua'])['put']['garrysmod/addons/thing'] ?? null);
$is('a map', ['gm_x/gm_x.bsp' => 'maps/gm_x.bsp', 'gm_x/gm_x.nav' => 'maps/gm_x.nav'], $plan(['gm_x/gm_x.bsp', 'gm_x/gm_x.nav', 'gm_x/readme.txt'])['put']);
$is('as it is wanted', 'addons/darkrpmodification', current($plan(['darkrpmodification-master/lua/x.lua'], 'x.zip', 'darkrpmodification')['put']));
$is('nothing for the game', 'layout', $stop(fn () => $plan(['a/b.txt'])));
$is('two of one name', 'layout', $stop(fn () => $plan(['a/One/lua/x.lua', 'b/one/lua/x.lua'])));
$is('names of folders', ['my_addon', 'tool'], [Pack::name('My Addon-v1.2.zip'), Pack::name('Tool-main')]);
$is('no name left', 'layout', $stop(fn () => Pack::name('ملف.zip')));
$zip = function (array $in, ?Closure $more = null): string {
    $path = sys_get_temp_dir().'/gmtest-units.zip';
    @unlink($path);
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    foreach ($in as $name => $body) {
        $zip->addFromString($name, $body);
    }
    $more && $more($zip);
    $zip->close();

    return $path;
};
$is('sizes', ['a/lua/x.lua' => 3], Pack::entries($zip(['a/lua/x.lua' => 'abc'])));
foreach (['../x.lua', 'a/../../x.lua', '/etc/x', 'a\\b.lua', 'C:/x.lua', "a\nb.lua"] as $bad) {
    $is('unsafe: '.json_encode($bad), 'unsafe', $stop(fn () => Pack::entries($zip([$bad => 'x']))));
}
$is('a link', 'unsafe', $stop(fn () => Pack::entries($zip(['a/l' => '/etc/passwd'], fn (ZipArchive $z) => $z->setExternalAttributesName('a/l', ZipArchive::OPSYS_UNIX, 0120777 << 16)))));
$is('a link from a Mac', 'unsafe', $stop(fn () => Pack::entries($zip(['a/l' => '/etc/passwd'], fn (ZipArchive $z) => $z->setExternalAttributesName('a/l', ZipArchive::OPSYS_OS_X, 0120777 << 16)))));
$same = array_merge(...array_fill(0, 25, ['a', 'b', 'c', 'd']));
$is('a console full of one answer', [['a', 'b', 'c', 'd'], [], []], [GarrysMod\Console::repeated($same), GarrysMod\Console::repeated(['x', ...array_slice($same, 1)]), GarrysMod\Console::repeated(array_slice($same, 0, 40))]);
ini_set('memory_limit', '1G');
$is('a bomb', 'bomb', $stop(fn () => Pack::entries($zip(['a.txt' => str_repeat('0', 400_000_000)]))));
$is('empty', 'archive', $stop(fn () => Pack::entries($zip(['a/' => '']))));
file_put_contents($zip(['a' => 'x']), 'no archive');
$is('none', 'archive', $stop(fn () => Pack::entries(sys_get_temp_dir().'/gmtest-units.zip')));
unlink(sys_get_temp_dir().'/gmtest-units.zip');

// Addresses on GitHub
$is('address', [['a/b.c', null], ['a/b', null], ['a/b', 'v1.0']], array_map(Release::address(...), ['https://github.com/a/b.c', 'https://github.com/a/b.git', 'https://github.com/a/b/releases/tag/v1.0']));
foreach (['http://github.com/a/b', 'https://github.com.evil.example/a/b', 'https://github.com/a', 'https://github.com/a/..', 'https://github.com/a/b?x=1', 'https://user@github.com/a/b'] as $bad) {
    $is("no address: $bad", null, Release::address($bad));
}

// server.cfg
$cfg = "// Mine\r\nhostname \"Old\" // the name\r\nsv_loadingurl \"https://x.example/a?b=1\"\r\nmy_own  \"x y\"\r\nsv_password \"hidden\"\r\n";
$is('read', ['hostname' => 'Old', 'sv_loadingurl' => 'https://x.example/a?b=1', 'my_own' => 'x y', 'sv_password' => 'hidden'], Cfg::read($cfg));
$is('one value, the rest stays', strtr($cfg, ['"Old"' => '"Costs $1 \'now\'"']), Cfg::set($cfg, 'hostname', "Costs \$1 'now'"));
$is('a new one at the end', $cfg."sbox_maxprops 50\r\n", Cfg::set($cfg, 'sbox_maxprops', '50'));
$is('out', "a 1\n", Cfg::set("a 1\nsv_cheats 1\n", 'sv_cheats', null));
$rows = array_column(Settings::rows($cfg), null, 'id');
$is('a password is only said to be there', [null, true, false], [$rows['sv_password']['value'], $rows['sv_password']['set'], str_contains((string) json_encode($rows), 'hidden')]);
$is('usual values', ['200', null], [$rows['sbox_maxprops']['usual'], $rows['sv_gravity']['usual']]);
foreach ([['hostname', 'a"; quit'], ['hostname', "a\nquit"], ['hostname', "a\u{2028}b"], ['sbox_maxprops', '-1'], ['sbox_maxprops', '1e3'], ['sbox_maxprops', '9999999'], ['sv_alltalk', 'yes'], ['sv_region', '9'], ['hostname', ['x']]] as [$key, $bad]) {
    $is('no value: '.json_encode($bad), 'value', $stop(fn () => Settings::value($key, $bad)));
}
$is('nobody knows it', 'unknown', $stop(fn () => Settings::value('quit', '1')));
$is('a password is emptied, another goes', ['', null], [Settings::value('sv_password', null), Settings::value('hostname', null)]);
foreach (['maxplayers' => ['128', '129'], 'map' => ['gm_a.b-c', 'gm;quit'], 'gamemode' => ['darkrp', 'a b'], 'tickrate' => ['66', '6']] as $name => [$good, $bad]) {
    $is("start: $name", [1, 0], [preg_match(Settings::START[$name], $good), preg_match(Settings::START[$name], $bad)]);
}

// The start command
$command = './srcds_run -game garrysmod -maxplayers {{MAX}} +host_workshop_collection "{{WS}}" +map {{MAP}} +gamemode sandbox';
$is('options', ['{{MAX}}', '{{WS}}', '{{MAP}}', 'sandbox', null], array_map(fn (string $name): ?string => Start::option($command, $name), ['maxplayers', 'host_workshop_collection', 'map', 'gamemode', 'tickrate']));

// Every word a refusal uses has a sentence
$words = (require __DIR__.'/../resources/lang/en/ui.php')['stops'];
$used = [];
foreach (glob(__DIR__.'/../php/*.php') as $source) {
    preg_match_all('/new Refused\(\'([a-z_]+)\'/', (string) file_get_contents($source), $part);
    $used = [...$used, ...$part[1]];
}
$is('sentences', [], array_values(array_diff(array_unique($used), array_keys($words))));
$log = require __DIR__.'/../resources/activity/en/activity.php';
$logged = [];
foreach (glob(__DIR__.'/../php/*Controller.php') as $source) {
    preg_match_all('/->log\(\$(?:server|place->server), \'([a-z_]+)\'/', (string) file_get_contents($source), $part);
    $logged = [...$logged, ...$part[1]];
}
$is('the log has them too', [], array_values(array_diff(array_unique($logged), array_keys($log['server']['garrysmod']))));

// Addresses that lead back inside, also those PHP itself counts as public
foreach (['127.0.0.1' => 0, '10.0.0.1' => 0, '169.254.169.254' => 0, '0.0.0.0' => 0, '100.64.0.1' => 0, '224.0.0.1' => 0, '::1' => 0, '::ffff:10.0.0.1' => 0, '64:ff9b::7f00:1' => 0, '64:ff9b:1::7f00:1' => 0, '2002:7f00:1::' => 0, 'fe80::1' => 0, 'fc00::1' => 0, 'ff02::1' => 0, '140.82.121.4' => 1, '2606:50c0:8000::153' => 1] as $address => $want) {
    $is("public $address", $want, (int) GarrysMod\Outside::isPublic($address));
}

echo "$asked asked, $wrong wrong\n";
exit($wrong === 0 ? 0 : 1);
