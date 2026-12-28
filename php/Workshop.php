<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Cache;

/** Addons of the Workshop on a server: the list of single ones, the list players have to load, and what is really in them. */
final class Workshop
{
    private const string MARK = '-- gmod-panel: 1';

    /** Folders whose files players must have. Lua goes to them by itself. */
    private const string CONTENT = '~^(?:gamemodes/[^/]+/content/)?(?:materials|models|sound|particles|maps|resource)/~i';

    /** The number of a Workshop entry, from itself or from its address. */
    public static function number(string $typed): ?string
    {
        $typed = trim($typed);

        return preg_match('/^[1-9]\d{5,19}$/D', $typed) === 1 ? $typed
            : (preg_match('~^https://steamcommunity\.com/(?:sharedfiles|workshop)/filedetails/?\?(?:[^#]*&)?id=([1-9]\d{5,19})(?:[&#].*)?$~iD', $typed, $part) === 1 ? $part[1] : null);
    }

    /** cfg/srcds_workshop_ids.txt. @return list<string>|null null: somebody wrote it in a way nobody here understands */
    public static function singles(?string $text): ?array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }
        $nodes = Kv::read($text);
        if ($nodes === null || count($nodes) !== 1 || $nodes[0]['value'] !== null) {
            return null;
        }
        $all = [];
        foreach ($nodes[0]['in'] as $one) {
            $id = Kv::find($one['in'], ['wsid'])['value'] ?? null;
            if ($id === null || preg_match('/^\d{1,20}$/D', $id) !== 1) {
                return null;
            }
            $all[] = $id;
        }

        return array_values(array_unique($all));
    }

    /** @param list<string> $ids */
    public static function writeSingles(array $ids): string
    {
        return "\"my_workshop_addons\"\n{\n".implode('', array_map(fn (int $at, string $id): string => "\t\"".($at + 1)."\"\t{ \"wsid\" \"$id\" }\n", array_keys($ids), $ids))."}\n";
    }

    /** @return list<string>|null null: the file is not ours */
    public static function downloads(?string $text): ?array
    {
        return $text === null ? [] : (str_contains($text, self::MARK) ? self::named($text) : null);
    }

    /** Every number a Lua file hands to resource.AddWorkshop, remarks left out. @return list<string> */
    public static function named(string $text): array
    {
        $text = (string) preg_replace('~--\[\[.*?\]\]|--[^\n]*|/\*.*?\*/|//[^\n]*~s', '', $text);
        preg_match_all('/resource\s*\.\s*AddWorkshop\s*\(?\s*["\']?(\d{6,20})["\']?/', $text, $found);

        return array_values(array_unique($found[1]));
    }

    /** @param list<string> $ids only figures */
    public static function writeDownloads(array $ids): string
    {
        return "-- What players download from the Workshop before they come in. Written by the page \"Garry's Mod\" of the panel.\n-- It is written anew whenever the list is saved there, so put lines of your own into another file.\n".self::MARK."\n\n"
            .implode('', array_map(fn (string $id): string => "resource.AddWorkshop(\"$id\")\n", $ids));
    }

    /**
     * What the head of a .gma names: the files of the addon.
     *
     * @return array{content: bool, maps: list<string>, whole: bool}|null null: this is none. Not whole: the list went on after the head.
     */
    public static function gma(string $head): ?array
    {
        if (! str_starts_with($head, 'GMAD') || strlen($head) < 22) {
            return null;
        }
        $at = 5 + 16;
        $word = function () use ($head, &$at): ?string {
            $end = strpos($head, "\0", $at);
            if ($end === false) {
                return null;
            }
            $word = substr($head, $at, $end - $at);
            $at = $end + 1;

            return $word;
        };
        $cut = ['content' => false, 'maps' => [], 'whole' => false];
        if (ord($head[4]) > 1) {
            do {
                $needs = $word();
            } while ($needs !== null && $needs !== '');
        }
        if ($word() === null || $word() === null || $word() === null) {
            return $cut;
        }
        $at += 4;
        $found = $cut;
        while (strlen($head) >= $at + 4) {
            if (unpack('V', $head, $at)[1] === 0) {
                return ['whole' => true] + $found;
            }
            $at += 4;
            $file = $word();
            if ($file === null) {
                break;
            }
            $at += 12;
            $found['content'] = $found['content'] || preg_match(self::CONTENT, $file) === 1;
            preg_match('~^maps/([a-z0-9_][a-z0-9_.-]{0,63})\.bsp$~iD', $file, $part) === 1 && count($found['maps']) < 100 && $found['maps'][] = $part[1];
        }

        return $found;
    }

    /** The file of an addon after the server loaded it. Old and new versions of the game keep it in different places. */
    private static function file(ServerFiles $files, string $id): ?string
    {
        foreach (["steam_cache/content/4000/$id", Place::GAME."/cache/srcds/$id"] as $folder) {
            foreach ($files->in($folder) as $one) {
                if (! $one['folder'] && str_ends_with(strtolower($one['name']), '.gma')) {
                    return "$folder/$one[name]";
                }
            }
        }

        return $files->has(Place::GAME."/cache/srcds/$id.gma") ? Place::GAME."/cache/srcds/$id.gma" : null;
    }

    /** What was found before. @return array<string, array{content: ?bool, maps: list<string>, mark: string}> */
    public static function found(Place $place): array
    {
        return Cache::get('garrysmod:gma:'.$place->server->id) ?? [];
    }

    /** Reads the heads of these addons, for some seconds; what is left is said. @param list<string> $ids @return array{found: array<string, array<string, mixed>>, left: int} */
    public static function look(Place $place, array $ids, int $seconds = 20): array
    {
        $until = microtime(true) + $seconds;
        $all = self::found($place);
        $left = 0;
        foreach ($ids as $id) {
            if (microtime(true) > $until) {
                $left++;

                continue;
            }
            $path = self::file($place->files, $id);
            $entry = $path === null ? null : $place->files->in(ServerFiles::above($path))[basename($path)];
            $mark = $entry === null ? '' : "$entry[size] $entry[changed]";
            if (($all[$id]['mark'] ?? null) === $mark) {
                continue;
            }
            $gma = $path === null ? null : self::gma((string) $place->files->head($path, 400_000));
            // A list that went on and showed nothing yet proves nothing.
            $all[$id] = ['content' => $gma === null || (! $gma['content'] && ! $gma['whole']) ? null : $gma['content'], 'maps' => $gma['maps'] ?? [], 'mark' => $mark];
        }
        Cache::put('garrysmod:gma:'.$place->server->id, array_slice($all, -1000, null, true), 30 * 86_400);

        return ['found' => $all, 'left' => $left];
    }

    /** @param list<string> $folders names in the folder of an addon */
    public static function carries(array $folders): bool
    {
        return array_any($folders, fn (string $one): bool => in_array(strtolower($one), ['materials', 'models', 'sound', 'particles', 'maps', 'resource'], true));
    }
}
