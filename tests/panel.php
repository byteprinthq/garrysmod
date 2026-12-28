<?php

// Every route, with and without its right, on a real server that only pretends to be the game. GitHub and Steam are pretended here too. php panel.php inside the panel.
declare(strict_types=1);

namespace {
    require __DIR__.'/setup.php';

    use GarrysMod\Change;
    use GarrysMod\Copies;
    use GarrysMod\Job;
    use GarrysMod\Keep;
    use GarrysMod\Round;
    use GarrysMod\Start;
    use GarrysMod\Steps;
    use GarrysMod\Watch;
    use GarrysMod\Work;
    use GarrysMod\Workshop;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\File;
    use Illuminate\Support\Facades\Http;
    use Pterodactyl\Facades\Daemon;
    use Pterodactyl\Models\Subuser;

    const CFG = '/garrysmod/cfg/server.cfg';
    const DOWNLOADS = 'garrysmod/lua/autorun/server/gmod_panel_downloads.lua';
    const PERSON = '76561197960310133';
    $text = fn (string $path): ?string => rescue(fn () => $files->getContent('/'.ltrim($path, '/')), null, false);
    $has = fn (string $path): bool => (new GarrysMod\ServerFiles($server))->has($path);
    $problems = fn (): array => array_column($json('problems') ?? [], 'word');
    $say = fn (string $line) => Daemon::server($server)->commands($line);
    $started = fn (): string => (string) array_find(array_reverse($told()), fn (string $one): bool => str_starts_with($one, 'START'));

