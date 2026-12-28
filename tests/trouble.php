<?php

// A node that breaks off in the middle or has too much to do, two people at once, links. php trouble.php inside the panel.
declare(strict_types=1);

namespace {
    require __DIR__.'/setup.php';

    use GarrysMod\Change;
    use GarrysMod\Copies;
    use GarrysMod\Job;
    use GarrysMod\Jobs;
    use GarrysMod\Keep;
    use GarrysMod\Round;
    use GarrysMod\ServerFiles;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Http;
    use Pterodactyl\Facades\Daemon;

    const CFG = '/garrysmod/cfg/server.cfg';
    $text = fn (string $path): ?string => rescue(fn () => $files->getContent('/'.ltrim($path, '/')), null, false);
    $has = fn (string $path): bool => (new ServerFiles($server))->has($path);
    $node = $server->node->getConnectionAddress();
    /** @var ?Closure(string, string): mixed $meddle a number: the node answers with it */
    $meddle = null;
    $body = '';
    Http::fake(function ($request) use (&$meddle, &$body, $node) {
        $url = $request->url();
        if (str_starts_with($url, $node)) {
            $code = $meddle === null ? null : $meddle($request->method(), (string) parse_url($url, PHP_URL_PATH));

            return is_int($code) ? Http::response(['error' => 'pretended trouble'], $code) : null;
        }
        if (str_starts_with($url, 'https://api.github.com/repos/someone/Half/releases')) {
            return Http::response([['tag_name' => 'v2', 'draft' => false, 'assets' => [['name' => 'Half.zip', 'size' => strlen($body), 'digest' => null, 'browser_download_url' => 'https://github.com/someone/Half/releases/download/v2/Half.zip']]]]);
        }

        return str_starts_with($url, 'https://github.com/someone/Half/') ? Http::response($body) : Http::response('', 404);
    });
    Cache::forget('garrysmod:hub:'.hash('sha256', 'someone/Half/releases?per_page=10'));
    $quiet = function (Closure $do) use (&$meddle): mixed {
        try {
            return $do();
        } finally {
            $meddle = null;
        }
    };
    $away = fn (string $method, string $path): ?int => str_ends_with($path, $server->uuid) || str_ends_with($path, '/commands') || str_ends_with($path, '/logs') ? 500 : null;
    $deaf = fn (string $method, string $path): ?int => str_ends_with($path, '/logs') ? 500 : null;
    $ready = fn (): bool => $until(fn (): bool => $state() === 'running', 60);

    // The console is taken for longer than anybody waits
    $power('start');
    $is('running', 'running', $state());
    $lock = Cache::lock("garrysmod:console:$server->id", 60);
    $lock->get();
    $is('a busy console', [409, 'working'], [$ask($full, 'GET', '/players', ['new' => 1]), $json('stop')]);
    $lock->release();

    // The file is written, then the node breaks off: that is no failure of the change
    $files->putContent(CFG, "hostname \"Old\"\n");
    $ask($full, 'GET', '/settings');
    $meddle = $away;
    $is('settings are saved', [200, false], $quiet(fn () => [$ask($full, 'PUT', '/settings', ['sum' => $json('sum'), 'values' => ['hostname' => 'Kept'], 'now' => true]), $json('told')]));
    $is('and there', true, str_contains((string) $text(CFG), 'hostname "Kept"'));

    // The command is taken, and only the answer cannot be heard. The first look is still answered.
    $looks = 0;
    $once = function (string $method, string $path) use (&$looks): ?int {
        return str_ends_with($path, '/logs') && ++$looks > 1 ? 500 : null;
    };
    $meddle = $once;
    $is('a ban counts, heard or not', 200, $quiet(fn () => $ask($full, 'POST', '/players/ban', ['who' => 'STEAM_0:1:5', 'minutes' => 0])));
    $is('and is kept', true, in_array('writeid', $told(), true));
    $meddle = $deaf;
    $is('the map is changed, and kept for the start', [200, null, true], $quiet(fn () => [$ask($full, 'POST', '/maps', ['map' => 'gm_flatgrass', 'start' => true]), $json('now'), $json('kept')]));
    $ready();

