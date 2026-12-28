<?php

declare(strict_types=1);

namespace GarrysMod;

/** Every way to write an account. The game speaks of STEAM_0:1:22202, people have the seventeen figures or the address of the profile. */
final class SteamId
{
    private const int BASE = 76_561_197_960_265_728;

    /** The seventeen figures; null: this is no account. */
    public static function long(?string $id): ?string
    {
        $id = trim((string) $id);
        $account = match (true) {
            preg_match('/^STEAM_\d:([01]):(\d{1,10})$/Di', $id, $part) === 1 => (int) $part[2] * 2 + (int) $part[1],
            preg_match('/^\[U:1:(\d{1,10})\]$/Di', $id, $part) === 1 => (int) $part[1],
            default => 0,
        };

        return preg_match('/^7656119\d{10}$/D', $id) === 1 ? $id : ($account > 0 ? (string) (self::BASE + $account) : null);
    }

    /** As the game writes it. Only figures come out of here, whatever came in. */
    public static function game(string $long): string
    {
        $account = (int) $long - self::BASE;

        return 'STEAM_0:'.($account % 2).':'.intdiv($account, 2);
    }

    /** From any notation or the address of a profile. An address with a name in it is asked of Steam. */
    public static function typed(string $typed): string
    {
        $typed = trim($typed);
        if (preg_match('~^https://steamcommunity\.com/profiles/(\d{17})/?$~iD', $typed, $part) === 1) {
            $typed = $part[1];
        }
        if (preg_match('~^https://steamcommunity\.com/id/([\w-]{2,64})/?$~iD', $typed, $part) !== 1) {
            return self::long($typed) ?? throw new Refused('steam', 422, ['name' => mb_substr($typed, 0, 80)]);
        }
        throw_unless(Release::allowed(), new Refused('online_off', 403));
        $url = "https://steamcommunity.com/id/$part[1]/?xml=1";
        try {
            $answer = Outside::to($url, 10, 2_000_000)->get($url)->throw()->body();
        } catch (\Throwable) {
            throw new Refused('steam_away', 502);
        }

        return preg_match('~<steamID64>(7656119\d{10})</steamID64>~', substr($answer, 0, 20_000), $found) === 1 ? $found[1] : throw new Refused('steam', 422, ['name' => $part[1]]);
    }
}