    // The pretended GitHub and Steam
    $box = sys_get_temp_dir().'/gmtest-panel';
    File::deleteDirectory($box);
    mkdir($box);
    $zip = function (string $name, array $in, ?Closure $more = null) use ($box): string {
        $zip = new ZipArchive;
        $zip->open("$box/$name", ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($in as $path => $body) {
            $zip->addFromString($path, $body);
        }
        $more && $more($zip);
        $zip->close();

        return (string) file_get_contents("$box/$name");
    };
    $hub = $sources = [];
    $source = function (string $repo, string $mark, array $in) use (&$sources, $zip): void {
        $sha = sha1("$repo $mark");
        $top = strtolower(basename($repo))."-$sha";
        $all = [];
        foreach ($in as $path => $body) {
            $all["$top/$path"] = $body;
        }
        $sources[$repo] = ['sha' => $sha, 'body' => $zip('source.zip', $all, fn (ZipArchive $zip) => $zip->setArchiveComment($sha))];
    };
    $source('TeamUlysses/ulib', 'one', ['lua/ulib/init.lua' => 'one', 'addon.json' => '{}']);
    $source('TeamUlysses/ulx', 'one', ['lua/ulx/init.lua' => 'one']);
    $source('FPtje/DarkRP', 'one', ['darkrp.txt' => "\"darkrp\"\n{\n\t\"title\"\t\"DarkRP\"\n}\n", 'gamemode/init.lua' => 'one', 'LICENSE.txt' => 'x']);
    $source('FPtje/darkrpmodification', 'one', ['lua/darkrp_config/settings.lua' => 'mine to change']);
    $source('someone/Plain', 'one', ['lua/autorun/plain.lua' => 'one']);
    $hub['someone/Tool'] = ['tag' => 'v1', 'assets' => ['Tool.zip' => $zip('t1.zip', ['Tool/lua/tool.lua' => 'one', 'Tool/models/a.mdl' => 'x', 'README.md' => 'x'])]];
    $workshop = ['2000000001' => ['Big map', ['Map'], 'maps'], '2000000002' => ['Only Lua', ['ServerContent'], ''], '2000000003' => ['A single one', ['Weapon'], '']];
    $collections = ['1000000001' => [['2000000001', 0], ['1000000002', 2]], '1000000002' => [['2000000002', 0], ['1000000001', 2]]];
    // What a run before was told is no longer true. Only our own keys: the cache belongs to the whole panel.
    $hubKeys = [];
    $forget = function () use (&$hub, &$sources, $workshop, $collections): void {
        foreach (array_keys($hub + $sources) as $repo) {
            foreach (["$repo/releases?per_page=10", "$repo/commits/HEAD"] as $path) {
                Cache::forget('garrysmod:hub:'.hash('sha256', $path));
            }
        }
        array_map(fn (int|string $id) => Cache::forget("garrysmod:item:$id"), [...array_keys($workshop), '2000000099']);
        array_map(fn (int|string $id) => Cache::forget("garrysmod:collection:$id"), array_keys($collections));
    };
    $forget();
    $asked_out = [];
    $spoil = $steam_off = false;
    $node_says = null;
    $node = $server->node->getConnectionAddress();
    Http::fake(function ($request) use (&$hub, &$sources, &$asked_out, &$spoil, &$steam_off, &$node_says, $workshop, $collections, $node) {
        $url = $request->url();
        // The node is the real one, unless it is told to be ill.
        if (str_starts_with($url, $node)) {
            return $node_says === null ? null : Http::response(['error' => 'no'], $node_says);
        }
        $asked_out[] = $url;
        $send = function (string $body) use (&$spoil, $request) {
            $spoil && $body = strrev($body);
            $from = preg_match('/bytes=(\d+)-/', $request->header('Range')[0] ?? '', $at) === 1 ? (int) $at[1] : 0;

            return Http::response(substr($body, $from), $from > 0 ? 206 : 200, ['Content-Length' => strlen($body) - $from]);
        };
        if (preg_match('~^https://api\.github\.com/repos/([^/]+/[^/?]+)/(releases|commits)~', $url, $part) === 1) {
            if ($part[2] === 'commits') {
                return isset($sources[$part[1]]) ? Http::response(['sha' => $sources[$part[1]]['sha']]) : Http::response('', 404);
            }
            if (! isset($hub[$part[1]])) {
                return isset($sources[$part[1]]) ? Http::response([]) : Http::response('', 404);
            }
            $one = $hub[$part[1]];

            return Http::response([['tag_name' => $one['tag'], 'draft' => false, 'prerelease' => false, 'assets' => array_map(fn (string $name, string $body): array => ['name' => $name, 'size' => strlen($body), 'digest' => 'sha256:'.hash('sha256', $body), 'browser_download_url' => "https://github.com/$part[1]/releases/download/$one[tag]/$name"], array_keys($one['assets']), $one['assets'])]]);
        }
        if (preg_match('~^https://github\.com/([^/]+/[^/]+)/releases/download/[^/]+/(.+)$~', $url, $part) === 1 && isset($hub[$part[1]]['assets'][$part[2]])) {
            return $send($hub[$part[1]]['assets'][$part[2]]);
        }
        if (preg_match('~^https://codeload\.github\.com/([^/]+/[^/]+)/zip/([0-9a-f]{40})$~', $url, $part) === 1 && ($sources[$part[1]]['sha'] ?? '') === $part[2]) {
            return $send($sources[$part[1]]['body']);
        }
        if (str_starts_with($url, 'https://api.steampowered.com/ISteamRemoteStorage/')) {
            if ($steam_off) {
                return Http::response('', 503);
            }
            $form = $request->data();
            $ids = array_values(array_filter($form['publishedfileids'] ?? array_filter($form, fn (string $key): bool => str_starts_with($key, 'publishedfileids'), ARRAY_FILTER_USE_KEY)));
            if (str_contains($url, 'GetCollectionDetails')) {
                return Http::response(['response' => ['collectiondetails' => array_map(fn (string $id): array => isset($collections[$id]) ? ['publishedfileid' => $id, 'result' => 1, 'children' => array_map(fn (array $c): array => ['publishedfileid' => $c[0], 'filetype' => $c[1]], $collections[$id])] : ['publishedfileid' => $id, 'result' => 9], $ids)]]);
            }

            return Http::response(['response' => ['publishedfiledetails' => array_map(fn (string $id): array => isset($workshop[$id]) ? ['publishedfileid' => $id, 'result' => 1, 'consumer_app_id' => 4000, 'banned' => 0, 'title' => $workshop[$id][0], 'file_size' => 5_000_000, 'description' => '[b]Words[/b]', 'time_updated' => 1, 'tags' => [['tag' => 'Addon'], ['tag' => $workshop[$id][1][0]]]] : ['publishedfileid' => $id, 'result' => 9], $ids)]]);
        }
        if (str_starts_with($url, 'https://steamcommunity.com/id/boss')) {
            return Http::response('<profile><steamID64>'.PERSON.'</steamID64></profile>');
        }

        return Http::response('', 404);
    });

    // Who may what: each route needs its right, and nobody else gets in
    [$read, $write, $speak] = [['file.read', 'file.read-content'], ['file.read', 'file.read-content', 'file.create', 'file.update'], ['control.console']];
    $fetch = [...$write, 'file.delete', 'file.archive'];
    $routes = [
        ['view', [], 'GET', '/now', []], ['view', [], 'GET', '/overview', []], ['view', [], 'GET', '/data', []], ['view', [...$read, ...$speak], 'GET', '/errors', []],
        ['maps', $read, 'GET', '/maps', []], ['maps', $speak, 'POST', '/maps', ['map' => 'gm_construct']], ['maps', $write, 'POST', '/maps/take', ['file' => 'x.bsp']], ['maps', ['file.delete', ...$write], 'POST', '/maps/delete', ['map' => 'x']],
        ['players', $speak, 'GET', '/players', []], ['players', $speak, 'POST', '/players/say', ['text' => 'x']], ['players', $speak, 'POST', '/players/kick', ['id' => 1, 'name' => 'x']], ['players', $read, 'GET', '/bans', []],
        ['players', [...$speak, ...$read], 'POST', '/players/ban', ['who' => 'x', 'minutes' => 0]], ['players', [...$speak, ...$read], 'POST', '/players/unban', ['steam' => 'x']],
        ['settings', $read, 'GET', '/settings', []], ['settings', $write, 'PUT', '/settings', []], ['settings', ['startup.update'], 'PUT', '/start', []],
        ['addons', $read, 'GET', '/addons', []], ['addons', $read, 'GET', '/addons/workshop', []], ['addons', $read, 'GET', '/addons/news', []], ['addons', $read, 'POST', '/addons/look', []], ['addons', ['startup.update'], 'PUT', '/addons/collection', []],
        ['addons', $write, 'PUT', '/addons/singles', []], ['addons', $write, 'PUT', '/addons/downloads', []], ['addons', $fetch, 'POST', '/addons/program', []], ['addons', $fetch, 'POST', '/addons/find', []], ['addons', $fetch, 'POST', '/addons/install', []],
        ['addons', $write, 'PUT', '/addons/turn', []], ['addons', ['file.delete', ...$write], 'POST', '/addons/delete', []], ['addons', ['file.delete', ...$read], 'POST', '/addons/forget', ['file' => 'x.zip']],
        ['admins', $read, 'GET', '/admins', []], ['admins', [], 'POST', '/admins/account', []], ['admins', $write, 'PUT', '/admins/own', []], ['admins', [...$speak, ...$read], 'PUT', '/admins/user', ['steam' => PERSON]], ['admins', [...$speak, ...$read], 'POST', '/admins/group', ['name' => 'x']],
        ['admins', [...$speak, ...$read], 'POST', '/admins/group/delete', ['name' => 'x']], ['admins', [...$speak, ...$read], 'PUT', '/admins/allow', ['group' => 'x', 'what' => 'x', 'on' => true]],
        ['data', [...$write, 'file.archive'], 'POST', '/data/copy', []], ['data', [...$fetch], 'POST', '/data/back', []], ['data', ['file.delete', ...$read], 'POST', '/data/delete', []],
        ['restart', ['control.stop', 'control.start', 'control.restart'], 'POST', '/restart', []], ['restart', ['control.stop', 'control.start', 'control.restart'], 'PUT', '/plan', ['on' => false]],
    ];
    $helper = Subuser::query()->where('user_id', $some->id)->where('server_id', $server->id)->firstOrFail();
    foreach ($routes as [$ours, $panel, $method, $path, $body]) {
        $is("nobody: $method $path", 401, $ask(null, $method, $path, $body));
        $is("a stranger: $method $path", true, in_array($ask($stranger, $method, $path, $body), [403, 404], true));
        foreach (["ext.garrysmod.$ours", ...$panel] as $right) {
            $helper->update(['permissions' => ['websocket.connect', ...array_values(array_diff($all, [$right]))]]);
            $is("without $right: $method $path", 403, $ask($some, $method, $path, $body));
        }
    }
    // An upload is for whoever may do one of the two things it is used for.
    $helper->update(['permissions' => ['websocket.connect', ...array_values(array_diff($all, ['ext.garrysmod.addons', 'ext.garrysmod.maps']))]]);
    $is('without both: upload', 403, $ask($some, 'POST', '/addons/upload'));
    $helper->update(['permissions' => ['websocket.connect', ...array_values(array_diff($all, ['ext.garrysmod.addons']))]]);
    $is('for maps alone: upload', 200, $ask($some, 'POST', '/addons/upload'));
    $is('a map in the way, an archive not', [404, 403], [$ask($some, 'POST', '/addons/forget', ['file' => 'x.bsp']), $ask($some, 'POST', '/addons/forget', ['file' => 'x.zip'])]);
    $helper->update(['permissions' => ['websocket.connect', ...array_values(array_diff($all, ['startup.update']))]]);
    $is('here', [200, true], [$ask($viewer, 'GET', '/here'), $json('fits')]);
    // The panel has to count Plans among its extensions, or nobody asks it.
    $mark = function (Pterodactyl\Services\Extensions\ExtensionRepository $all): void {
        $enabled = $all->enabled();
        (new ReflectionProperty($all, 'enabled'))->setValue($all, $enabled->put('plans', $enabled->get('garrysmod')));
    };
    $mark($app->make(Pterodactyl\Services\Extensions\ExtensionRepository::class));
    Plans\Plans::$open = false;
    $is('closed by the seller', 403, $ask($full, 'GET', '/overview'));
    Plans\Plans::$open = true;

    // Before the first start there is no game
    $is('overview', 200, $ask($full, 'GET', '/overview'));
    $is('no game yet', ['offline', ['no_game', 'no_token'], 'sandbox', 16, 33], [$json('state'), $problems(), $json('mode'), $json('most'), $json('tickrate')]);
    $is('without the right to read nothing is said', [200, false, []], [$ask($viewer, 'GET', '/overview'), $json('reads'), $problems()]);
    $is('nothing to speak with', [409, 'offline'], [$ask($full, 'POST', '/players/say', ['text' => 'x']), $json('stop')]);
    $is('nothing to copy', 200, $ask($full, 'POST', '/data/copy'));
    $is('and it says so', ['failed', 'no_data'], [($done = $work())->status, $done->note]);

    $power('start');
    $is('running', 'running', $state());
    $is('overview', 200, $ask($full, 'GET', '/overview', ['new' => 1]));
    $is('what it says', ['gm_construct', 2, 1, 16, '2026.10.01', ['no_token']], [$json('look.map'), $json('look.humans'), $json('look.bots'), $json('look.most'), $json('version'), $problems()]);

    // A node that is ill
    foreach ([429, 500] as $node_says) {
        foreach ([['GET', '/overview', []], ['GET', '/maps', []], ['GET', '/addons', []], ['PUT', '/settings', ['sum' => 'x', 'values' => ['hostname' => 'x']]], ['POST', '/players/say', ['text' => 'x']], ['POST', '/restart', []]] as [$method, $path, $body]) {
            $code = $ask($full, $method, $path, $body);
            $is("the node says $node_says: $method $path", true, $code >= 400 && $code !== 401 && $code !== 403);
        }
    }
    $node_says = null;
    $is('nothing was begun then', [null, null], [Job::running($server), $text(CFG)]);
    $is('and it goes on', 200, $ask($full, 'GET', '/overview'));

    // Players and bans
    $is('players', 200, $ask($full, 'GET', '/players', ['new' => 1]));
    $is('names', ['A "quoted"; name', 'لاعب', 'Bot01'], array_column($json('status.players') ?? [], 'name'));
    $is('no address of anybody', false, str_contains((string) $last->getContent(), '10.1.2.3'));
    $is('say', 200, $ask($full, 'POST', '/players/say', ['text' => 'Hi "all"; quit']));
    $is('kick', [200, true], [$ask($full, 'POST', '/players/kick', ['id' => 2, 'name' => 'A "quoted"; name', 'reason' => 'x"; quit']), $json('gone')]);
    $is('another person has the number by now', [409, 'left'], [$ask($full, 'POST', '/players/kick', ['id' => 3, 'name' => 'Somebody']), $json('stop')]);
    $is('what the console got', [true, true, 'running'], [in_array("say \"Hi 'all', quit\"", $told(), true), in_array("kickid 2 \"x', quit\"", $told(), true), $state()]);
    $is('bad input', [422, 422, 422, 422], [$ask($full, 'POST', '/players/say', ['text' => '']), $ask($full, 'POST', '/players/kick', ['id' => -1, 'name' => 'x']), $ask($full, 'POST', '/players/ban', ['who' => 'STEAM_0:1:1; quit', 'minutes' => 5]), $ask($full, 'POST', '/players/ban', ['who' => PERSON, 'minutes' => -5])]);
    $say('pretend_shape odd');
    $is('an answer nobody knows is shown', [200, null, true, false], [$ask($full, 'GET', '/players', ['new' => 1]), $json('status'), str_contains((string) $json('raw'), 'nobody has seen'), str_contains((string) $json('raw'), '10.1.2.3')]);
    $say('pretend_shape usual');
    $is('ban for a while', [200, 'STEAM_0:1:22202'], [$ask($full, 'POST', '/players/ban', ['who' => 'https://steamcommunity.com/id/boss', 'minutes' => 30, 'reason' => 'x']), $json('id')]);
    $is('ban for ever, somebody who is there', 200, $ask($full, 'POST', '/players/ban', ['who' => 'STEAM_0:0:5', 'minutes' => 0, 'id' => 3, 'name' => 'لاعب']));
    $is('its commands', [true, true, true], [in_array('banid 30 STEAM_0:1:22202 kick', $told(), true), in_array('banid 0 STEAM_0:0:5 kick', $told(), true), in_array('writeid', $told(), true)]);
    $is('the list', [200, false, true, [PERSON => false, '76561197960265738' => true]], [$ask($full, 'GET', '/bans'), $json('ulx'), $json('whole'), array_map(fn (?int $until): bool => $until === null, array_column($json('bans'), 'until', 'steam'))]);
    $is('unban', 200, $ask($full, 'POST', '/players/unban', ['steam' => PERSON]));
    $is('out of the list', [200, ['76561197960265738']], [$ask($full, 'GET', '/bans'), array_column($json('bans'), 'steam')]);

    // Lua errors
    $say('pretend_errors');
    sleep(1);
    $is('errors', [200, false], [$ask($full, 'GET', '/errors'), $json('logged')]);
    $is('by whose they are', [['addon', 'broken', 3, 'nothing_there'], ['workshop', 'Cool Addon', 1, 'typing']], array_map(fn (array $g): array => [$g['kind'], $g['name'], $g['count'], $g['errors'][0]['why']], $json('groups')));
    $files->putContent('/garrysmod/lua_errors_server.txt', "[ERROR] gamemodes/sandbox/gamemode/init.lua:1: attempt to call global 'x' (a nil value)\n");
    $is('from the file of the game', [200, true, 'mode'], [$ask($full, 'GET', '/errors'), $json('logged'), $json('groups.0.kind')]);

    // Maps
    $is('maps', 200, $ask($full, 'GET', '/maps'));
    $is('the maps of the server', [['gm_construct', 'gm_flatgrass', 'gm_own', 'ttt_test'], 'stock', 'own', ['sandbox', 'terrortown'], true], [array_column($json('maps'), 'name'), $json('maps.0.kind'), $json('maps.2.kind'), array_column($json('modes'), 'name'), $json('start.open')]);
    $is('change', [200, 'ttt_test', true], [$ask($full, 'POST', '/maps', ['map' => 'ttt_test', 'mode' => 'terrortown', 'start' => true]), $json('now'), $json('kept')]);
    $is('mode first', ['gamemode terrortown', 'changelevel ttt_test'], array_slice(array_values(array_filter($told(), fn (string $one): bool => $one !== 'status')), -2));
    $is('at the start too', ['ttt_test', 'terrortown'], [Start::of($server->fresh())->value('map'), Start::of($server->fresh())->value('gamemode')]);
    $is('without the right for the start', [403, 200], [$ask($some, 'POST', '/maps', ['map' => 'gm_own', 'start' => true]), $ask($some, 'POST', '/maps', ['map' => 'gm_own'])]);
    foreach ([['map' => 'x; quit'], ['map' => '../x'], ['map' => "x\nquit"], ['map' => 'gm_own', 'mode' => 'a;b'], ['map' => ['x']]] as $bad) {
        $is('bad: '.json_encode($bad), 422, $ask($full, 'POST', '/maps', $bad));
    }
    $is('upload', [200, true], [$ask($full, 'POST', '/addons/upload'), str_contains((string) $json('url'), '/upload/file?token=')]);
    $folder = $json('folder');
    file_put_contents("$box/gm_new.bsp", 'VBSP and the rest');
    $curl = curl_init($json('url').'&directory='.rawurlencode($folder));
    curl_setopt_array($curl, [CURLOPT_POSTFIELDS => ['files' => new CURLFile("$box/gm_new.bsp", 'application/octet-stream', 'gm_new.bsp')], CURLOPT_RETURNTRANSFER => true]);
    curl_exec($curl);
    $is('taken by the node', 200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE));
    $files->putContent("/$folder/gm_bad.bsp", '#!/bin/sh');
    $files->putContent("/$folder/gm_construct.bsp", 'VBSP');
    $is('they wait', [200, 3], [$ask($full, 'GET', '/maps'), count($json('arrivals'))]);
    $is('no map, and one of the game', [[422, 'no_map'], [409, 'stock'], [404, 'arrival_gone']], array_map(fn (string $file): array => [$ask($full, 'POST', '/maps/take', ['file' => $file]), $json('stop')], ['gm_bad.bsp', 'gm_construct.bsp', '../../game.py']));
    $is('use it', [200, true, false], [$ask($full, 'POST', '/maps/take', ['file' => 'gm_new.bsp']), $has('garrysmod/maps/gm_new.bsp'), $has("$folder/gm_new.bsp")]);
    $is('thrown away', [200, 200], [$ask($full, 'POST', '/addons/forget', ['file' => 'gm_bad.bsp']), $ask($full, 'POST', '/addons/forget', ['file' => 'gm_construct.bsp'])]);
    $is('delete', [200, false], [$ask($full, 'POST', '/maps/delete', ['map' => 'gm_new']), $has('garrysmod/maps/gm_new.bsp')]);
    $is('not those of the game, not what is not there', [[409, 'stock'], [404, 'gone'], [422, null]], array_map(fn (string $map): array => [$ask($full, 'POST', '/maps/delete', ['map' => $map]), $json('stop')], ['gm_flatgrass', 'gm_none', '../cfg/server']));

