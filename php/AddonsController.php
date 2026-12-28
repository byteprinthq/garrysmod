<?php

declare(strict_types=1);

namespace GarrysMod;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Pterodactyl\Services\Nodes\NodeJwt;

final class AddonsController extends Controller
{
    use Guards;

    private const array FETCH = [...self::WRITE, 'file.delete', 'file.archive'];

    private const array POWER = ['control.stop', 'control.start'];

    private const string FILE = '/^[^\/\\\\\x00-\x1f]{1,180}\.zip$/iD';

    /** A map may be sent too, but only somebody who may change maps can put it to use. */
    private const string ANY = '/^[^\/\\\\\x00-\x1f]{1,180}\.(?:zip|bsp)$/iD';

    /** The first version that reads the list of single addons, as the wiki of the game says. */
    private const string SINCE = '2026.09.22';

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', ...self::READ);
        $arrivals = array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'size' => $one['size'], 'changed' => $one['changed']], array_filter($place->files->in(ServerFiles::ARRIVALS), fn (array $one): bool => ! $one['folder'] && preg_match(self::FILE, $one['name']) === 1)));
        [$singles, $downloads] = [$place->files->text(Place::SINGLES), $place->files->text(Place::DOWNLOADS)];
        $version = $place->version();

        return new JsonResponse(['state' => (new Console($server))->state(), 'online' => Release::allowed(), 'collection' => ['id' => $place->collection(), 'open' => $place->start->open('host_workshop_collection', $request->user())],
            'singles' => ['ids' => Workshop::singles($singles), 'sum' => hash('sha256', (string) $singles), 'old' => $version !== null && preg_match('/^\d{4}\./', $version) === 1 && version_compare($version, self::SINCE, '<')],
            'downloads' => ['ids' => Workshop::downloads($downloads), 'sum' => hash('sha256', (string) $downloads), 'others' => Addons::others($place)],
            'fast' => (Cfg::read((string) $place->files->text(Place::CFG))['sv_downloadurl'] ?? '') !== '',
            'folders' => Addons::all($place), 'modes' => $place->modes(), 'mode' => $place->start->value('gamemode'), 'mode_open' => $place->start->open('gamemode', $request->user()), 'arrivals' => $arrivals]);
    }

    /** Names, sizes and words from Steam for everything that comes from the Workshop. */
    public function workshop(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', ...self::READ);
        $new = $request->boolean('new');
        $singles = Workshop::singles($place->files->text(Place::SINGLES)) ?? [];
        $listed = [...Workshop::downloads($place->files->text(Place::DOWNLOADS)) ?? [], ...Addons::others($place)];
        $stop = null;
        $gone = false;
        $collected = $items = [];
        try {
            if ($place->collection() !== null) {
                $collected = Steam::collection($place->collection(), $new);
                $gone = $collected === null;
            }
            $items = Steam::items(array_slice(array_values(array_unique([...$collected ?? [], ...$singles, ...$listed])), 0, 600), $new);
        } catch (Refused $problem) {
            // Without Steam the numbers are still there.
            $stop = $problem->getMessage();
            $collected = $collected ?: Steam::known((string) $place->collection());
        }
        $found = Workshop::found($place);
        $all = [];
        foreach (array_values(array_unique([...$collected ?? [], ...$singles, ...$listed])) as $id) {
            $all[] = ['id' => $id, 'item' => $items[$id] ?? null, 'known' => array_key_exists($id, $items), 'collection' => in_array($id, $collected ?? [], true), 'single' => in_array($id, $singles, true), 'listed' => in_array($id, $listed, true), 'content' => $found[$id]['content'] ?? null, 'looked' => isset($found[$id])];
        }

        return new JsonResponse(['items' => $all, 'gone' => $gone, 'stop' => $stop]);
    }

    /** Looks into the files the server loaded from the Workshop: which hold models, pictures and sounds players must have. */
    public function look(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', ...self::READ);
        $ids = array_values(array_unique([...($place->collection() === null ? [] : Steam::known($place->collection())), ...Workshop::singles($place->files->text(Place::SINGLES)) ?? []]));
        ['left' => $left] = Workshop::look($place, $ids);

        return new JsonResponse(['left' => $left]);
    }

    public function collection(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', 'startup.update');
        $typed = trim((string) ($request->validate(['typed' => ['present', 'nullable', 'string', 'max:300']])['typed'] ?? ''));
        $id = $typed === '' ? '' : Workshop::number($typed) ?? throw new Refused('workshop', 422);
        // One nobody may see loads nothing, and the console is the only place that would say so.
        throw_if($id !== '' && Release::allowed() && Steam::collection($id, true) === null, new Refused('no_collection', 422));
        throw_unless($place->start->put('host_workshop_collection', $id, $request->user()), new Refused('egg', 422, ['name' => 'host_workshop_collection']));
        $this->log($server, 'collection', ['name' => $id]);

        return new JsonResponse(['id' => $id === '' ? null : $id]);
    }

    /** @return array{ids: list<string>, sum: string} */
    private static function ids(Request $request): array
    {
        $sent = $request->validate(['ids' => ['present', 'array', 'list', 'max:500'], 'ids.*' => ['required', 'string', 'max:300'], 'sum' => ['required', 'string']]);

        return ['ids' => array_values(array_unique(array_map(fn (string $one): string => Workshop::number($one) ?? throw new Refused('workshop', 422), $sent['ids']))), 'sum' => $sent['sum']];
    }

    /** Single addons of the Workshop, without a collection. */
    public function singles(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', ...self::WRITE);
        ['ids' => $ids, 'sum' => $sum] = self::ids($request);
        $this->alone($server, function () use ($request, $place, $ids, $sum): void {
            $old = $place->files->text(Place::SINGLES);
            throw_unless(hash_equals(hash('sha256', (string) $old), $sum), new Refused('changed'));
            $new = array_values(array_diff($ids, Workshop::singles($old) ?? throw new Refused('unreadable')));
            // A collection in this list would do nothing, and a wrong number too.
            foreach ($new !== [] && Release::allowed() ? Steam::items($new) : [] as $id => $item) {
                throw_if($item === null, new Refused('no_item', 422, ['name' => (string) $id]));
            }
            Changes::write($place, $request->user(), 'singles', 'addons', [Place::SINGLES => $ids === [] ? null : Workshop::writeSingles($ids)], ['count' => count($ids)]);
        });
        $this->log($server, 'singles', ['count' => count($ids)]);

        return new JsonResponse(['done' => true]);
    }

    /** What players download from the Workshop: a file of our own, and only that. */
    public function downloads(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', ...self::WRITE);
        ['ids' => $ids, 'sum' => $sum] = self::ids($request);
        $this->alone($server, function () use ($request, $place, $ids, $sum): void {
            $old = $place->files->text(Place::DOWNLOADS);
            throw_unless(hash_equals(hash('sha256', (string) $old), $sum), new Refused('changed'));
            throw_if(Workshop::downloads($old) === null, new Refused('not_ours'));
            Changes::write($place, $request->user(), 'downloads', 'addons', [Place::DOWNLOADS => $ids === [] ? null : Workshop::writeDownloads($ids)], ['count' => count($ids)]);
        });
        $this->log($server, 'downloads', ['count' => count($ids)]);

        return new JsonResponse(['done' => true]);
    }

    /** The newest state of everything whose origin is known. */
    public function news(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'addons', ...self::READ);
        $all = [];
        foreach (array_slice(array_filter(Keep::of($server)->data['from'] ?? [], fn (array $one): bool => isset($one['repo'])), 0, 20, true) as $name => $from) {
            try {
                $all[$name] = Release::newest($from);
            } catch (Refused $problem) {
                // One that is gone does not hide the others; when GitHub itself refuses, nothing more is asked.
                throw_if($problem->getMessage() !== 'no_release', $problem);
            }
        }

        return new JsonResponse(['newest' => (object) $all]);
    }

    /** ULib with ULX, or DarkRP with the addon its settings belong into, from the projects of their makers. */
    public function program(Request $request, Server $server): JsonResponse
    {
        $sent = $this->power($request, $server, self::FETCH, ['what' => ['required', 'in:ulx,darkrp'], 'use' => ['nullable', 'boolean']]);
        $place = Place::of($server);
        $source = fn (string $name): array => ['as' => $name] + Release::source(Release::READY[$name]);
        if ($sent['what'] === 'ulx') {
            // Two of them at once would load everything twice.
            throw_if($place->has('ulx') === 'workshop' || $place->has('ulib') === 'workshop', new Refused('in_workshop'));

            return $this->fetch($request, $server, 'install', [$source('ulib'), $source('ulx')], 'ULib, ULX', $sent['restart']);
        }
        $use = (bool) ($sent['use'] ?? false);
        throw_if($use && ! $place->start->open('gamemode', $request->user()), new Refused('egg', 422, ['name' => 'gamemode']));
        // Its settings are what people wrote themselves: once there it is not touched again.
        $own = Addons::on($place, 'darkrpmodification') === null ? [$source('darkrpmodification')] : [];

        return $this->fetch($request, $server, 'install', [$source('darkrp'), ...$own], 'DarkRP', $sent['restart'], $use ? ['mode' => 'darkrp'] : []);
    }

    public function find(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'addons', ...self::FETCH);
        [$repo, $tag] = Release::address((string) $request->validate(['address' => ['required', 'string', 'max:300']])['address']) ?? throw new Refused('address', 422);
        $release = Release::find($repo, $tag);

        return new JsonResponse(['repo' => $repo, 'tag' => $release['tag'], 'assets' => array_map(fn (array $one): array => ['name' => $one['name'], 'size' => $one['size'], 'sum' => $one['sum'] !== null], $release['assets'])]);
    }

    /** From an uploaded archive, from a file of a release, or the source of a project when it has none. */
    public function install(Request $request, Server $server): JsonResponse
    {
        $sent = $this->power($request, $server, self::FETCH, ['address' => ['required_without:file', 'nullable', 'string', 'max:300'], 'asset' => ['nullable', 'string', 'max:160'], 'file' => ['nullable', 'string', 'max:200']]);
        $place = Place::of($server);
        if (($sent['file'] ?? null) !== null) {
            $size = preg_match(self::FILE, $sent['file']) === 1 ? $place->files->size(ServerFiles::ARRIVALS.'/'.$sent['file']) : null;
            throw_if($size === null, new Refused('arrival_gone', 404));

            return $this->fetch($request, $server, 'addon', [['arrival' => $sent['file'], 'name' => $sent['file'], 'size' => $size]], $sent['file'], $sent['restart']);
        }
        [$repo, $tag] = Release::address((string) $sent['address']) ?? throw new Refused('address', 422);
        if (($sent['asset'] ?? null) === null) {
            $source = Release::source($repo, $tag);
        } else {
            $release = Release::find($repo, $tag);
            $source = (array_find($release['assets'], fn (array $one): bool => $one['name'] === $sent['asset']) ?? throw new Refused('no_release', 404)) + ['repo' => $repo, 'tag' => $release['tag'], 'said' => basename($repo)];
        }

        return $this->fetch($request, $server, 'addon', [$source], basename($repo), $sent['restart']);
    }

    /** On or off: the folder moves, nothing in it changes. */
    public function turn(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', ...self::WRITE);
        $sent = $request->validate(['name' => ['required', 'string', 'max:100'], 'on' => ['required', 'boolean']]);
        $on = (bool) $sent['on'];
        $this->move($request, $place, $sent['name'], $on ? 'turn_on' : 'turn_off', fn (bool $now, string $folder): ?string => $now === $on ? null : Addons::path($sent['name'], $on));

        return new JsonResponse(['done' => true]);
    }

    public function delete(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'addons', 'file.delete', ...self::WRITE);
        $name = (string) $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        $this->move($request, $place, $name, 'delete', fn (bool $now, string $folder): string => "$folder/old/$name");

        return new JsonResponse(['done' => true]);
    }

    /** @param \Closure(bool, string): ?string $to */
    private function move(Request $request, Place $place, string $name, string $kind, \Closure $to): void
    {
        $this->alone($place->server, function () use ($request, $place, $name, $kind, $to): void {
            $now = Addons::on($place, $name) ?? throw new Refused('gone', 404);
            $folder = Changes::folder();
            $path = $to($now, $folder);
            throw_if($path !== null && $place->files->has($path), new Refused('both'));
            $path !== null && Changes::apply($place, $request->user(), $kind, 'addons', [[['from' => Addons::path($name, $now), 'to' => $path]]], [], ['name' => $name], $folder);
        });
        $this->log($place->server, $kind, ['name' => $name]);
    }

    /** Files go from the browser straight to the node, as in the file manager of the panel: with an address that is good for a quarter of an hour. */
    public function upload(Request $request, Server $server, NodeJwt $jwt): JsonResponse
    {
        $area = $request->user()->can('ext.garrysmod.addons', $server) ? 'addons' : 'maps';
        $place = $this->may($request, $server, $area, ...self::WRITE);
        $place->files->folder(ServerFiles::ARRIVALS);
        $user = $request->user();
        $token = $jwt->issue($server->node, JwtScope::FileUpload, identifiedBy: $user->id.$server->uuid, expiresAt: CarbonImmutable::now()->addMinutes(15), user: $user, claims: ['server_uuid' => $server->uuid])->toString();

        return new JsonResponse(['url' => $server->node->getConnectionAddress().'/upload/file?token='.$token, 'folder' => ServerFiles::ARRIVALS, 'most' => min((int) $server->node->upload_size, max(1, (int) (new ExtensionSettings('garrysmod')->get('largest') ?? 300)))]);
    }

    public function forget(Request $request, Server $server): JsonResponse
    {
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:200']])['file'];
        $place = $this->may($request, $server, str_ends_with(strtolower($file), '.bsp') ? 'maps' : 'addons', 'file.delete', ...self::READ);
        throw_unless(preg_match(self::ANY, $file) === 1 && $place->files->size(ServerFiles::ARRIVALS."/$file") !== null, new Refused('arrival_gone', 404));
        $this->alone($server, fn () => $place->files->remove(ServerFiles::ARRIVALS."/$file"));

        return new JsonResponse(['done' => true]);
    }

    /** What may be sent, after the rights: with "restart" the game is stopped and started, which needs rights of its own. */
    private function power(Request $request, Server $server, array $files, array $rules): array
    {
        $this->may($request, $server, 'addons', ...$files);
        $sent = $request->validate($rules + ['restart' => ['nullable', 'boolean']]);
        $sent['restart'] = (bool) ($sent['restart'] ?? false);
        foreach ($sent['restart'] ? self::POWER : [] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }

        return $sent;
    }

    /** @param list<array<string, mixed>> $sources @param array<string, mixed> $more */
    private function fetch(Request $request, Server $server, string $kind, array $sources, string $name, bool $restart, array $more = []): JsonResponse
    {
        // Without a new start the files are put there while it runs, and the game reads them the next time it comes up.
        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), $kind, $more + ['steps' => ['fetch', 'send', 'unpack', 'warn', 'stop', 'place', 'start'], 'area' => 'addons', 'rights' => ['ext.garrysmod.addons', ...self::FETCH, ...($restart ? self::POWER : [])], 'restart' => $restart, 'live' => ! $restart, 'sources' => $sources,
            'about' => ['name' => $name, 'tag' => count($sources) === 1 ? $sources[0]['tag'] ?? '' : '']])->shown()]);
    }
}
