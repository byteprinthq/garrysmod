<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    public function here(Request $request, Server $server): JsonResponse
    {
        abort_unless(Allowed::open($server) && $request->user()->can('ext.garrysmod.view', $server), 403);

        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    /** What is being done, or how the last thing ended. */
    public static function job(Server $server): ?array
    {
        return (Job::running($server) ?? Job::query()->where('server_id', $server->id)->where('updated_at', '>', now()->subHour())->latest('updated_at')->latest('id')->first())?->shown();
    }

    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => self::job($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $details = (array) json_decode((string) json_encode(Daemon::server($server)->details()), true);
        $state = (string) ($details['state'] ?? 'offline');
        // Asking the game writes a line into the console: only for people who may do that themselves.
        $look = $state === 'running' && $request->user()->can('control.console', $server) ? (new Game($place, new Console($server)))->look($request->boolean('new'))['status'] : null;
        $keep = Keep::of($server);
        $answer = ['state' => $state, 'reads' => self::reads($request, $server), 'job' => self::job($server), 'most' => is_numeric($most = $place->start->value('maxplayers')) ? (int) $most : null,
            'memory' => ['now' => (int) (($details['utilization']['memory_bytes'] ?? 0) / 1_048_576), 'limit' => $server->memory], 'up' => (int) (($details['utilization']['uptime'] ?? 0) / 1000),
            'look' => $look === null ? null : ['map' => $look['map'], 'name' => $look['name'], 'humans' => $look['humans'], 'bots' => $look['bots'], 'most' => $look['most']],
            'map' => $place->start->value('map'), 'mode' => $place->start->value('gamemode'), 'tickrate' => is_numeric($tick = $place->start->value('tickrate')) ? (int) $tick : null, 'address' => $server->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port,
            'next' => $keep->next_at === null || $keep->plan === null ? null : $keep->next_at + $keep->plan['minutes'] * 60, 'version' => $look['version'] ?? null, 'problems' => [],
            'changes' => Change::query()->where('server_id', $server->id)->where('done', true)->orderByDesc('id')->limit(15)->get()->map(fn (Change $one): array => $one->shown())->all()];
        // Without the right to read files nothing is said about them.
        if ($answer['reads']) {
            $answer['version'] = $place->version() ?? $answer['version'];
            $say = function (string $word, string $level, ?string $to = null, string $name = '') use (&$answer): void {
                $answer['problems'][] = ['word' => $word, 'level' => $level, 'to' => $to, 'name' => $name];
            };
            if (! $place->files->has(Place::GAME)) {
                $say('no_game', 'bad');
            } else {
                [$ulib, $ulx] = [$place->has('ulib'), $place->has('ulx')];
                $ulx !== null && $ulib === null && $say('ulib', 'bad', 'admins');
                $mode = $answer['mode'];
                // Only what lies in folders can be seen: with a collection it may come from there.
                $mode !== null && $mode !== '' && $place->collection() === null && Workshop::singles($place->files->text(Place::SINGLES)) === [] && ! in_array(strtolower($mode), array_map(strtolower(...), array_column($place->modes(), 'name')), true) && $say('mode', 'bad', 'settings', $mode);
                $cfg = Cfg::read((string) $place->files->text(Place::CFG));
                ($cfg['sv_allowcslua'] ?? '0') !== '0' && $say('cslua', 'note', 'settings');
                ($cfg['sv_cheats'] ?? '0') !== '0' && $say('cheats', 'note', 'settings');
                ($cfg['sv_lan'] ?? '0') !== '0' && $say('lan', 'note', 'settings');
            }
            $place->start->value('sv_setsteamaccount') === '' && $say('no_token', 'note');
        }

        return new JsonResponse($answer);
    }

    /** What went wrong in Lua, from what the console shows and from the files the game can keep. */
    public function errors(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view', ...self::READ, ...self::SPEAK);
        $texts = [implode("\n", (new Console($server))->shown())];
        $logged = false;
        foreach ([Place::ERRORS, Place::LOG] as $path) {
            $size = $place->files->size($path);
            if ($size !== null) {
                $logged = true;
                // The file has the lines of the console too: counted once.
                $texts = $size <= 3_000_000 ? [(string) $place->files->text($path, 3_000_000)] : $texts;
                break;
            }
        }

        return new JsonResponse(['groups' => Errors::read($texts), 'logged' => $logged]);
    }

    public function undo(Request $request, Server $server, int $change): JsonResponse
    {
        $place = $this->may($request, $server, 'view', ...self::WRITE);
        $one = Change::query()->where('server_id', $server->id)->find($change) ?? throw new Refused('gone', 404);
        foreach (["ext.garrysmod.$one->area", 'file.delete'] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        $this->alone($server, function () use ($request, $server, $place, $one): void {
            // A database the game has open is only moved while it is off.
            throw_if($one->data['off'] && (new Console($server))->state() !== 'offline', new Refused('stop_first'));
            Changes::undo($place, $request->user(), $one->refresh());
        });
        $this->log($server, 'undo', ['name' => (string) ($one->data['about']['name'] ?? '')]);

        return new JsonResponse(['done' => true]);
    }

    public function cancel(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'view');
        $one = Job::query()->where('server_id', $server->id)->find($job) ?? throw new Refused('gone', 404);
        abort_unless($request->user()->can('ext.garrysmod.'.($one->data['area'] ?? 'addons'), $server), 403);
        Jobs::cancel($server, $one);
        $this->log($server, 'called_off');

        return new JsonResponse(['done' => true]);
    }
}