    // Planned, and switched off while the node takes its time
    $plan = ['on' => true, 'times' => ['05:00'], 'days' => [1], 'zone' => 'UTC', 'minutes' => 1, 'message' => '', 'copy' => false];
    $is('plan', 200, $ask($full, 'PUT', '/plan', $plan));
    Keep::query()->whereKey($server->id)->update(['next_at' => time() - 1]);
    $meddle = function (string $method, string $path) use ($server): ?int {
        str_ends_with($path, $server->uuid) && Keep::query()->whereKey($server->id)->update(['plan' => null, 'next_at' => null]);

        return null;
    };
    $quiet(fn () => (new Round($server->id))->handle());
    $is('switched off is off', null, Job::running($server));
    $gone = fn () => Job::query()->where('server_id', $server->id)->where('status', 'running')->update(['status' => 'failed']);
    $gone();

    // A copy is packed and moved, then the node does not take its note
    $notes = 0;
    $meddle = function (string $method, string $path) use (&$notes): ?int {
        return str_ends_with($path, '/files/write') && ++$notes === 1 ? 429 : null;
    };
    $is('copy', 200, $ask($full, 'POST', '/data/copy'));
    $done = $quiet(fn () => $work(60));
    $is('the copy is there all the same', ['done', 1], [$done->status.$done->note, count((new Copies(GarrysMod\Place::of($server)))->all())]);
    $gone();

    // Too much to do is no broken archive
    $power('stop');
    $ask($full, 'GET', '/data');
    $busy = 0;
    $meddle = function (string $method, string $path) use (&$busy): ?int {
        return str_ends_with($path, '/files/decompress') && ++$busy === 1 ? 429 : null;
    };
    $is('bring it back', 200, $ask($full, 'POST', '/data/back', ['copy' => $json('copies.0.id')]));
    $done = $quiet(fn () => $work(90));
    $is('a busy node is asked again', ['done', true], [$done->status.$done->note, $busy > 1]);

    // A link is not written through
    $files->putContent('/linked.txt', 'mine 1');
    $files->deleteFiles('/', ['garrysmod/cfg/server.cfg']);
    $power('start');
    Daemon::server($server)->commands('pretend_link');
    $until(fn (): bool => str_contains((string) $text('/told.txt'), 'pretend_link'), 15);
    sleep(1);
    $ask($full, 'GET', '/settings');
    $is('a link is left alone', [409, 'link'], [$ask($full, 'PUT', '/settings', ['sum' => $json('sum'), 'values' => ['sv_gravity' => '5']]), $json('stop')]);
    $is('and what it leads to', 'mine 1', $text('/linked.txt'));
    $files->deleteFiles('/', ['garrysmod/cfg/server.cfg']);
    $files->putContent(CFG, "hostname \"Old\"\n");

