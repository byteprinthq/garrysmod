<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class MapsController extends Controller
{
    use Guards;

    private const string FILE = '/^([a-z0-9_][a-z0-9_.-]{0,63})\.bsp$/iD';

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps', ...self::READ);
        $state = (new Console($server))->state();
        $start = $place->start;
        $arrivals = array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'size' => $one['size'], 'changed' => $one['changed']], array_filter($place->files->in(ServerFiles::ARRIVALS), fn (array $one): bool => ! $one['folder'] && preg_match(self::FILE, $one['name']) === 1)));

        return new JsonResponse(['state' => $state, 'maps' => Maps::all($place), 'modes' => $place->modes(), 'arrivals' => $arrivals,
            'now' => $state === 'running' && $request->user()->can('control.console', $server) ? (new Game($place, new Console($server)))->look()['status']['map'] ?? null : null,
            'start' => ['map' => $start->value('map'), 'mode' => $start->value('gamemode'), 'open' => $start->open('map', $request->user()), 'mode_open' => $start->open('gamemode', $request->user())]]);
    }

    public function change(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps', ...self::SPEAK);
        $sent = $request->validate(['map' => ['required', 'string', 'regex:'.Maps::NAME], 'mode' => ['nullable', 'string', 'regex:'.Maps::MODE], 'start' => ['nullable', 'boolean']]);
        $starts = (bool) ($sent['start'] ?? false);
        $starts && abort_unless($request->user()->can('startup.update', $server), 403);
        $mode = $sent['mode'] ?? null;
        $now = $this->speaking($place)->change($sent['map'], $mode);
        // The next start begins with it too, as far as the egg has variables for that.
        $kept = $starts ? $place->start->put('map', $sent['map'], $request->user()) && ($mode === null || $place->start->put('gamemode', $mode, $request->user())) : null;
        $this->log($server, 'map', ['name' => $sent['map']]);

        return new JsonResponse(['now' => $now, 'kept' => $kept]);
    }

    /** An uploaded map goes into the folder of the maps. One of the same name goes aside, for the way back. */
    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps', ...self::WRITE);
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:100']])['file'];
        $from = ServerFiles::ARRIVALS."/$file";
        throw_unless(preg_match(self::FILE, $file, $part) === 1 && $place->files->size($from) !== null, new Refused('arrival_gone', 404));
        throw_if(in_array(strtolower($part[1]), Maps::STOCK, true), new Refused('stock'));
        throw_unless($place->files->head($from, 4) === 'VBSP', new Refused('no_map', 422));
        $this->alone($server, function () use ($request, $place, $from, $part): void {
            $to = Place::MAPS."/$part[1].bsp";
            $folder = Changes::folder();
            Changes::apply($place, $request->user(), 'map_in', 'maps', [$place->files->has($to) ? [['from' => $to, 'to' => "$folder/old/$part[1].bsp"]] : [], [['from' => $from, 'to' => $to]]], [], ['name' => $part[1]], $folder);
        });
        $this->log($server, 'map_in', ['name' => $part[1]]);

        return new JsonResponse(['done' => true]);
    }

    public function delete(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps', 'file.delete', ...self::WRITE);
        $name = (string) $request->validate(['map' => ['required', 'string', 'regex:'.Maps::NAME]])['map'];
        throw_if(in_array($name, Maps::STOCK, true), new Refused('stock'));
        $this->alone($server, function () use ($request, $place, $name): void {
            $folder = Changes::folder();
            $all = array_values(array_filter(["$name.bsp", "$name.nav", "$name.ain"], fn (string $one): bool => $place->files->has(Place::MAPS."/$one")));
            throw_unless(in_array("$name.bsp", $all, true), new Refused('gone', 404));
            Changes::apply($place, $request->user(), 'map_out', 'maps', [array_map(fn (string $one): array => ['from' => Place::MAPS."/$one", 'to' => "$folder/old/$one"], $all)], [], ['name' => $name], $folder);
        });
        $this->log($server, 'map_out', ['name' => $name]);

        return new JsonResponse(['done' => true]);
    }
}