    // The way back
    $changes = function () use ($ask, $full, $json): array {
        $ask($full, 'GET', '/overview');

        return $json('changes') ?? [];
    };
    $first = $changes()[0];
    $is('a change is named', ['map_out', 'maps', false], [$first['kind'], $first['area'], $first['undone']]);
    $is('back needs the right of its kind', 403, $ask($viewer, 'POST', "/undo/$first[id]"));
    $is('back', [200, true], [$ask($full, 'POST', "/undo/$first[id]"), $text('garrysmod/maps/gm_new.bsp') === 'VBSP and the rest']);
    $is('only once', 404, $ask($full, 'POST', "/undo/$first[id]"));
    $is('back from the way back', [200, false], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $has('garrysmod/maps/gm_new.bsp')]);
    $is('not of another server', 404, $ask($full, 'POST', '/undo/999999'));

    // Settings
    $mine = "// Mine\r\nhostname \"Old\" // name\r\nsv_password \"hidden-1\"\r\nmy_own \"x\"\r\nsv_allowcslua 1\r\n";
    $files->putContent(CFG, $mine);
    $is('settings', [200, true], [$ask($full, 'GET', '/settings'), $json('there')]);
    $rows = array_column($json('rows'), null, 'id');
    $is('rows', ['Old', null, true, false], [$rows['hostname']['value'], $rows['sv_password']['value'], $rows['sv_password']['set'], str_contains((string) $last->getContent(), 'hidden-1')]);
    $sum = $json('sum');
    $is('save', [200, true], [$ask($full, 'PUT', '/settings', ['sum' => $sum, 'values' => ['hostname' => 'It costs $1', 'sbox_maxprops' => '50'], 'now' => true]), $json('told')]);
    $is('the file', strtr($mine, ['"Old"' => '"It costs $1"'])."sbox_maxprops 50\r\n", $text(CFG));
    $is('read by the game, no value in the console', [true, false], [in_array('exec server.cfg', $told(), true), str_contains(implode("\n", $told()), 'It costs')]);
    $is('changed by somebody else', [409, 'changed'], [$ask($full, 'PUT', '/settings', ['sum' => $sum, 'values' => ['hostname' => 'x']]), $json('stop')]);
    $ask($full, 'GET', '/settings');
    $sum = $json('sum');
    foreach ([['hostname', 'a"b'], ['hostname', "a\nquit"], ['sbox_maxprops', -1], ['sv_alltalk', 'yes'], ['quit', '1'], ['hostname', ['x']]] as [$key, $value]) {
        $is("bad $key", 422, $ask($full, 'PUT', '/settings', ['sum' => $sum, 'values' => [$key => $value]]));
    }
    $is('it is said', [200, true], [$ask($full, 'GET', '/overview'), in_array('cslua', $problems(), true)]);
    $is('as before', [200, $mine], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $text(CFG)]);
    $files->putContent(CFG, $mine."sv_cheats 0\r\n");
    $back = $changes()[0];
    $is('not over what somebody wrote since', [409, 'changed'], [$ask($full, 'POST', "/undo/$back[id]"), $json('stop')]);
    $is('start', 200, $ask($full, 'PUT', '/start', ['maxplayers' => '32', 'tickrate' => '66', 'gamemode' => 'sandbox', 'map' => 'gm_construct']));
    $is('kept', ['32', '66'], [Start::of($server->fresh())->value('maxplayers'), Start::of($server->fresh())->value('tickrate')]);
    $is('the egg has the last word', [422, 'egg'], [$ask($full, 'PUT', '/start', ['maxplayers' => '100']), $json('stop')]);
    $is('bad', [422, 422, 422], [$ask($full, 'PUT', '/start', ['maxplayers' => '900']), $ask($full, 'PUT', '/start', ['map' => 'a b']), $ask($full, 'PUT', '/start', [])]);

    // The Workshop
    $is('addons', [200, null, [], [], true], [$ask($full, 'GET', '/addons'), $json('collection.id'), $json('singles.ids'), $json('downloads.ids'), $json('online')]);
    [$singles, $downloads] = [$json('singles.sum'), $json('downloads.sum')];
    $is('no number, no collection', [[422, 'workshop'], [422, 'no_collection'], [422, 'no_collection']], array_map(fn (string $typed): array => [$ask($full, 'PUT', '/addons/collection', ['typed' => $typed]), $json('stop')], ['https://evil.example/?id=1000000001', '1000000009', '2000000001']));
    $is('a collection', [200, '1000000001'], [$ask($full, 'PUT', '/addons/collection', ['typed' => 'https://steamcommunity.com/sharedfiles/filedetails/?id=1000000001']), $json('id')]);
    $server = $server->fresh();
    $is('single ones', [[422, 'no_item'], [422, 'workshop'], [200, null]], array_map(fn (string $id): array => [$ask($full, 'PUT', '/addons/singles', ['ids' => [$id], 'sum' => $singles]), $json('stop')], ['2000000099', '2000000003" } quit', '2000000003']));
    $is('the file', ['2000000003'], Workshop::singles($text('garrysmod/cfg/srcds_workshop_ids.txt')));
    $is('changed since', [409, 'changed'], [$ask($full, 'PUT', '/addons/singles', ['ids' => [], 'sum' => $singles]), $json('stop')]);
    $files->createDirectory('4000', '/steam_cache/content');
    $gma = fn (string $name): string => 'GMAD'.chr(3).str_repeat("\0", 17)."N\0W\0A\0".pack('V', 1).pack('V', 1).$name."\0".str_repeat("\1", 12).pack('V', 0).'rest';
    foreach (['2000000001' => 'maps/gm_big.bsp', '2000000002' => 'lua/x.lua'] as $id => $name) {
        $files->createDirectory((string) $id, '/steam_cache/content/4000');
        $files->putContent("/steam_cache/content/4000/$id/a.gma", $gma($name));
    }
    $is('looked into', [200, 0], [$ask($full, 'POST', '/addons/look'), $json('left')]);
    $is('what Steam says and what is in them', 200, $ask($full, 'GET', '/addons/workshop'));
    $items = array_column($json('items'), null, 'id');
    $is('also from the collection inside', ['Big map', true, 'Only Lua', false, 'A single one', null, 'Words'], [$items['2000000001']['item']['title'], $items['2000000001']['content'], $items['2000000002']['item']['title'], $items['2000000002']['content'], $items['2000000003']['item']['title'], $items['2000000003']['content'], $items['2000000003']['item']['text']]);
    $is('its map can be chosen', [200, true], [$ask($full, 'GET', '/maps'), in_array(['name' => 'gm_big', 'from' => '2000000001', 'kind' => 'workshop', 'size' => null], $json('maps'), true)]);
    $is('for the players', 200, $ask($full, 'PUT', '/addons/downloads', ['ids' => ['2000000001'], 'sum' => $downloads]));
    $is('one line of Lua', true, str_ends_with((string) $text(DOWNLOADS), "\n\nresource.AddWorkshop(\"2000000001\")\n"));
    $is('changed since', [409, 'changed'], [$ask($full, 'PUT', '/addons/downloads', ['ids' => [], 'sum' => $downloads]), $json('stop')]);
    $is('nothing else gets in', [422, 'workshop'], [$ask($full, 'PUT', '/addons/downloads', ['ids' => ['1") os.exit("'], 'sum' => $downloads]), $json('stop')]);
    $files->putContent('/'.DOWNLOADS, 'print("of somebody else")');
    $is('not over a file of somebody else', [200, null, 409, 'not_ours'], [$ask($full, 'GET', '/addons'), $json('downloads.ids'), $ask($full, 'PUT', '/addons/downloads', ['ids' => ['2000000001'], 'sum' => $json('downloads.sum')]), $json('stop')]);
    $files->putContent('/garrysmod/lua/autorun/server/workshop.lua', 'resource.AddWorkshop("2000000002")');
    $is('what others hand out', [200, ['2000000002']], [$ask($full, 'GET', '/addons'), $json('downloads.others')]);
    $steam_off = true;
    $forget();
    $is('without Steam the numbers stay', [200, 'steam_silent', true], [$ask($full, 'GET', '/addons/workshop'), $json('stop'), count($json('items')) >= 1]);
    $steam_off = false;

    // Addons from GitHub
    $is('no address, nothing there', [[422, 'address'], [404, 'no_release']], array_map(fn (string $typed): array => [$ask($full, 'POST', '/addons/find', ['address' => $typed]), $json('stop')], ['https://evil.example/a/b', 'https://github.com/no/body']));
    $is('found', [200, 'Tool.zip', true], [$ask($full, 'POST', '/addons/find', ['address' => 'https://github.com/someone/Tool']), $json('assets.0.name'), $json('assets.0.sum')]);
    $is('no other asset', 404, $ask($full, 'POST', '/addons/install', ['address' => 'https://github.com/someone/Tool', 'asset' => '../x.zip']));
    $tool = ['address' => 'https://github.com/someone/Tool', 'asset' => 'Tool.zip'];
    $spoil = true;
    $is('begun', 200, $ask($full, 'POST', '/addons/install', $tool));
    $is('one at a time', [409, 'working', 409], [$ask($full, 'POST', '/addons/install', $tool), $json('stop'), $ask($full, 'POST', '/addons/delete', ['name' => 'x'])]);
    $is('a file that is not what GitHub says', ['failed', 'sum', false, 'running'], [($done = $work())->status, $done->note, $has('garrysmod/addons/tool'), $state()]);
    $spoil = false;
    $is('called off', [200, 200], [$ask($full, 'POST', '/addons/install', $tool), $ask($full, 'DELETE', '/jobs/'.$json('job.id'))]);
    $is('and nothing left of it', [null, []], [Job::running($server), File::glob(storage_path('app/garrysmod/*.bin'))]);
    // The node is away for one step: the job waits and goes on.
    $is('once more', 200, $ask($full, 'POST', '/addons/install', $tool));
    (new Work(($job = Job::running($server))->id, $job->tick))->handle(app(Steps::class));
    $node_says = 500;
    (new Work(($job = Job::running($server))->id, $job->tick))->handle(app(Steps::class));
    $is('it waits for the node', ['running', 'send'], [Job::running($server)?->status, Job::running($server)?->step]);
    $node_says = null;
    $done = $work();
    $is('there, while the game runs', ['done', true, 1, 'running'], [$done->status.$done->note, $has('garrysmod/addons/tool/lua/tool.lua'), $done->data['about']['left'] ?? null, $state()]);
    $is('nothing stays of the archive', false, $has($done->data['folder'].'/new'));
    $is('a project without releases', [200, []], [$ask($full, 'POST', '/addons/find', ['address' => 'https://github.com/someone/Plain']), $json('assets')]);
    $is('its source', [200, 'done', true], [$ask($full, 'POST', '/addons/install', ['address' => 'https://github.com/someone/Plain']), $work()->status, $has('garrysmod/addons/plain/lua/autorun/plain.lua')]);
    $is('the list', [200, [['plain', true, false], ['tool', true, true]]], [$ask($full, 'GET', '/addons'), array_map(fn (array $one): array => [$one['name'], $one['on'], $one['content']], $json('folders'))]);
    $hub['someone/Tool'] = ['tag' => 'v2', 'assets' => ['Tool.zip' => $zip('t2.zip', ['Tool/lua/tool.lua' => 'two'])]];
    $forget();
    $is('news', [200, 'v2', substr($sources['someone/Plain']['sha'], 0, 7)], [$ask($full, 'GET', '/addons/news'), $json('newest.tool'), $json('newest.plain')]);
    $is('off', [200, true, false], [$ask($full, 'PUT', '/addons/turn', ['name' => 'tool', 'on' => false]), $has('garrysmod/addons_off/tool/lua/tool.lua'), $has('garrysmod/addons/tool')]);
    $is('an update leaves it off', [200, 'done', 'two', false], [$ask($full, 'POST', '/addons/install', $tool), $work()->status, $text('garrysmod/addons_off/tool/lua/tool.lua'), $has('garrysmod/addons/tool')]);
    $is('back to the old one, and its number', [200, 'one', 'v1'], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $text('garrysmod/addons_off/tool/lua/tool.lua'), Keep::of($server)->data['from']['tool']['tag'] ?? null]);
    $is('on', [200, true], [$ask($full, 'PUT', '/addons/turn', ['name' => 'tool', 'on' => true]), $has('garrysmod/addons/tool/lua/tool.lua')]);
    foreach (['../cfg', '..', 'a/b', '.', 'none'] as $bad) {
        $is("no way out: $bad", true, in_array($ask($full, 'POST', '/addons/delete', ['name' => $bad]), [404, 422], true));
    }
    $files->createDirectory('tool', '/garrysmod/addons_off');
    $is('two of one name', [409, 'both'], [$ask($full, 'PUT', '/addons/turn', ['name' => 'tool', 'on' => false]), $json('stop')]);
    $files->deleteFiles('/garrysmod/addons_off', ['tool']);
    $is('delete', [200, false], [$ask($full, 'POST', '/addons/delete', ['name' => 'tool']), $has('garrysmod/addons/tool')]);
    $is('and back', [200, true], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $has('garrysmod/addons/tool/lua/tool.lua')]);

    // Uploaded archives
    $files->putContent("/$folder/Up.zip", $zip('Up.zip', ['Up/lua/up.lua' => 'x']));
    $files->putContent("/$folder/bad.zip", $zip('bad.zip', ['A/lua/a.lua' => 'x', '../../../../../game.py' => 'gone']));
    $files->putContent("/$folder/link.zip", $zip('link.zip', ['A/lua/a.lua' => 'x', 'A/l' => '/etc/passwd'], fn (ZipArchive $zip) => $zip->setExternalAttributesName('A/l', ZipArchive::OPSYS_UNIX, 0120777 << 16)));
    $files->putContent("/$folder/none.zip", 'no archive');
    $files->putContent("/$folder/words.zip", $zip('words.zip', ['a/readme.txt' => 'x']));
    $is('they wait', [200, 5], [$ask($full, 'GET', '/addons'), count($json('arrivals'))]);
    foreach (['bad.zip' => 'unsafe', 'link.zip' => 'unsafe', 'none.zip' => 'archive', 'words.zip' => 'layout'] as $name => $why) {
        $is("taken: $name", 200, $ask($full, 'POST', '/addons/install', ['file' => $name]));
        $is("refused: $name", ['failed', $why], [($done = $work())->status, $done->note]);
    }
    $is('no way to other files', [404, 'arrival_gone'], [$ask($full, 'POST', '/addons/install', ['file' => '../../game.py']), $json('stop')]);
    $is('a good one', [200, 'done', true, false], [$ask($full, 'POST', '/addons/install', ['file' => 'Up.zip']), ($done = $work())->status.$done->note, $has('garrysmod/addons/up/lua/up.lua'), $has("$folder/Up.zip")]);
    $is('forget', [200, 404], [$ask($full, 'POST', '/addons/forget', ['file' => 'bad.zip']), $ask($full, 'POST', '/addons/forget', ['file' => 'bad.zip'])]);
    $is('the game file is whole', true, str_starts_with((string) $text('game.py'), '"""Pretends'));

    // DarkRP
    $is('DarkRP, and start with it', 200, $ask($full, 'POST', '/addons/program', ['what' => 'darkrp', 'use' => true]));
    $done = $work();
    $server = $server->fresh();
    $is('there', ['done', true, true, 'darkrp', ['darkrp']], [$done->status.$done->note, $has('garrysmod/gamemodes/darkrp/gamemode/init.lua'), $has('garrysmod/addons/darkrpmodification/lua/darkrp_config/settings.lua'), Start::of($server)->value('gamemode'), $done->data['about']['modes'] ?? null]);
    $is('listed with its title', [200, true], [$ask($full, 'GET', '/addons'), in_array(['name' => 'darkrp', 'title' => 'DarkRP', 'from' => null, 'stock' => false], $json('modes'), true)]);
    $files->putContent('/garrysmod/addons/darkrpmodification/lua/darkrp_config/settings.lua', 'changed by me');
    $source('FPtje/DarkRP', 'two', ['darkrp.txt' => '"darkrp" { "title" "DarkRP" }', 'gamemode/init.lua' => 'two']);
    $forget();
    $is('its update leaves what people wrote', [200, 'done', 'two', 'changed by me'], [$ask($full, 'POST', '/addons/program', ['what' => 'darkrp']), $work()->status, $text('garrysmod/gamemodes/darkrp/gamemode/init.lua'), $text('garrysmod/addons/darkrpmodification/lua/darkrp_config/settings.lua')]);
    $is('few copies of programs', true, count(array_filter(Change::query()->where('server_id', $server->id)->get()->all(), fn (Change $one): bool => (bool) $one->data['big'])) <= 3);

    // Admins without ULX: the two groups of the game
    $is('admins', [200, null, null, []], [$ask($full, 'GET', '/admins'), $json('ulib'), $json('ulx'), $json('own')]);
    $sum = $json('sum');
    $is('an account by its name', [200, PERSON], [$ask($full, 'POST', '/admins/account', ['typed' => 'https://steamcommunity.com/id/boss']), $json('steam')]);
    $is('add', 200, $ask($full, 'PUT', '/admins/own', ['sum' => $sum, 'steam' => PERSON, 'name' => 'Boss" { }', 'group' => 'superadmin']));
    $is('it is there', [200, [PERSON => 'superadmin']], [$ask($full, 'GET', '/admins'), array_column($json('own'), 'group', 'steam')]);
    $is('changed since, bad', [409, 422, 422], [$ask($full, 'PUT', '/admins/own', ['sum' => $sum, 'steam' => PERSON, 'group' => 'admin']), $ask($full, 'PUT', '/admins/own', ['sum' => $sum, 'steam' => PERSON, 'group' => 'owner']), $ask($full, 'PUT', '/admins/own', ['sum' => $sum, 'steam' => 'x', 'group' => 'admin'])]);
    $ask($full, 'GET', '/admins');
    $is('out', [200, 200, []], [$ask($full, 'PUT', '/admins/own', ['sum' => $json('sum'), 'steam' => PERSON]), $ask($full, 'GET', '/admins'), $json('own')]);
    $is('groups need ULX', [409, 'ulx_first'], [$ask($full, 'POST', '/admins/group', ['name' => 'helper']), $json('stop')]);

    // ULX
    $is('install, with a restart', 200, $ask($full, 'POST', '/addons/program', ['what' => 'ulx', 'restart' => true]));
    $done = $work();
    $is('both there', ['done', true, true], [$done->status.$done->note, $has('garrysmod/addons/ulib/lua/ulib/init.lua'), $has('garrysmod/addons/ulx/lua/ulx/init.lua')]);
    $until(fn (): bool => $state() === 'running', 60);
    $is('and loaded', true, $until(fn (): bool => str_contains($started(), 'ulib,ulx') && $has('garrysmod/data/ulib/groups.txt'), 40));
    $is('groups', [200, 'folder', ['user', 'admin', 'superadmin'], []], [$ask($full, 'GET', '/admins', ['new' => 1]), $json('ulx'), array_column($json('groups'), 'name'), $json('people')]);
    $is('a person', [200, true], [$ask($full, 'PUT', '/admins/user', ['steam' => PERSON, 'group' => 'admin']), str_contains((string) $json('said'), 'to group admin')]);
    $is('a group', 200, $ask($full, 'POST', '/admins/group', ['name' => 'helper', 'inherit' => 'user']));
    $is('a right', 200, $ask($full, 'PUT', '/admins/allow', ['group' => 'helper', 'what' => 'ulx slap', 'on' => true]));
    $is('all there', [200, [PERSON => 'admin'], ['ulx slap']], [$ask($full, 'GET', '/admins', ['new' => 1]), array_column($json('people'), 'group', 'steam'), array_column($json('groups'), 'allow', 'name')['helper'] ?? null]);
    $is('the commands', [true, true, true], [in_array('ulx adduserid "STEAM_0:1:22202" "admin"', $told(), true), in_array('ulx addgroup "helper" "user"', $told(), true), in_array('ulx groupallow "helper" "ulx slap"', $told(), true)]);
    $is('taken away again', [200, 200, 200], [$ask($full, 'PUT', '/admins/allow', ['group' => 'helper', 'what' => 'ulx slap', 'on' => false]), $ask($full, 'POST', '/admins/group/delete', ['name' => 'helper']), $ask($full, 'PUT', '/admins/user', ['steam' => PERSON])]);
    $is('gone', [200, [], false], [$ask($full, 'GET', '/admins', ['new' => 1]), $json('people'), in_array('helper', array_column($json('groups'), 'name'), true)]);
    foreach ([['POST', '/admins/group', ['name' => 'a"; quit'], 'group'], ['POST', '/admins/group/delete', ['name' => 'superadmin'], 'group_stock'], ['PUT', '/admins/allow', ['group' => 'admin', 'what' => 'a;b', 'on' => true], 'access'], ['PUT', '/admins/user', ['steam' => 'x', 'group' => 'admin'], 'steam']] as [$method, $path, $body, $why]) {
        $is("bad: $path", [422, $why], [$ask($full, $method, $path, $body), $json('stop')]);
    }
    $is('a ban of ULX', 200, $ask($full, 'POST', '/players/ban', ['who' => PERSON, 'minutes' => 60, 'reason' => 'Cheats" ; quit']));
    $is('with its reason and end', [200, true, "Cheats' , quit", true], [$ask($full, 'GET', '/bans'), $json('ulx'), $json('bans.0.reason'), $json('bans.0.until') > time() + 3000]);
    $is('lifted', [200, 200, []], [$ask($full, 'POST', '/players/unban', ['steam' => PERSON]), $ask($full, 'GET', '/bans'), $json('bans')]);
    $is('still running', 'running', $state());

    // Copies of the data
    $is('copy while it runs', 200, $ask($full, 'POST', '/data/copy'));
    $is('made', 'done', ($done = $work())->status.$done->note);
    $is('the list', [200, 1, true, 'hand', ['data', 'sv.db']], [$ask($full, 'GET', '/data'), count($json('copies')), $json('copies.0.whole'), $json('copies.0.why'), $json('copies.0.parts')]);
    $copy = $json('copies.0.id');
    $is('for viewers only that it is there', [200, null, null], [$ask($viewer, 'GET', '/data'), $json('copies'), $json('plan')]);
    $files->putContent('/garrysmod/data/shop/money.txt', '5');
    $is('not while it runs', [409, 'restart_needed'], [$ask($full, 'POST', '/data/back', ['copy' => $copy]), $json('stop')]);
    $is('back, with a restart', 200, $ask($full, 'POST', '/data/back', ['copy' => $copy, 'restart' => true]));
    $is('as it was', ['done', '100'], [($done = $work())->status.$done->note, $text('garrysmod/data/shop/money.txt')]);
    $until(fn (): bool => $state() === 'running', 60);
    $newest = $changes()[0];
    $is('not under a running game', ['back_data', 409, 'stop_first'], [$newest['kind'], $ask($full, 'POST', "/undo/$newest[id]"), $json('stop')]);
    $power('stop');
    $is('taken back', [200, '5'], [$ask($full, 'POST', "/undo/$newest[id]"), $text('garrysmod/data/shop/money.txt')]);
    $is('no other name', [422, 422, 404], [$ask($full, 'POST', '/data/back', ['copy' => '../../x']), $ask($full, 'POST', '/data/delete', ['copy' => '..']), $ask($full, 'POST', '/data/delete', ['copy' => '2026-01-01_00-00-00-abcd'])]);
    $files->putContent('/'.Copies::AT."/$copy/".Copies::ARCHIVE, 'cut');
    $is('a copy that is not whole', [200, 'failed', 'copy_broken', '5'], [$ask($full, 'POST', '/data/back', ['copy' => $copy]), ($done = $work())->status, $done->note, $text('garrysmod/data/shop/money.txt')]);
    $is('deleted', [200, 200, []], [$ask($full, 'POST', '/data/delete', ['copy' => $copy]), $ask($full, 'GET', '/data'), $json('copies')]);

    // Bans while it is off
    $files->deleteFiles('/garrysmod/addons', ['ulx', 'ulib']);
    // Their data stays when they are deleted. That made the page say they came with the collection, and nobody could install them again.
    $ask($full, 'PUT', '/addons/collection', ['typed' => '1000000001']);
    (new GarrysMod\ServerFiles($server))->folder('garrysmod/data/ulx');
    $files->putContent('/garrysmod/data/ulx/config.txt', 'x');
    foreach ([[false, null], [true, 'workshop']] as [$steam_off, $from]) {
        Cache::forget('garrysmod:collection:1000000001');
        $is('deleted, not from the collection'.($steam_off ? ', as long as Steam answers' : ''), [200, true, $from, $from], [$ask($full, 'GET', '/admins'), $has('garrysmod/data/ulib') && $has('garrysmod/data/ulx'), $json('ulib'), $json('ulx')]);
    }
    $steam_off = false;
    $is('only for ever', [409, 'offline'], [$ask($full, 'POST', '/players/ban', ['who' => PERSON, 'minutes' => 5]), $json('stop')]);
    $is('into the file', [200, true], [$ask($full, 'POST', '/players/ban', ['who' => PERSON, 'minutes' => 0]), str_contains((string) $text('garrysmod/cfg/banned_user.cfg'), 'banid 0 STEAM_0:1:22202')]);
    $is('and out', [200, false, true], [$ask($full, 'POST', '/players/unban', ['steam' => PERSON]), str_contains((string) $text('garrysmod/cfg/banned_user.cfg'), 'STEAM_0:1:22202'), str_contains((string) $text('garrysmod/cfg/banned_user.cfg'), 'STEAM_0:0:5')]);

    // Restarts
    $is('nothing to restart', [409, 'offline'], [$ask($full, 'POST', '/restart'), $json('stop')]);
    $power('start');
    $is('restart', 200, $ask($full, 'POST', '/restart', ['copy' => true]));
    $is('restarted, with a copy', ['done', true], [($done = $work())->status.$done->note, $until(fn (): bool => $state() === 'running', 60)]);
    $is('it was said', true, in_array('say "The server restarts in 10 seconds."', $told(), true));
    $is('the start values hold', true, str_contains($started(), 'slots=32 tick=66'));
    $is('a copy of the restart', [200, 'plan'], [$ask($full, 'GET', '/data'), $json('copies.0.why')]);
    $is('an hour before, with own words', 200, $ask($full, 'POST', '/restart', ['minutes' => 60, 'message' => 'Break in {minutes}"; quit']));
    (new Work(($job = Job::running($server))->id, $job->tick))->handle(app(Steps::class));
    $is('told and waiting', [true, true], [in_array("say \"Break in 60', quit\"", $told(), true), Job::running($server)?->step === 'warn']);
    $is('others may not call it off', 403, $ask($viewer, 'DELETE', "/jobs/$job->id"));
    $is('called off', [200, null], [$ask($full, 'DELETE', "/jobs/$job->id"), Job::running($server)]);
    $say('pretend_empty');
    $before = count($told());
    $is('nobody plays: nobody is told', [200, 'done', false], [$ask($full, 'POST', '/restart', ['minutes' => 60]), $work()->status, array_any(array_slice($told(), $before), fn (string $one): bool => str_starts_with($one, 'say '))]);
    $until(fn (): bool => $state() === 'running', 60);

    // Planned ones
    $plan = ['on' => true, 'times' => ['05:00', '17:30'], 'days' => [1, 5], 'zone' => 'Asia/Damascus', 'minutes' => 1, 'message' => '', 'copy' => false];
    foreach ([['times' => ['25:00']], ['times' => []], ['days' => [8]], ['zone' => 'Mars/One'], ['minutes' => 7], ['times' => ['05:00', '05:00']]] as $bad) {
        $is('bad plan: '.json_encode($bad), 422, $ask($full, 'PUT', '/plan', $bad + $plan));
    }
    $is('nothing waits', false, Keep::query()->where('server_id', $server->id)->where('next_at', '<=', time())->exists());
    $is('plan', [200, true], [$ask($full, 'PUT', '/plan', $plan), $json('next') > time()]);
    $is('shown', [200, ['05:00', '17:30'], true], [$ask($full, 'GET', '/data'), $json('plan.times'), $json('next') > time()]);
    $due = fn (int $ago = 1) => Keep::query()->where('server_id', $server->id)->update(['next_at' => time() - $ago]);
    $due();
    $is('it waits', true, Watch::waits());
    (new Round($server->id))->handle();
    $job = Job::running($server);
    $is('begun by itself, the next one is written down', ['restart', true, true], [$job?->kind, $job?->data['planned'] ?? null, Keep::of($server)->next_at > time()]);
    $is('it counts down', [200, 'warn'], [$ask($full, 'GET', '/now'), $json('job.step')]);
    $is('done', 'done', ($done = $work(150))->status.$done->note);
    $until(fn (): bool => $state() === 'running', 60);
    $due(2000);
    (new Round($server->id))->handle();
    $is('too late is not done', [null, 'missed'], [Job::running($server), Keep::of($server)->note]);
    $power('stop');
    $due();
    (new Round($server->id))->handle();
    $is('off stays off', [null, 'was_off', 'offline'], [Job::running($server), Keep::of($server)->note, $state()]);
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => json_encode(['websocket.connect'])]);
    $due();
    (new Round($server->id))->handle();
    $is('it ends with the rights of who set it', [null, 'rights'], [Keep::of($server)->plan, Keep::of($server)->note]);
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => json_encode(['websocket.connect', ...$all])]);
    $is('switched off', [200, 200, null], [$ask($full, 'PUT', '/plan', ['on' => false]), $ask($full, 'GET', '/data'), $json('note')]);

    $is('no way to other hosts', [], array_values(array_filter($asked_out, fn (string $url): bool => preg_match('~^https://(?:(?:api\.|codeload\.)?github\.com|api\.steampowered\.com|steamcommunity\.com)/~', $url) !== 1)));

    // A server of another game
    $server->forceFill(['startup' => 'python game.py other'])->save();
    $egg->forceFill(['name' => 'Something else'])->save();
    $is('not here', [200, false, 404], [$ask($full, 'GET', '/here'), $json('fits'), $ask($full, 'GET', '/overview')]);
    $egg->forceFill(['name' => 'Garry test egg'])->save();

    // Nothing stays when the server goes
    $id = $server->id;
    $clean();
    $is('nothing left', [0, 0, 0], [Change::query()->where('server_id', $id)->count(), Job::query()->where('server_id', $id)->count(), Keep::query()->where('server_id', $id)->count()]);
    $forget();
    File::deleteDirectory($box);
    echo "$asked asked, $wrong wrong\n";
    exit($wrong === 0 ? 0 : 1);
}
