<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class SettingsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);
        $text = $place->files->text(Place::CFG);
        $start = [];
        foreach (array_keys(Settings::START) as $name) {
            $start[$name] = ['value' => $place->start->value($name), 'open' => $place->start->open($name, $request->user())];
        }

        return new JsonResponse(['state' => (new Console($server))->state(), 'there' => $text !== null, 'rows' => Settings::rows((string) $text), 'sum' => hash('sha256', (string) $text), 'start' => $start, 'modes' => $place->modes(),
            'maps' => array_column(Maps::all($place), 'name'), 'egg' => str_contains((string) json_encode($server->egg->config_files ?? '', JSON_UNESCAPED_SLASHES), 'server.cfg')]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $sent = $request->validate(['sum' => ['required', 'string'], 'values' => ['required', 'array', 'max:100'], 'now' => ['nullable', 'boolean']]);
        $now = $sent['now'] ?? false;
        $now && abort_unless($request->user()->can('control.console', $server), 403);
        $values = [];
        foreach ($sent['values'] as $key => $value) {
            $values[(string) $key] = Settings::value((string) $key, $value);
        }
        $this->alone($server, function () use ($request, $place, $sent, $values): void {
            $old = $place->files->text(Place::CFG);
            throw_unless(hash_equals(hash('sha256', (string) $old), $sent['sum']), new Refused('changed'));
            $text = (string) $old;
            foreach ($values as $key => $value) {
                $text = Cfg::set($text, $key, $value);
            }
            Changes::write($place, $request->user(), 'settings', 'settings', [Place::CFG => $text], ['name' => 'server.cfg', 'count' => count($values)]);
        });
        $this->log($server, 'settings', ['name' => implode(', ', array_keys($values))]);
        // The file is written: a node that breaks off now does not undo that.
        $told = $now && rescue(function () use ($server): bool {
            $console = new Console($server);
            if ($console->state() !== 'running') {
                return false;
            }
            // The whole file and not each value: a password would stand in the console for everybody to read.
            $console->say('exec server.cfg');

            return true;
        }, false, false);

        return new JsonResponse(['told' => $told]);
    }

    /** What the server starts with. The egg checks each value once more, with its own rules. */
    public function start(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', 'startup.update');
        $sent = array_filter($request->validate(array_map(fn (string $pattern): array => ['nullable', 'string', "regex:$pattern"], Settings::START)), fn (?string $value): bool => $value !== null);
        throw_if($sent === [], new Refused('value', 422));
        foreach ($sent as $name => $value) {
            throw_unless($place->start->put($name, $value, $request->user()), new Refused('egg', 422, ['name' => $name]));
        }
        $this->log($server, 'start', ['name' => implode(', ', array_map(fn (string $name, string $value): string => "$name $value", array_keys($sent), $sent))]);

        return new JsonResponse(['done' => true]);
    }
}
