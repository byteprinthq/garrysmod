<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

/** Copies of what players have, and the restarts that are planned. */
final class DataController extends Controller
{
    use Guards;

    private const array PACK = [...self::WRITE, 'file.archive'];

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $user = $request->user();
        $answer = ['state' => (new Console($server))->state(), 'copies' => null, 'parts' => null, 'plan' => null, 'next' => null, 'note' => null, 'leads' => Keep::LEADS];
        if ($user->can('ext.garrysmod.data', $server) && self::reads($request, $server)) {
            $copies = new Copies(Place::of($server));
            $answer['copies'] = $copies->all();
            $answer['parts'] = $copies->parts();
        }
        if ($user->can('ext.garrysmod.restart', $server)) {
            $keep = Keep::of($server);
            [$answer['plan'], $answer['note']] = [$keep->plan, $keep->note];
            $answer['next'] = $keep->next_at === null || $keep->plan === null ? null : $keep->next_at + $keep->plan['minutes'] * 60;
        }

        return new JsonResponse($answer);
    }

    public function copy(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'data', ...self::PACK);

        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), 'copy', ['steps' => ['copy'], 'area' => 'data', 'rights' => ['ext.garrysmod.data', ...self::PACK], 'live' => true, 'why' => 'hand'])->shown()]);
    }

    public function back(Request $request, Server $server): JsonResponse
    {
        $rights = [...self::PACK, 'file.delete'];
        $place = $this->may($request, $server, 'data', ...$rights);
        $sent = $request->validate(['copy' => ['required', 'string', 'regex:'.Copies::STAMP], 'restart' => ['nullable', 'boolean']]);
        $restart = (bool) ($sent['restart'] ?? false);
        foreach ($power = $restart ? ['control.stop', 'control.start'] : [] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        $note = (new Copies($place))->note($sent['copy']) ?? throw new Refused('gone', 404);

        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), 'back_data', ['steps' => ['open', 'warn', 'stop', 'back', 'start'], 'area' => 'data', 'rights' => ['ext.garrysmod.data', ...$rights, ...$power], 'restart' => $restart, 'copy' => $sent['copy'], 'about' => ['name' => $note['at']]])->shown()]);
    }

    public function delete(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'data', 'file.delete', ...self::READ);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'regex:'.Copies::STAMP]])['copy'];
        $this->alone($server, function () use ($place, $copy): void {
            throw_unless($place->files->has(Copies::AT."/$copy"), new Refused('gone', 404));
            $place->files->remove(Copies::AT."/$copy");
        });
        $this->log($server, 'copy_out', ['name' => $copy]);

        return new JsonResponse(['done' => true]);
    }

    /** @return list<mixed> */
    private static function message(): array
    {
        return ['nullable', 'string', 'max:200'];
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $sent = $request->validate(['minutes' => ['nullable', 'integer', 'in:0,'.implode(',', Keep::LEADS)], 'message' => self::message(), 'copy' => ['nullable', 'boolean']]);
        $job = Round::job((int) ($sent['minutes'] ?? 0), Game::clean((string) ($sent['message'] ?? '')), (bool) ($sent['copy'] ?? false));
        $this->may($request, $server, 'restart', ...array_values(array_diff($job['rights'], ['ext.garrysmod.restart'])));
        throw_if((new Console($server))->state() === 'offline', new Refused('offline'));

        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), 'restart', $job)->shown()]);
    }

    public function plan(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', 'control.stop', 'control.start', 'control.restart');
        if (! $request->validate(['on' => ['required', 'boolean']])['on']) {
            Keep::of($server)->fill(['plan' => null, 'next_at' => null, 'note' => null])->save();
            $this->log($server, 'plan_off');

            return new JsonResponse(['next' => null]);
        }
        $sent = $request->validate(['times' => ['required', 'array', 'list', 'min:1', 'max:12'], 'times.*' => ['string', 'distinct', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/D'], 'days' => ['required', 'array', 'list', 'min:1', 'max:7'], 'days.*' => ['integer', 'distinct', 'between:1,7'], 'zone' => ['required', 'string', 'timezone:all'],
            'minutes' => ['required', 'integer', 'in:'.implode(',', Keep::LEADS)], 'message' => self::message(), 'copy' => ['nullable', 'boolean']]);
        foreach (($sent['copy'] ?? false) ? Round::copies() : [] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        $plan = ['times' => $sent['times'], 'days' => array_map(intval(...), $sent['days']), 'zone' => $sent['zone'], 'minutes' => (int) $sent['minutes'], 'message' => Game::clean((string) ($sent['message'] ?? '')), 'copy' => (bool) ($sent['copy'] ?? false)];
        $keep = Keep::of($server)->fill(['user_id' => $request->user()->id, 'plan' => $plan, 'next_at' => Keep::due($plan, time()), 'note' => null]);
        $keep->save();
        $this->log($server, 'plan', ['times' => implode(', ', $plan['times'])]);

        return new JsonResponse(['next' => $keep->next_at + $plan['minutes'] * 60]);
    }
}
