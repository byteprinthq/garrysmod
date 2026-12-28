<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/**
 * Every change to files goes through here: the file as it was is put aside first, folders are moved and never overwritten, and the way back is the
 * same thing the other way round.
 */
final class Changes
{
    /** Copies of whole programs are large, so only the last few are kept. */
    private const int BIG = 3;

    public static function folder(): string
    {
        return ServerFiles::OURS.'/before/'.gmdate('Ymd-His').'-'.Str::lower(Str::random(6));
    }

    /**
     * Text files. Null as the new text: the file goes.
     *
     * @param  array<string, ?string>  $texts  path => new text
     * @param  array<string, mixed>  $about
     */
    public static function write(Place $place, ?User $user, string $kind, string $area, array $texts, array $about = []): ?Change
    {
        return self::apply($place, $user, $kind, $area, [], $texts, $about, self::folder());
    }

    /**
     * @param  list<list<array{from: string, to: string}>>  $moves  each list is done before the next begins
     * @param  array<string, ?string>  $texts
     * @param  array<string, mixed>  $about
     */
    public static function apply(Place $place, ?User $user, string $kind, string $area, array $moves, array $texts, array $about, string $folder, bool $off = false, bool $big = false): ?Change
    {
        $files = $place->files;
        // The step before was cut off in the middle: what it began is carried on with.
        $change = Change::query()->where(['server_id' => $place->server->id, 'folder' => $folder, 'kind' => $kind, 'done' => false])->first();
        if ($change === null) {
            $before = [];
            foreach ($texts as $path => $new) {
                $old = $files->text($path);
                if ($old !== $new) {
                    $before[$path] = ['old' => $old, 'new' => $new];
                }
            }
            // A link is not read, so what it leads to would be written over without a copy.
            throw_if(array_any(array_keys($before), $files->linked(...)), new Refused('link'));
            $moves = array_values(array_filter($moves));
            if ($before === [] && $moves === []) {
                return null;
            }
            $change = Change::query()->create(['server_id' => $place->server->id, 'user_id' => $user?->id, 'kind' => $kind, 'area' => $area, 'folder' => $folder,
                'data' => ['about' => $about, 'moves' => $moves, 'texts' => array_map(fn (array $one): array => ['had' => $one['old'] !== null, 'was' => $one['old'] === null ? null : hash('sha256', $one['old']), 'sum' => $one['new'] === null ? null : hash('sha256', $one['new'])], $before), 'off' => $off, 'big' => $big]]);
        } else {
            $before = array_map(fn (string $path): array => ['old' => $files->text($path), 'new' => $texts[$path] ?? null], array_combine($all = array_keys($change->data['texts']), $all));
        }
        try {
            // The copy comes first: on a full disk it fails here, and the file that counts is still whole.
            foreach ($before as $path => $one) {
                $was = $change->data['texts'][$path]['was'];
                if ($was !== null && (! $files->has("$folder/$change->id/$path") || hash('sha256', (string) $files->text("$folder/$change->id/$path")) !== $was)) {
                    throw_unless(hash('sha256', (string) $one['old']) === $was, new Refused('copy_failed'));
                    $files->folder(ServerFiles::above("$folder/$change->id/$path"));
                    $files->write("$folder/$change->id/$path", (string) $one['old']);
                }
            }
            foreach ($change->data['moves'] as $some) {
                $files->fresh();
                $left = array_values(array_filter($some, fn (array $one): bool => $files->has($one['from']) && ! $files->has($one['to'])));
                foreach ($left as $one) {
                    ServerFiles::above($one['to']) !== '' && $files->folder(ServerFiles::above($one['to']));
                }
                $left === [] || $files->move($left);
                $files->fresh();
                throw_unless(array_all($some, fn (array $one): bool => $files->has($one['to']) && ! $files->has($one['from'])), new Refused('move'));
            }
            foreach ($before as $path => $one) {
                self::put($files, $path, $one['new']);
            }
        } catch (Throwable $problem) {
            // The node may refuse the way back too. Then the only copy lies in our folder, and the change stays known until it is back.
            throw_unless(self::rollback($files, $change), new Refused('half', 502));
            throw $problem;
        }
        $change->done = true;
        $change->save();
        rescue(fn () => self::clear($place), report: false);

        return $change;
    }

    private static function put(ServerFiles $files, string $path, ?string $new): void
    {
        if ($new === null) {
            $files->has($path) && $files->remove($path);

            return;
        }
        ServerFiles::above($path) !== '' && $files->folder(ServerFiles::above($path));
        $files->write($path, $new);
    }

