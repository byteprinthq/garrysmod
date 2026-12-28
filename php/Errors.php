<?php

declare(strict_types=1);

namespace GarrysMod;

/** Lua errors of the server, put together by who throws them, with a guess in plain words at what they mean. */
final class Errors
{
    /** "[Name] path/file.lua:12: words", where the name is that of the addon or only ERROR. A time may stand in front. */
    private const string LINE = '~^(?:[^\[\]]{0,40}|\[[\d:. /-]{4,30}\]\s*)\[([^\[\]]{1,120}|\[[^\]]{1,60}\][^\[\]]{0,80})\]\s*([\w@./ \-\'()+&]{1,240}\.lua):(\d{1,6}):\s*(.{1,600})$~u';

    private const array WHY = [
        'typing' => '/unexpected symbol|expected near|expected \(to close|unfinished (?:string|long)|malformed number|\'<eof>\'|\'=\' expected|<name> expected/i',
        'missing_file' => '/couldn\'?t include file|module \'[^\']*\' not found|couldn\'?t load module/i',
        'missing_part' => '/attempt to call (?:global|field|method|upvalue|local|a) .*nil|attempt to call a nil value/i',
        'nothing_there' => '/attempt to (?:index|compare|perform arithmetic on|concatenate|get length of).*nil|tried to use a null entity/i',
        'wrong_kind' => '/bad argument #|attempt to (?:index|call|compare|perform arithmetic on|concatenate|get length of)/i',
        'memory' => '/not enough memory|stack overflow|infinite loop/i',
        'database' => '/\bsql(?:ite)?\b|\bmysql/i',
    ];

    /** @param list<string> $texts @return list<array<string, mixed>> the one with the most first */
    public static function read(array $texts): array
    {
        $all = [];
        foreach ($texts as $text) {
            foreach (preg_split('/\r?\n/', mb_scrub($text)) ?: [] as $line) {
                if (! str_contains($line, '.lua:') || preg_match(self::LINE, rtrim($line), $part) !== 1) {
                    continue;
                }
                [, $said, $file, $at, $words] = $part;
                [$kind, $name] = self::whose(trim($said), $file);
                $words = mb_substr(Status::masked($words), 0, 300);
                $all["$kind $name"] ??= ['kind' => $kind, 'name' => $name, 'count' => 0, 'errors' => []];
                $all["$kind $name"]['count']++;
                $errors = &$all["$kind $name"]['errors'];
                $errors["$file:$at $words"] ??= ['file' => $file, 'line' => (int) $at, 'words' => $words, 'why' => self::why($words), 'count' => 0];
                $errors["$file:$at $words"]['count']++;
                unset($errors);
            }
        }
        usort($all, fn (array $one, array $two): int => $two['count'] <=> $one['count']);

        return array_map(function (array $one): array {
            usort($one['errors'], fn (array $a, array $b): int => $b['count'] <=> $a['count']);

            return ['more' => max(0, count($one['errors']) - 10), 'errors' => array_slice($one['errors'], 0, 10)] + $one;
        }, array_slice($all, 0, 40));
    }

    /** @return array{string, string} the folder says it for sure; then the name the game gives; else the file alone */
    private static function whose(string $said, string $file): array
    {
        return match (true) {
            preg_match('~(?:^|/)addons/([^/]+)/~', $file, $part) === 1 => ['addon', $part[1]],
            preg_match('~(?:^|/)gamemodes/([^/]+)/~', $file, $part) === 1 => ['mode', $part[1]],
            ! in_array(strtoupper($said), ['ERROR', 'LUA ERROR'], true) => ['workshop', $said],
            default => ['unknown', dirname($file)],
        };
    }

    public static function why(string $words): ?string
    {
        return array_find_key(self::WHY, fn (string $pattern): bool => preg_match($pattern, $words) === 1);
    }
}
