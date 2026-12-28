<?php

declare(strict_types=1);

namespace GarrysMod;

/** What the game answers to "status": some lines about the server, then one with a # before every person. */
final class Status
{
    /** # 2 "Name" STEAM_0:1:1 01:23 35 0 active 1.2.3.4:27005, and for a bot # 3 "Bot01" BOT active */
    private const string LINE = '/^\s*#\s*(\d{1,5})\s+(?:\d+\s+)?"(.*)"\s+(BOT|STEAM_\d:\d:\d+|\[U:\d:\d+\]|\S+)(?:\s+(\d+:\d{2}(?::\d{2})?)\s+(\d+)\s+(\d+))?(?:\s+([a-z]+))?.*$/iu';

    /**
     * @param  list<string>  $lines
     * @return array{map: ?string, name: ?string, version: ?string, humans: ?int, bots: ?int, most: ?int, players: list<array<string, mixed>>, ended: bool}|null null: this is no answer to "status"
     */
    public static function read(array $lines): ?array
    {
        // Two people may have asked at once: the last answer counts.
        $from = array_find_key(array_reverse($lines, true), fn (string $line): bool => preg_match('/^\s*hostname\s*:/i', $line) === 1);
        $lines = array_slice($lines, $from ?? 0);
        $said = $players = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(hostname|version|map|players)\s*:\s*(.*?)\s*$/i', $line, $part) === 1) {
                $said[strtolower($part[1])] ??= $part[2];
            } elseif (preg_match(self::LINE, $line, $part) === 1) {
                $bot = strtoupper($part[3]) === 'BOT';
                $players[] = ['id' => (int) $part[1], 'name' => mb_substr((string) preg_replace('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '', $part[2]), 0, 128), 'steam' => $bot ? null : SteamId::long($part[3]), 'bot' => $bot,
                    'time' => ($part[4] ?? '') === '' ? null : $part[4], 'ping' => $bot || ($part[5] ?? '') === '' ? null : (int) $part[5], 'loss' => $bot || ($part[6] ?? '') === '' ? null : (int) $part[6]];
            }
        }
        if (! isset($said['players'])) {
            return null;
        }
        $number = fn (string $pattern): ?int => preg_match($pattern, $said['players'], $part) === 1 ? (int) $part[1] : null;
        $humans = $number('/(\d+)\s+humans?/i') ?? $number('/^(\d+)\s*\(/');
        $bots = $number('/(\d+)\s+bots?/i');

        return ['map' => preg_match('/^([\w\/.-]+)/', $said['map'] ?? '', $part) === 1 ? basename($part[1]) : null, 'name' => isset($said['hostname']) ? mb_substr($said['hostname'], 0, 200) : null,
            'version' => preg_match('/^([\d.]{3,20})/', $said['version'] ?? '', $part) === 1 ? $part[1] : null, 'humans' => $humans, 'bots' => $bots, 'most' => $number('/\((\d+)(?:\/\d+)?\s+max/i'), 'players' => $players,
            // The answer has no end of its own: it is whole once everybody it announced is there.
            'ended' => count($players) >= (int) $humans + (int) $bots];
    }

    /** The answer for somebody to read. Addresses of people are not shown. @param list<string> $lines */
    public static function plain(array $lines): string
    {
        $lines = array_filter($lines, fn (string $line): bool => preg_match('/^\s*udp\/ip/i', $line) !== 1);

        return mb_substr(self::masked(implode("\n", $lines)), 0, 6000);
    }

    public static function masked(string $text): string
    {
        return (string) preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}(?::\d+)?\b|\[[0-9a-f:]{4,}\]:\d+/i', '***', $text);
    }
}