    /**
     * Everything as it was before the change, which is then forgotten. False: the node did not let it happen.
     *
     * @param  bool  $later  somebody may have written the file since: then it stays theirs
     */
    private static function rollback(ServerFiles $files, Change $change, bool $later = false): bool
    {
        try {
            foreach (array_reverse($change->data['moves']) as $some) {
                $files->fresh();
                $back = array_values(array_filter(array_map(fn (array $one): array => ['from' => $one['to'], 'to' => $one['from']], $some), fn (array $one): bool => $files->has($one['from']) && ! $files->has($one['to'])));
                if ($back !== []) {
                    $files->move($back);
                    $files->fresh();
                    throw_unless(array_all($back, fn (array $one): bool => $files->has($one['to'])), new Refused('move'));
                }
            }
            $files->fresh();
            foreach ($change->data['texts'] as $path => $one) {
                $old = $one['had'] ? $files->text("$change->folder/$change->id/$path") : null;
                // Without a whole copy the change never came as far as the file itself.
                if ($one['had'] && ($old === null || hash('sha256', $old) !== $one['was'])) {
                    continue;
                }
                $now = $files->text($path);
                if ($now !== $old && (! $later || in_array($now, [null, ''], true) || hash('sha256', $now) === $one['sum'])) {
                    self::put($files, $path, $old);
                }
            }
        } catch (Throwable) {
            return false;
        }
        rescue(fn () => $files->has("$change->folder/$change->id") && $files->remove("$change->folder/$change->id"), report: false);
        $change->delete();

        return true;
    }

    /** A change that broke off in the middle, and whose way back did too, is put back before anything else happens. */
    public static function mend(Server $server): void
    {
        foreach (Change::query()->where(['server_id' => $server->id, 'done' => false])->orderByDesc('id')->get() as $one) {
            throw_unless(self::rollback(new ServerFiles($server), $one, true), new Refused('half', 502));
        }
    }

    /** Takes a change back. This is a change of its own, so it can be taken back too. */
    public static function undo(Place $place, ?User $user, Change $change): ?Change
    {
        throw_if($change->undone || ! $change->done, new Refused('gone', 404));
        $newer = Change::query()->where('server_id', $change->server_id)->where('id', '>', $change->id)->where(['undone' => false, 'done' => true])->get();
        throw_if($newer->contains(fn (Change $one): bool => $one->meets($change)), new Refused('newer'));
        $texts = [];
        foreach ($change->data['texts'] as $path => $one) {
            $now = $place->files->text($path);
            throw_unless(($now === null ? null : hash('sha256', $now)) === $one['sum'], new Refused('changed'));
            $texts[$path] = $one['had'] ? $place->files->text("$change->folder/$change->id/$path") ?? throw new Refused('copy_gone') : null;
        }
        $moves = array_map(fn (array $some): array => array_map(fn (array $one): array => ['from' => $one['to'], 'to' => $one['from']], $some), array_reverse($change->data['moves']));
        foreach ($moves[0] ?? [] as $one) {
            throw_unless($place->files->has($one['from']), new Refused('changed'));
        }
        $made = self::apply($place, $user, 'back', $change->area, $moves, $texts, ['of' => $change->kind] + $change->data['about'], $change->folder, $change->data['off'], $change->data['big']);
        $change->undone = true;
        $change->save();
        if ($made !== null) {
            $from = $change->data['about']['from'] ?? [];
            foreach ($from as $one) {
                Keep::from($place->server, $one['what'], $one['before']);
            }
            $from === [] || $made->update(['data' => ['about' => ['from' => array_map(fn (array $one): array => ['what' => $one['what'], 'before' => $one['now'], 'now' => $one['before']], $from)] + $made->data['about']] + $made->data]);
        }

        return $made;
    }

    /** The oldest go, together with what was put aside for them. */
    private static function clear(Place $place): void
    {
        $most = max(3, (int) (new ExtensionSettings('garrysmod')->get('copies') ?? 20));
        $all = Change::query()->where('server_id', $place->server->id)->where('done', true)->orderByDesc('id')->get();
        $old = $all->slice($most)->merge($all->filter(fn (Change $one): bool => $one->data['big'])->slice(self::BIG))->unique('id');
        foreach ($old as $one) {
            // A way back and the change it took back share a folder.
            $shared = $all->contains(fn (Change $other): bool => $other->folder === $one->folder && ! $old->contains('id', $other->id));
            $gone = $shared ? "$one->folder/$one->id" : $one->folder;
            $place->files->has($gone) && $place->files->remove($gone);
            $one->delete();
        }
    }
}
