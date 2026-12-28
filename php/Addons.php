<?php

declare(strict_types=1);

namespace GarrysMod;

/** Addons as folders. What is switched off lies in the folder "addons_off" beside them, where the game does not look. */
final class Addons
{
    private const string NAME = '/^(?!\.{1,2}$)[^\/\\\\\x00-\x1f\x7f]{1,100}$/Du';

    /** @return list<array<string, mixed>> */
    public static function all(Place $place): array
    {
        $from = Keep::of($place->server)->data['from'] ?? [];
        $all = [];
        foreach ([Place::OFF => false, Place::ADDONS => true] as $folder => $on) {
            foreach (array_slice($place->files->in($folder), 0, 300, true) as $one) {
                if ($one['folder'] && preg_match(self::NAME, $one['name']) === 1) {
                    $in = $place->files->in("$folder/$one[name]");
                    $folders = array_map(strval(...), array_keys(array_filter($in, fn (array $file): bool => $file['folder'])));
                    $all[] = ['name' => $one['name'], 'on' => $on, 'content' => Workshop::carries($folders), 'mode' => in_array('gamemodes', $folders, true), 'big' => preg_match('/\p{Lu}/u', $one['name']) === 1,
                        // Without any of the folders the game knows there is one folder too many around it.
                        'whole' => array_intersect(array_map(strtolower(...), $folders), ['lua', 'materials', 'models', 'sound', 'gamemodes', 'maps', 'particles', 'resource', 'scenes', 'scripts', 'data_static']) !== [], 'from' => $from[$one['name']] ?? null];
                }
            }
        }
        usort($all, fn (array $one, array $two): int => strnatcasecmp($one['name'], $two['name']));

        return $all;
    }

    public static function path(string $name, bool $on): string
    {
        return ($on ? Place::ADDONS : Place::OFF)."/$name";
    }

    /** Where it lies now; null: there is none of that name. */
    public static function on(Place $place, string $name): ?bool
    {
        throw_unless(preg_match(self::NAME, $name) === 1, new Refused('value', 422));
        $there = fn (string $folder): bool => $place->files->in($folder)[$name]['folder'] ?? false;

        return $there(Place::ADDONS) ? true : ($there(Place::OFF) ? false : null);
    }

    /** What other files on the server already hand to players: the egg writes one, and people have their own. @return list<string> */
    public static function others(Place $place): array
    {
        $folder = dirname(Place::DOWNLOADS);
        $all = [];
        $files = array_filter($place->files->in($folder), fn (array $one): bool => ! $one['folder'] && $one['size'] < 200_000 && str_ends_with(strtolower($one['name']), '.lua') && $one['name'] !== basename(Place::DOWNLOADS));
        foreach (array_slice($files, 0, 12) as $one) {
            $all = [...$all, ...Workshop::named((string) $place->files->text("$folder/$one[name]"))];
        }

        return array_values(array_unique($all));
    }
}
