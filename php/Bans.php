<?php

declare(strict_types=1);

namespace GarrysMod;

/**
 * Who may not come in. With ULX the bans are its own, with names, reasons and an end; without it the game keeps a bare list, and only those for ever
 * outlive a restart, in cfg/banned_user.cfg.
 */
final class Bans
{
    /** The answer to "listid". @param list<string> $lines @return list<array<string, mixed>>|null null: no answer */
    public static function listed(array $lines): ?array
    {
        $from = array_find_key(array_reverse($lines, true), fn (string $line): bool => preg_match('/^\s*ID filter list\s*:/i', $line) === 1);
        if ($from === null) {
            return null;
        }
        $all = [];
        foreach (array_slice($lines, $from + 1) as $line) {
            if (preg_match('/^\s*\d+\s+(STEAM_\d:\d:\d+|\[U:1:\d+\])\s*:\s*(permanent|([\d.]+)\s*min)/i', $line, $part) === 1 && ($long = SteamId::long($part[1])) !== null) {
                $all[$long] = self::one($long, isset($part[3]) ? time() + (int) round(60 * (float) $part[3]) : null);
            }
        }

        return array_values($all);
    }

    /** @return list<array<string, mixed>> */
    public static function written(?string $text): array
    {
        preg_match_all('/^\s*banid\s+(\d+(?:\.\d+)?)\s+"?(STEAM_\d:\d:\d+|\[U:1:\d+\])"?/mi', (string) $text, $found, PREG_SET_ORDER);
        $all = [];
        foreach ($found as [, $minutes, $id]) {
            $long = SteamId::long($id);
            $long === null || (float) $minutes > 0 || $all[$long] = self::one($long, null);
        }

        return array_values($all);
    }

    /** @param list<array<string, mixed>> $rows of the table ulib_bans @return list<array<string, mixed>> */
    public static function ulib(array $rows): array
    {
        $text = fn (mixed $value): ?string => is_string($value) && $value !== '' && $value !== 'NULL' ? mb_substr(mb_scrub($value), 0, 200) : null;
        $all = [];
        foreach ($rows as $row) {
            $long = SteamId::long((string) $row['steamid']);
            $until = (int) ($row['unban'] ?? 0);
            // One that is over stays in the table until ULib clears up.
            if ($long !== null && ($until === 0 || $until > time())) {
                $all[] = ['name' => $text($row['name'] ?? null), 'reason' => $text($row['reason'] ?? null), 'by' => $text($row['admin'] ?? null), 'at' => (int) ($row['time'] ?? 0) ?: null] + self::one($long, $until ?: null);
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private static function one(string $long, ?int $until): array
    {
        return ['steam' => $long, 'id' => SteamId::game($long), 'name' => null, 'reason' => null, 'by' => null, 'at' => null, 'until' => $until];
    }

    /** Permanent bans in the file, for a server that is off. */
    public static function write(?string $text, string $long, bool $on): string
    {
        $id = SteamId::game($long);
        $lines = array_values(array_filter(preg_split('/\r?\n/', (string) $text) ?: [], fn (string $line): bool => trim($line) !== '' && ! (preg_match('/^\s*banid\s+\S+\s+"?(\S+?)"?\s*$/i', $line, $part) === 1 && SteamId::long($part[1]) === $long)));

        return implode("\n", [...$lines, ...($on ? ["banid 0 $id"] : []), '']);
    }
}
