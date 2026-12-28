<?php

declare(strict_types=1);

namespace GarrysMod;

/** server.cfg and its like: one command per line. What we do not know stays exactly as it was. */
final class Cfg
{
    private const string LINE = '/^(\s*)([a-z_][\w.]*)(?:[ \t]+(?:"([^"]*)"|([^"\s;]+)))[ \t]*(\/\/.*)?$/i';

    /** @return array<string, string> setting in small letters => value; the last line counts, as in the game */
    public static function read(string $text): array
    {
        $all = [];
        foreach (self::lines($text)[0] as $line) {
            if (preg_match(self::LINE, $line, $part, PREG_UNMATCHED_AS_NULL) === 1) {
                $all[strtolower($part[2])] = $part[3] ?? $part[4] ?? '';
            }
        }

        return $all;
    }

    /** Null takes the setting out. A remark behind the value stays. */
    public static function set(string $text, string $key, ?string $value): string
    {
        [$lines, $break, $mark] = self::lines($text);
        $new = $value === null ? null : $key.' '.(preg_match('/^-?\d+(\.\d+)?$/D', $value) === 1 ? $value : "\"$value\"");
        $places = [];
        foreach ($lines as $at => $line) {
            if (preg_match(self::LINE, $line, $part, PREG_UNMATCHED_AS_NULL) === 1 && strcasecmp($part[2], $key) === 0) {
                $places[$at] = [$part[1], $part[5]];
            }
        }
        $last = array_key_last($places);
        foreach ($places as $at => [$tab, $remark]) {
            if ($at === $last && $new !== null) {
                $lines[$at] = $tab.$new.($remark === null ? '' : " $remark");
            } else {
                unset($lines[$at]);
            }
        }
        if ($last === null && $new !== null) {
            while ($lines !== [] && trim((string) end($lines)) === '') {
                array_pop($lines);
            }
            array_push($lines, $new, '');
        }

        return $mark.implode($break, $lines);
    }

    /** @return array{list<string>, string, string} lines, line break, byte order mark */
    private static function lines(string $text): array
    {
        $mark = str_starts_with($text, "\u{FEFF}") ? "\u{FEFF}" : '';
        $break = str_contains($text, "\r\n") ? "\r\n" : "\n";

        return [preg_split('/\r\n|\n/', substr($text, strlen($mark))) ?: [], $break, $mark];
    }
}
