<?php

declare(strict_types=1);

namespace GarrysMod;

/** The admins of ULib. Read from its files and its table; changed only by its own commands, so that it always knows what holds. */
final class Ulib
{
    public const string USERS = Place::GAME.'/data/ulib/users.txt';

    public const string GROUPS = Place::GAME.'/data/ulib/groups.txt';

    /** Names for the console: what clean() would change is no name. */
    public static function name(string $typed, string $why): string
    {
        $name = trim($typed);

        return $name !== '' && Game::clean($name, 60) === $name ? $name : throw new Refused($why, 422, ['name' => mb_substr($name, 0, 60)]);
    }

    /**
     * ULib's own notation goes line by line: one word is an entry of a list or the name of the block that follows, two are a value.
     *
     * @return array<string|int, mixed>|null null: a bracket is missing or a line has too much in it
     */
    public static function read(string $text): ?array
    {
        $stack = [];
        $now = [];
        foreach (preg_split('/\r?\n/', (string) preg_replace('/^\x{FEFF}/u', '', mb_scrub($text))) ?: [] as $line) {
            // Remarks stand only in front of everything.
            if ($stack === [] && $now === [] && str_starts_with(ltrim($line), '/')) {
                continue;
            }
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|([^\s"]+)/u', $line, $found, PREG_SET_ORDER);
            $words = array_map(fn (array $one): string => isset($one[2]) ? $one[2] : stripcslashes($one[1]), $found);
            if (count($words) > 2 || count($stack) > 20) {
                return null;
            }
            if ($words === ['{']) {
                $stack[] = $now;
                $now = [];
            } elseif ($words === ['}']) {
                $above = array_pop($stack);
                if ($above === null) {
                    return null;
                }
                $last = array_key_last($above);
                if (is_int($last) && is_string($above[$last])) {
                    $name = $above[$last];
                    unset($above[$last]);
                    $above[$name] = $now;
                } else {
                    $above[] = $now;
                }
                $now = $above;
            } elseif (count($words) === 1) {
                $now[] = $words[0];
            } elseif (count($words) === 2) {
                $now[$words[0]] = $words[1];
            }
        }

        return $stack === [] ? $now : null;
    }

    /** A list of rights: some stand alone, some have a condition behind them. @return list<string> */
    private static function rights(mixed $all): array
    {
        $names = [];
        foreach (is_array($all) ? $all : [] as $key => $value) {
            $name = is_string($key) ? $key : $value;
            is_string($name) && $names[] = mb_substr($name, 0, 120);
        }
        sort($names);

        return $names;
    }

    /** @return list<array{name: string, inherit: ?string, target: ?string, allow: list<string>}>|null */
    public static function groups(?string $text): ?array
    {
        $all = self::read((string) $text);
        $groups = [];
        foreach ($all ?? [] as $name => $one) {
            is_array($one) && $groups[] = ['name' => (string) $name, 'inherit' => is_string($one['inherit_from'] ?? null) ? $one['inherit_from'] : null, 'target' => is_string($one['can_target'] ?? null) ? $one['can_target'] : null, 'allow' => self::rights($one['allow'] ?? [])];
        }

        return $all === null ? null : $groups;
    }

    /** @param list<array<string, mixed>>|null $rows the table of newer versions; older ones have only the file @return list<array<string, mixed>>|null */
    public static function people(?array $rows, ?string $text): ?array
    {
        $all = [];
        if ($rows === null) {
            $found = self::read((string) $text);
            if ($found === null) {
                return null;
            }
            foreach ($found as $id => $one) {
                is_array($one) && $rows[] = ['steamid' => (string) $id, 'name' => $one['name'] ?? '', 'usergroup' => $one['group'] ?? 'user', 'allow' => $one['allow'] ?? [], 'deny' => $one['deny'] ?? []];
            }
        }
        $list = fn (mixed $value): array => self::rights(is_string($value) ? json_decode($value, true, 8) : $value);
        foreach ($rows ?? [] as $row) {
            $long = SteamId::long((string) $row['steamid']);
            $all[] = ['id' => mb_substr((string) $row['steamid'], 0, 60), 'steam' => $long, 'name' => is_string($row['name'] ?? null) ? mb_substr(mb_scrub($row['name']), 0, 128) : '', 'group' => is_string($row['usergroup'] ?? null) ? mb_scrub($row['usergroup']) : 'user', 'allow' => $list($row['allow'] ?? null), 'deny' => $list($row['deny'] ?? null)];
        }
        usort($all, fn (array $one, array $two): int => [$one['group'], mb_strtolower($one['name'])] <=> [$two['group'], mb_strtolower($two['name'])]);

        return $all;
    }
}
