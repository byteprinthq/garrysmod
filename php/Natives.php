<?php

declare(strict_types=1);

namespace GarrysMod;

/** settings/users.txt: the two groups the game knows without any addon. Read by it when it starts. */
final class Natives
{
    public const string FILE = Place::GAME.'/settings/users.txt';

    public const array GROUPS = ['superadmin', 'admin'];

    /** @return list<array{steam: string, id: string, name: string, group: string}>|null */
    public static function read(?string $text): ?array
    {
        $nodes = Kv::read((string) $text);
        $all = [];
        foreach ($nodes === null ? [] : self::entries($nodes) as [$group, $one]) {
            $long = SteamId::long($one['value']);
            $long === null || $all[] = ['steam' => $long, 'id' => SteamId::game($long), 'name' => mb_substr(mb_scrub($one['key']), 0, 128), 'group' => $group];
        }

        return $nodes === null ? null : $all;
    }

    /** @return list<array{string, array<string, mixed>}> */
    private static function entries(array $nodes): array
    {
        $all = [];
        foreach (Kv::find($nodes, ['Users'])['in'] ?? [] as $group) {
            foreach ($group['in'] as $one) {
                $one['value'] !== null && $all[] = [strtolower($group['key']), $one];
            }
        }

        return $all;
    }

    /** Puts one person into a group, or out of all with null. Everything else in the file stays as it is. */
    public static function put(?string $text, string $long, string $name, ?string $group): string
    {
        $text = trim((string) $text) === '' ? "\"Users\"\n{\n\t\"superadmin\"\n\t{\n\t}\n\n\t\"admin\"\n\t{\n\t}\n}\n" : (string) $text;
        // From the end on, so that the places before stay right.
        foreach (array_reverse(self::entries(Kv::read($text) ?? throw new Refused('unreadable'))) as [, $one]) {
            if (SteamId::long($one['value']) === $long) {
                $line = strrpos(substr($text, 0, $one['start']), "\n");
                $start = $line === false || trim(substr($text, $line + 1, $one['start'] - $line - 1)) !== '' ? $one['start'] : $line + 1;
                preg_match('~\G[ \t]*(?://[^\n]*)?\r?\n?~', $text, $rest, 0, $one['end']);
                $text = substr($text, 0, $start).substr($text, $one['end'] + ($start === $one['start'] ? 0 : strlen($rest[0] ?? '')));
            }
        }
        if ($group === null) {
            return $text;
        }
        $nodes = Kv::read($text) ?? throw new Refused('unreadable');
        $users = Kv::find($nodes, ['Users']);
        throw_if($users === null || $users['value'] !== null, new Refused('unreadable'));
        $break = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $node = Kv::find($users['in'], [$group]);
        // Two entries of the same name would be one for the game.
        $taken = array_map(fn (array $one): string => strtolower($one['key']), $node['in'] ?? []);
        for ($new = $name, $more = 2; in_array(strtolower($new), $taken, true); $more++) {
            $new = "$name $more";
        }
        $line = "\t\t\"$new\"\t\t\"".SteamId::game($long)."\"$break";
        $insert = function (int $at, string $what) use ($text, $break): string {
            $before = rtrim(substr($text, 0, $at), " \t");

            return $before.(str_ends_with($before, "\n") ? '' : $break).$what.substr($text, $at);
        };

        return $node !== null && $node['value'] === null ? $insert($node['close'], "$line\t") : $insert($users['close'], "\t\"$group\"$break\t{{$break}$line\t}$break");
    }
}