    // An addon is updated, and the node breaks off between the old one and the new one
    $power('stop');
    (new ServerFiles($server))->folder('garrysmod/addons/half/lua');
    $files->putContent('/garrysmod/addons/half/lua/x.lua', 'old');
    $zip = new ZipArchive;
    $zip->open($box = (string) tempnam(sys_get_temp_dir(), 'gmtest'), ZipArchive::OVERWRITE);
    $zip->addFromString('half/lua/x.lua', 'new');
    $zip->close();
    $body = (string) file_get_contents($box);
    unlink($box);
    $install = fn (): int => $ask($full, 'POST', '/addons/install', ['address' => 'https://github.com/someone/Half', 'asset' => 'Half.zip']);
    $moves = 0;
    $break = function (string $method, string $path) use (&$moves): ?int {
        return str_ends_with($path, '/files/rename') && ++$moves > 1 ? 500 : null;
    };
    $step = function () use (&$server): void {
        $job = Job::running($server);
        $job && (new GarrysMod\Work($job->id, $job->tick))->handle(app(GarrysMod\Steps::class));
    };
    $is('update', 200, $install());
    $meddle = $break;
    for ($n = 0; $n < 40 && $moves < 2; $n++) {
        $step();
    }
    $meddle = null;
    $is('it waits for the node', 'running', Job::query()->where('server_id', $server->id)->latest('id')->value('status'));
    $done = $work(90);
    $is('and goes on', ['done', 'new'], [$done->status.$done->note, $text('garrysmod/addons/half/lua/x.lua')]);
    $newest = fn (): int => (int) Change::query()->where('server_id', $server->id)->where('done', true)->max('id');
    $is('with the way back', [200, 'old'], [$ask($full, 'POST', '/undo/'.$newest()), $text('garrysmod/addons/half/lua/x.lua')]);

    $moves = 0;
    $is('update once more', 200, $install());
    $meddle = $break;
    for ($n = 0; $n < 40 && $moves < 2; $n++) {
        $step();
    }
    // The quarter of an hour is over
    $job = Job::running($server);
    $job->data = ['away' => time() - 1000] + $job->data;
    $job->save();
    $step();
    $is('it gives up', 'failed', $job->fresh()->status);
    $meddle = null;
    $half = fn () => Change::query()->where(['server_id' => $server->id, 'done' => false]);
    $is('the old addon is not lost', true, $has('garrysmod/addons/half') || $half()->exists());
    $half()->toBase()->update(['updated_at' => now()->subMinutes(5)]);
    $is('the planner looks after it', true, Jobs::waits());
    Jobs::tick();
    $is('and puts it back', ['old', 0], [$text('garrysmod/addons/half/lua/x.lua'), $half()->count()]);

    // The same for a file: the node writes nothing any more, not even the way back
    $old = (string) $text(CFG);
    $ask($full, 'GET', '/settings');
    $writes = 0;
    $lets = false;
    $meddle = function (string $method, string $path) use (&$writes, &$lets, $files): ?int {
        if ($lets || ! str_ends_with($path, '/files/write') || ++$writes < 2) {
            return null;
        }
        // The disk took the name and not the content
        $lets = true;
        $files->putContent(CFG, '');
        $lets = false;

        return 500;
    };
    $is('nothing is said to be saved', true, $quiet(fn () => $ask($full, 'PUT', '/settings', ['sum' => $json('sum'), 'values' => ['hostname' => 'Broken']])) >= 500);
    $is('the file is empty now', '', $text(CFG));
    $is('an empty file is mended before the next change', [200, $old], [$ask($full, 'PUT', '/addons/turn', ['name' => 'half', 'on' => false]), $text(CFG)]);

    // Nothing of a password is kept anywhere but in the file itself
    $ask($full, 'GET', '/settings');
    $power('start');
    $is('a password', 200, $ask($full, 'PUT', '/settings', ['sum' => $json('sum'), 'values' => ['sv_password' => 'pretended-word-7'], 'now' => true]));
    $ask($viewer, 'GET', '/overview');
    $kept = json_encode([Job::query()->where('server_id', $server->id)->get(), Change::query()->where('server_id', $server->id)->get(), $told(), Illuminate\Support\Facades\DB::table('activity_logs')->latest('id')->limit(60)->get(), (string) $last->getContent()]);
    $ask($full, 'GET', '/settings');
    $is('no word of it', [false, false], [str_contains((string) $kept, 'pretended-word-7'), str_contains((string) $last->getContent(), 'pretended-word-7')]);

    Cache::forget('garrysmod:hub:'.hash('sha256', 'someone/Half/releases?per_page=10'));
    $clean();
    echo "$asked asked, $wrong wrong\n";
    exit($wrong === 0 ? 0 : 1);
}
