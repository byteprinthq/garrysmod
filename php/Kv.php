<?php

declare(strict_types=1);

namespace GarrysMod;

/**
 * The game's own notation: "key" "value" and "key" { ... }, with // for remarks. Only the places are worked out; what is changed is changed in the
 * text itself, so remarks and everything nobody here has heard of stay as they were.
 *
 * @phpstan-type Node array{key: string, value: ?string, start: int, end: int, open: int, close: int, in: list<mixed>}
 */
final class Kv
{
    /** @return list<array{key: string, value: ?string, start: int, end: int, open: int, close: int, in: list<mixed>}>|null null: a bracket or a quote is missing */
    public static function read(string $text): ?array
    {
        $at = str_starts_with($text, "\u{FEFF}") ? 3 : 0;
        $found = self::block($text, $at, 0);

        return $found !== null && $at >= strlen($text) ? $found : null;
    }

    private static function block(string $text, int &$at, int $deep): ?array
    {
        $all = [];
        while (($word = self::word($text, $at, $start)) !== null) {
            if ($word === '}') {
                return $deep > 0 ? $all : null;
            }
            if ($word === '{' || $deep > 40) {
                return null;
            }
            $key = $word[1];
            // A condition of the engine, [$WIN32], belongs to the entry before it.
            if ($word[0] === 'plain' && $key[0] === '[') {
                continue;
            }
            $next = self::word($text, $at, $second);
            if ($next === '{') {
                $in = self::block($text, $at, $deep + 1);
                if ($in === null) {
                    return null;
                }
                $all[] = ['key' => $key, 'value' => null, 'start' => $start, 'end' => $at, 'open' => $second + 1, 'close' => $at - 1, 'in' => $in];
            } elseif (is_array($next)) {
                $all[] = ['key' => $key, 'value' => $next[1], 'start' => $start, 'end' => $at, 'open' => 0, 'close' => 0, 'in' => []];
            } else {
                return null;
            }
        }

        return $deep === 0 && $at >= strlen($text) ? $all : null;
    }

    /** @return array{string, string}|string|null a word, a bracket, or null at the end or at a quote that never closes */
    private static function word(string $text, int &$at, ?int &$start): array|string|null
    {
        while (preg_match('~\G(?:\s+|//[^\n]*)~', $text, $skip, 0, $at) === 1) {
            $at += strlen($skip[0]);
        }
        $start = $at;
        if ($at >= strlen($text)) {
            return null;
        }
        if ($text[$at] === '{' || $text[$at] === '}') {
            return $text[$at++];
        }
        if ($text[$at] === '"') {
            if (preg_match('/\G"((?:[^"\\\\]|\\\\.)*+)"/s', $text, $part, 0, $at) !== 1) {
                return null;
            }
            $at += strlen($part[0]);

            return ['quoted', $part[1]];
        }
        preg_match('~\G(?:(?!//)[^\s"{}])+~', $text, $part, 0, $at);
        $at += strlen($part[0]);

        return ['plain', $part[0]];
    }

    /** @param list<array<string, mixed>> $nodes @param list<string> $path @return array<string, mixed>|null */
    public static function find(array $nodes, array $path): ?array
    {
        $name = array_shift($path);
        foreach ($nodes as $node) {
            if (strcasecmp($node['key'], $name) === 0) {
                if ($path === []) {
                    return $node;
                }
                if ($node['value'] === null && ($deep = self::find($node['in'], $path)) !== null) {
                    return $deep;
                }
            }
        }

        return null;
    }

    /**
     * The block at $path gets these lines; what is missing of the way to it is made.
     *
     * @param  list<string>  $path
     * @param  list<string>  $lines
     */
    public static function put(string $text, array $path, array $lines): string
    {
        $nodes = self::read($text) ?? throw new Refused('unreadable');
        $break = str_contains($text, "\r\n") ? "\r\n" : "\n";
        for ($known = count($path); $known > 0; $known--) {
            $node = self::find($nodes, array_slice($path, 0, $known));
            if ($node !== null && $node['value'] === null) {
                break;
            }
            $node = null;
        }
        $inner = '';
        for ($deep = $known; $deep < count($path); $deep++) {
            $tab = str_repeat("\t", $deep);
            $inner .= "$tab\"$path[$deep]\"$break$tab{{$break}";
        }
        $tab = str_repeat("\t", count($path));
        foreach ($lines as $line) {
            $inner .= "$tab$line$break";
        }
        for ($deep = count($path) - 1; $deep >= $known; $deep--) {
            $inner .= str_repeat("\t", $deep)."}$break";
        }
        if (! isset($node)) {
            return ($text === '' ? '' : rtrim($text).$break).$inner;
        }
        $end = str_repeat("\t", $known - 1);
        $before = $known === count($path) ? '' : rtrim(substr($text, $node['open'], $node['close'] - $node['open']));

        return substr($text, 0, $node['open']).$before.$break.$inner.$end.substr($text, $node['close']);
    }

    /** Takes an entry out, with the rest of its line. @param list<string> $path */
    public static function drop(string $text, array $path): string
    {
        $node = self::find(self::read($text) ?? throw new Refused('unreadable'), $path);
        if ($node === null) {
            return $text;
        }
        $line = strrpos(substr($text, 0, $node['start']), "\n");
        $start = $line === false ? 0 : $line + 1;
        if (trim(substr($text, $start, $node['start'] - $start)) !== '') {
            $start = $node['start'];
        }
        preg_match('~\G[ \t]*(?://[^\n]*)?\r?\n?~', $text, $rest, 0, $node['end']);

        return substr($text, 0, $start).substr($text, $node['end'] + strlen($rest[0] ?? ''));
    }
}
