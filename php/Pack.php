<?php

declare(strict_types=1);

namespace GarrysMod;

use ZipArchive;

/**
 * What is in an archive and what goes where. It is looked through before the node unpacks it into an empty folder of ours; from there only what is an
 * addon, a game mode or a map is moved. Everything else in it is left out and counted.
 */
final class Pack
{
    private const int FILES = 30_000;

    private const int LARGEST = 4_294_967_296;

    /** A folder with one of these in it is an addon. */
    private const array PARTS = ['lua', 'materials', 'models', 'sound', 'gamemodes', 'maps', 'particles', 'resource', 'scenes', 'data_static'];

    public const string NAME = '/^[a-z0-9_][a-z0-9_-]{0,63}$/D';

    /** @return array<string, int> file => size */
    public static function entries(string $path): array
    {
        $all = self::zip($path);
        throw_if($all === [], new Refused('archive'));
        throw_if(array_sum($all) > self::LARGEST || array_sum($all) > 300 * max(1_000_000, (int) filesize($path)), new Refused('bomb'));

        return $all;
    }

    /** @return array<string, int> */
    private static function zip(string $path): array
    {
        $zip = new ZipArchive;
        throw_unless($zip->open($path, ZipArchive::RDONLY) === true, new Refused('archive'));
        $all = [];
        try {
            throw_if($zip->numFiles > self::FILES, new Refused('too_many'));
            for ($i = 0; $i < $zip->numFiles; $i++) {
                // The name as it stands there: that is what the node sees too.
                $entry = $zip->statIndex($i, ZipArchive::FL_ENC_RAW);
                throw_if($entry === false || $entry['encryption_method'] !== ZipArchive::EM_NONE, new Refused('archive'));
                // The node also reads the mode of a file in an archive that says it was made on a Mac.
                $zip->getExternalAttributesIndex($i, $system, $attributes);
                throw_if(in_array($system, [ZipArchive::OPSYS_UNIX, ZipArchive::OPSYS_OS_X], true) && in_array(($attributes >> 16) & 0170000, [0120000, 0060000, 0020000, 0010000], true), new Refused('unsafe'));
                self::add($all, (string) $entry['name'], (int) $entry['size']);
            }
        } finally {
            $zip->close();
        }

        return $all;
    }

    /** @param array<string, int> $all */
    private static function add(array &$all, string $name, int $size): void
    {
        $name = str_starts_with($name, './') ? substr($name, 2) : $name;
        if ($name === '') {
            return;
        }
        $bare = rtrim($name, '/');
        throw_if($bare === '' || strlen($name) > 400 || preg_match('//u', $name) !== 1 || preg_match('/[\x00-\x1f\x7f\\\\:]/', $name) === 1 || array_intersect(explode('/', $bare), ['', '.', '..']) !== [], new Refused('unsafe'));
        if (! str_ends_with($name, '/')) {
            // The same name twice is how one file hides behind another.
            throw_if(isset($all[$name]), new Refused('unsafe'));
            $all[$name] = $size;
        }
    }

    /** The name of a folder as the game likes it: small letters, without what GitHub puts behind it. */
    public static function name(string $said): string
    {
        $name = (string) preg_replace(['/\.zip$/i', '/[-_ ](?:master|main|[0-9a-f]{40}|v?\d+(?:\.\d+)+)$/i', '/[^a-z0-9_-]+/i'], ['', '', '_'], $said);
        $name = strtolower(trim($name, '_-'));

        return preg_match(self::NAME, $name) === 1 ? $name : throw new Refused('layout');
    }

