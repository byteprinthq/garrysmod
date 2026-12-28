<?php

declare(strict_types=1);

namespace GarrysMod;

/** Names of maps and game modes, and where maps lie. */
final class Maps
{
    public const string NAME = '/^[a-z0-9_][a-z0-9_.-]{0,63}$/iD';

    public const string MODE = '/^[a-z0-9_][a-z0-9_-]{0,63}$/iD';

    /** They come with the game: nobody deletes them here. */
    public const array STOCK = ['gm_construct', 'gm_flatgrass'];

    /** @return list<array{name: string, from: ?string, kind: string, size: ?int}> */
    public static function all(Place $place): array
    {
        $all = [];
        $take = function (array $in, ?string $from, string $kind) use (&$all): void {
            foreach ($in as $file) {
                if (! $file['folder'] && preg_match('/^([a-z0-9_][a-z0-9_.-]{0,63})\.bsp$/iD', $file['name'], $part) === 1) {
                    $all[$part[1]] ??= ['name' => $part[1], 'from' => $from, 'kind' => in_array($part[1], self::STOCK, true) ? 'stock' : $kind, 'size' => $file['size']];
                }
            }
        };
        $take($place->files->in(Place::MAPS), null, 'own');
        foreach (array_slice(array_filter($place->files->in(Place::ADDONS), fn (array $one): bool => $one['folder']), 0, 200) as $addon => $one) {
            $take($place->files->in(Place::ADDONS."/$addon/maps"), (string) $addon, 'addon');
        }
        // What was found in the Workshop files of the server when somebody had them looked through.
        foreach (Workshop::found($place) as $id => $look) {
            foreach ($look['maps'] as $name) {
                $all[$name] ??= ['name' => $name, 'from' => (string) $id, 'kind' => 'workshop', 'size' => null];
            }
        }
        ksort($all, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($all);
    }
}
