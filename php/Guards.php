<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\Request;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Activity\ActivityLogService;

/** What every route needs: is this our game, may this person do it, one change at a time, a line in the activity log. */
trait Guards
{
    private const array READ = ['file.read', 'file.read-content'];

    private const array WRITE = ['file.read', 'file.read-content', 'file.create', 'file.update'];

    private const array SPEAK = ['control.console'];

    private function may(Request $request, Server $server, string $ours, string ...$panel): Place
    {
        // Plans refuses the addresses of a closed extension by itself; this is asked once more, so that nothing here hangs on it alone.
        abort_unless(Allowed::open($server), 403);
        foreach (["ext.garrysmod.$ours", ...$panel] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }

        return Place::of($server);
    }

    private static function reads(Request $request, Server $server): bool
    {
        return array_all(self::READ, fn (string $right): bool => $request->user()->can($right, $server));
    }

    /** @param array<string, mixed> $about */
    private function log(Server $server, string $what, array $about = []): void
    {
        app(ActivityLogService::class)->event("server:garrysmod.$what")->subject($server)->property($about)->log();
    }

    /** One change to the files of a server at a time, and none while a job is at work on them. */
    private function alone(Server $server, \Closure $work): mixed
    {
        return Refused::locked('garrysmod:job:'.$server->id, 60, 5, function () use ($server, $work): mixed {
            throw_if(Job::running($server) !== null, new Refused('working'));
            Changes::mend($server);

            return $work();
        });
    }

    /** What the console is told needs a server that listens. */
    private function speaking(Place $place): Game
    {
        $console = new Console($place->server);
        throw_unless($console->state() === 'running', new Refused('offline'));

        return new Game($place, $console);
    }
}
