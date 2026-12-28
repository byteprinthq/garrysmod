<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use Throwable;

/** Reads two tables of ULib out of sv.db. The file comes from the server, so it is only read, as a copy, and nothing in it is believed. */
final class Db
{
    private const int LARGEST = 64 * 1_048_576;

    private const array TABLES = ['ulib_users' => ['steamid', 'name', 'usergroup', 'allow', 'deny'], 'ulib_bans' => ['steamid', 'time', 'unban', 'reason', 'name', 'admin']];

    /** @return array{ulib_users: ?list<array<string, mixed>>, ulib_bans: ?list<array<string, mixed>>} null: there is no such table */
    public static function read(Place $place, bool $new = false): array
    {
        $entry = $place->files->in(Place::GAME)['sv.db'] ?? null;
        $none = ['ulib_users' => null, 'ulib_bans' => null];
        if ($entry === null || $entry['folder'] || $entry['size'] < 512) {
            return $none;
        }
        throw_if($entry['size'] > self::LARGEST, new Refused('db_big'));
        $key = 'garrysmod:db:'.$place->server->id;
        $mark = "$entry[size] $entry[changed]";
        $known = $new ? null : Cache::get($key);
        if (is_array($known) && $known['mark'] === $mark) {
            return $known['rows'];
        }
        File::ensureDirectoryExists(storage_path('app/garrysmod'));
        $path = storage_path('app/garrysmod/'.Str::random(20).'.bin');
        $to = fopen($path, 'wb');
        try {
            $got = 0;
            $place->files->pour(Place::DB, function (string $piece) use ($to, &$got): void {
                throw_if(($got += strlen($piece)) > self::LARGEST, new Refused('db_big'));
                fwrite($to, $piece);
            }, 25);
            fclose($to);
            $rows = self::rows($path) + $none;
        } finally {
            is_resource($to) && fclose($to);
            File::delete($path);
        }
        Cache::put($key, ['mark' => $mark, 'rows' => $rows], 600);

        return $rows;
    }

    /** @return array<string, ?list<array<string, mixed>>> */
    public static function rows(string $path): array
    {
        $all = [];
        try {
            $db = new PDO("sqlite:$path", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]);
            foreach (['trusted_schema = OFF', 'query_only = ON', 'cell_size_check = ON'] as $safe) {
                $db->exec("PRAGMA $safe");
            }
            foreach (self::TABLES as $table => $columns) {
                $made = $db->prepare("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?");
                $made->execute([$table]);
                $sql = $made->fetchColumn();
                // A view or a virtual table under this name could do more than hold rows.
                if (! is_string($sql) || preg_match('/^\s*CREATE\s+TABLE\b/i', $sql) !== 1) {
                    $all[$table] = null;

                    continue;
                }
                $there = array_column($db->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                $want = array_values(array_intersect($columns, $there));
                throw_unless(in_array('steamid', $want, true), new Refused('db'));
                $all[$table] = $db->query('SELECT '.implode(', ', array_map(fn (string $one): string => "substr(\"$one\", 1, 4000) AS \"$one\"", $want))." FROM $table LIMIT 5000")->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Refused $problem) {
            throw $problem;
        } catch (Throwable) {
            throw new Refused('db');
        }

        return $all;
    }
}