    /**
     * Makers pack in different ways: the folder itself, a folder around it, several beside each other, or the whole way from "garrysmod" on.
     *
     * @param  array<string, int>  $entries
     * @param  string  $said  what it is called when the archive does not say it
     * @param  ?string  $as  the folder it has to have, for what the page offers by itself
     * @return array{put: array<string, string>, names: list<string>, modes: list<string>, count: int, size: int, left: int}
     */
    public static function plan(array $entries, string $said, ?string $as = null): array
    {
        $in = [];
        foreach (array_keys($entries) as $file) {
            $parts = explode('/', (string) $file);
            for ($deep = 0, $base = ''; $deep < min(count($parts), 5); $base .= $parts[$deep].'/', $deep++) {
                $in[$base][$parts[$deep]] = $deep < count($parts) - 1;
            }
        }
        $found = [];
        $walk = function (string $base, int $deep) use (&$walk, &$found, $in): void {
            $here = $in[$base] ?? [];
            $folders = array_map(strval(...), array_keys(array_filter($here)));
            if (($in["{$base}gamemode/"]['init.lua'] ?? null) === false || ($in["{$base}gamemode/"]['cl_init.lua'] ?? null) === false) {
                $found[] = ['mode', $base];
            } elseif (array_intersect(array_map(strtolower(...), $folders), self::PARTS) !== []) {
                $found[] = ['addon', $base];
            } else {
                foreach (array_keys($here) as $name) {
                    $here[$name] === false && preg_match('/^([a-z0-9_][a-z0-9_.-]{0,63})\.(?:bsp|nav)$/iD', (string) $name) === 1 && $found[] = ['map', $base.$name];
                }
                foreach ($deep < 4 ? $folders : [] as $name) {
                    $name === '__MACOSX' || str_starts_with($name, '.') || $walk("$base$name/", $deep + 1);
                }
            }
        };
        $walk('', 0);
        throw_if($found === [] || count($found) > 50, new Refused('layout'));
        $alone = count(array_filter($found, fn (array $one): bool => $one[0] !== 'map')) === 1;
        $put = $names = $modes = [];
        foreach ($found as [$kind, $base]) {
            if ($kind === 'map') {
                $put[$base] = 'maps/'.basename($base);

                continue;
            }
            // A single folder with the number of a state in its name says less than the project does.
            $name = $as ?? self::name($base === '' || ($alone && preg_match('/-[0-9a-f]{40}$/D', rtrim($base, '/')) === 1) ? $said : basename($base));
            if ($kind === 'mode') {
                $texts = array_filter(array_keys($in[$base]), fn (string|int $file): bool => preg_match('/^[a-z0-9_-]+\.txt$/D', (string) $file) === 1 && preg_match('/licen|readme|change/', (string) $file) !== 1);
                $name = in_array("$name.txt", $texts, true) || count($texts) !== 1 ? $name : substr((string) current($texts), 0, -4);
                $modes[] = $name;
            } else {
                $names[] = $name;
            }
            $to = ($kind === 'mode' ? 'gamemodes/' : 'addons/').$name;
            throw_if(in_array($to, $put, true), new Refused('layout'));
            $put[rtrim($base, '/')] = $to;
        }
        $used = array_filter(array_keys($entries), fn (string|int $file): bool => array_any(array_keys($put), fn (string|int $one): bool => $one === '' || str_starts_with("$file/", "$one/")));

        return ['put' => $put, 'names' => $names, 'modes' => $modes, 'count' => count($entries), 'size' => array_sum($entries), 'left' => count($entries) - count($used)];
    }

    /**
     * First what is there goes aside, then the new takes its place.
     *
     * @param  array<string, string>  $put  path on the server where it waits => to, seen from the folder garrysmod
     * @return list<list<array{from: string, to: string}>>
     */
    public static function moves(ServerFiles $files, array $put, string $folder): array
    {
        // An addon that is switched off stays so: the new one goes to the same place.
        $put = array_map(function (string $to) use ($files): string {
            $off = 'addons_off/'.basename($to);

            return str_starts_with($to, 'addons/') && ! $files->has(Place::GAME."/$to") && $files->has(Place::GAME."/$off") ? $off : $to;
        }, $put);
        $old = array_values(array_filter($put, fn (string $to): bool => $files->has(Place::GAME."/$to")));

        return [array_map(fn (string $to): array => ['from' => Place::GAME."/$to", 'to' => "$folder/old/$to"], $old),
            array_map(fn (string|int $from, string $to): array => ['from' => (string) $from, 'to' => Place::GAME."/$to"], array_keys($put), array_values($put))];
    }
}
