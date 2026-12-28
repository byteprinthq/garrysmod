<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK);
        $console = new Console($server);
        $state = $console->state();
        $look = $state === 'running' ? (new Game($place, $console))->look($request->boolean('new')) : null;

        return new JsonResponse(['state' => $state, 'status' => $look['status'] ?? null, 'raw' => $look['raw'] ?? null, 'at' => $look['at'] ?? null]);
    }

    public function say(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK);
        $text = Game::clean($request->validate(['text' => ['required', 'string', 'max:200']])['text']);
        throw_if($text === '', new Refused('value', 422));
        $this->speaking($place)->say($text);
        $this->log($server, 'say', ['text' => $text]);

        return new JsonResponse(['done' => true]);
    }

    public function kick(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK);
        $sent = $request->validate(['id' => ['required', 'integer', 'between:0,65534'], 'name' => ['present', 'nullable', 'string', 'max:128'], 'reason' => ['nullable', 'string', 'max:120']]);
        $gone = $this->speaking($place)->kick((int) $sent['id'], (string) $sent['name'], (string) ($sent['reason'] ?? ''));
        $this->log($server, 'kick', ['name' => (string) $sent['name']]);

        return new JsonResponse(['gone' => $gone]);
    }

    public function bans(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::READ);
        $ulx = $place->ulx();
        $running = (new Console($server))->state() === 'running';
        if ($ulx) {
            return new JsonResponse(['ulx' => true, 'running' => $running, 'whole' => true, 'bans' => $this->ulib($place)]);
        }
        // Those with an end are only in the memory of the running game.
        $said = $running && $request->user()->can('control.console', $server) ? (new Console($server))->ask('listid', Bans::listed(...), 3) : null;

        return new JsonResponse(['ulx' => false, 'running' => $running, 'whole' => ! $running || $said !== null, 'bans' => $said ?? Bans::written($place->files->text(Place::BANS))]);
    }

    /** @return list<array<string, mixed>> */
    private function ulib(Place $place): array
    {
        $rows = Db::read($place)['ulib_bans'];
        if ($rows === null) {
            // Older versions of ULib kept them in a file.
            $all = Ulib::read((string) $place->files->text(Place::GAME.'/data/ulib/bans.txt')) ?? throw new Refused('unreadable');
            $rows = [];
            foreach ($all as $id => $one) {
                is_array($one) && $rows[] = ['steamid' => (string) $id] + array_filter($one, is_string(...));
            }
        }

        return Bans::ulib($rows);
    }

    public function ban(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK, ...self::READ);
        $sent = $request->validate(['who' => ['required', 'string', 'max:200'], 'minutes' => ['required', 'integer', 'between:0,5256000'], 'reason' => ['nullable', 'string', 'max:120'], 'id' => ['nullable', 'integer', 'between:0,65534'], 'name' => ['nullable', 'string', 'max:128']]);
        $long = SteamId::typed($sent['who']);
        $id = SteamId::game($long);
        $console = new Console($server);
        $minutes = (int) $sent['minutes'];
        $reason = Game::clean((string) ($sent['reason'] ?? ''));
        $said = null;
        if ($console->state() !== 'running') {
            throw_if($console->state() !== 'offline', new Refused('moving'));
            // While it is off only the file is left, and that knows no end. ULX reads its own list instead.
            throw_if($minutes > 0 || $place->ulx(), new Refused('offline'));
            $this->file($request, $place, $long, true);
        } elseif ($place->ulx()) {
            $said = $console->tell("ulx banid \"$id\" $minutes".($reason === '' ? '' : " \"$reason\""), 3);
        } else {
            $said = $console->tell("banid $minutes $id kick", 3);
            // Only bans for ever are written.
            $minutes === 0 && $console->say('writeid');
        }
        // The game may keep somebody who is there: out with them, if it still is the same one.
        if ($said !== null && isset($sent['id'], $sent['name'])) {
            $game = new Game($place, $console);
            rescue(fn () => array_any($game->look(true)['status']['players'] ?? [], fn (array $one): bool => $one['steam'] === $long) && $game->kick((int) $sent['id'], $sent['name'], $reason), report: false);
        }
        $this->log($server, 'ban', ['name' => $id, 'minutes' => $minutes]);

        return new JsonResponse(['id' => $id, 'said' => $said === null ? null : Status::plain($said)]);
    }

    public function unban(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK, ...self::READ);
        $long = SteamId::long((string) $request->validate(['steam' => ['required', 'string', 'max:40']])['steam']) ?? throw new Refused('steam', 422);
        $id = SteamId::game($long);
        $console = new Console($server);
        $state = $console->state();
        $said = null;
        if ($state === 'running') {
            if ($place->ulx()) {
                $said = $console->tell("ulx unban \"$id\"", 3);
            } else {
                $said = $console->tell("removeid $id", 3);
                $console->say('writeid');
            }
        } else {
            throw_if($state !== 'offline', new Refused('moving'));
            throw_if($place->ulx(), new Refused('offline'));
            $this->file($request, $place, $long, false);
        }
        $this->log($server, 'unban', ['name' => $id]);

        return new JsonResponse(['said' => $said === null ? null : Status::plain($said)]);
    }

    private function file(Request $request, Place $place, string $long, bool $on): void
    {
        foreach (['file.create', 'file.update'] as $right) {
            abort_unless($request->user()->can($right, $place->server), 403);
        }
        $this->alone($place->server, fn () => Changes::write($place, $request->user(), $on ? 'ban' : 'unban', 'players', [Place::BANS => Bans::write($place->files->text(Place::BANS), $long, $on)], ['name' => SteamId::game($long)]));
    }
}
