<?php

declare(strict_types=1);

namespace GarrysMod;

/**
 * The settings with words of their own. The usual values are those the game itself names for its sandbox mode; for the others nothing is claimed.
 * Everything else in the file is left alone.
 */
final class Settings
{
    /** group => [name => [kind, least, most] or [kind, choices]] */
    public const array ALL = [
        'server' => [
            'hostname' => ['text', 0, 100], 'sv_password' => ['secret', 0, 64], 'sv_region' => ['choice', ['255', '0', '1', '2', '3', '4', '5', '6', '7']], 'sv_location' => ['text', 0, 10], 'sv_loadingurl' => ['text', 0, 250], 'sv_lan' => ['switch'],
        ],
        'play' => [
            'sbox_godmode' => ['switch'], 'sbox_playershurtplayers' => ['switch'], 'sbox_noclip' => ['switch'], 'sbox_weapons' => ['switch'], 'physgun_limited' => ['switch'], 'mp_falldamage' => ['switch'], 'gmod_suit' => ['switch'], 'gmod_maxammo' => ['number', 0, 9999],
            'sv_gravity' => ['number', 0, 10000], 'sbox_bonemanip_npc' => ['switch'], 'sbox_bonemanip_player' => ['switch'], 'sbox_bonemanip_misc' => ['switch'], 'sbox_persist' => ['text', 0, 60],
        ],
        'limits' => [
            'sbox_maxprops' => ['number', 0, 100000], 'sbox_maxragdolls' => ['number', 0, 10000], 'sbox_maxnpcs' => ['number', 0, 10000], 'sbox_maxsents' => ['number', 0, 100000], 'sbox_maxvehicles' => ['number', 0, 10000], 'sbox_maxeffects' => ['number', 0, 100000],
            'sbox_maxballoons' => ['number', 0, 100000], 'sbox_maxcameras' => ['number', 0, 10000], 'sbox_maxdynamite' => ['number', 0, 10000], 'sbox_maxlamps' => ['number', 0, 10000], 'sbox_maxlights' => ['number', 0, 10000], 'sbox_maxwheels' => ['number', 0, 10000],
            'sbox_maxthrusters' => ['number', 0, 10000], 'sbox_maxhoverballs' => ['number', 0, 10000], 'sbox_maxbuttons' => ['number', 0, 10000], 'sbox_maxemitters' => ['number', 0, 10000], 'sbox_maxconstraints' => ['number', 0, 100000], 'sbox_maxropeconstraints' => ['number', 0, 100000],
        ],
        'voice' => ['sv_voiceenable' => ['switch'], 'sv_alltalk' => ['switch']],
        'safety' => ['sv_allowcslua' => ['switch'], 'sv_cheats' => ['switch'], 'sv_kickerrornum' => ['number', 0, 100000], 'lua_log_sv' => ['switch']],
        'network' => ['sv_downloadurl' => ['text', 0, 250], 'sv_allowdownload' => ['switch'], 'sv_allowupload' => ['switch'], 'sv_minrate' => ['number', 0, 10000000], 'sv_maxrate' => ['number', 0, 10000000], 'net_splitpacket_maxrate' => ['number', 0, 100000000], 'gmod_physiterations' => ['number', 1, 10], 'decalfrequency' => ['number', 0, 600]],
    ];

    /** From gamemodes/sandbox/sandbox.txt of the game. */
    private const array USUAL = ['sbox_godmode' => '0', 'sbox_playershurtplayers' => '1', 'sbox_noclip' => '1', 'sbox_weapons' => '1', 'physgun_limited' => '0', 'mp_falldamage' => '0', 'gmod_suit' => '0', 'gmod_maxammo' => '9999', 'sbox_bonemanip_npc' => '1', 'sbox_bonemanip_player' => '0', 'sbox_bonemanip_misc' => '0',
        'sbox_maxprops' => '200', 'sbox_maxragdolls' => '10', 'sbox_maxnpcs' => '10', 'sbox_maxsents' => '100', 'sbox_maxvehicles' => '4', 'sbox_maxeffects' => '200', 'sbox_maxballoons' => '100', 'sbox_maxcameras' => '10', 'sbox_maxdynamite' => '10', 'sbox_maxlamps' => '3', 'sbox_maxlights' => '5', 'sbox_maxwheels' => '50',
        'sbox_maxthrusters' => '50', 'sbox_maxhoverballs' => '50', 'sbox_maxbuttons' => '50', 'sbox_maxemitters' => '20', 'sbox_maxconstraints' => '2000', 'sbox_maxropeconstraints' => '1000'];

    /** What the start command decides, as far as the egg has a variable for it: option => pattern of its value. */
    public const array START = ['gamemode' => Maps::MODE, 'map' => Maps::NAME, 'maxplayers' => '/^(?:[1-9]\d?|1[01]\d|12[0-8])$/D', 'tickrate' => '/^[1-9]\d{1,2}$/D'];

    public static function rule(string $key): ?array
    {
        return array_merge(...array_values(self::ALL))[$key] ?? null;
    }

    public static function secret(string $key): bool
    {
        return preg_match('/password|token|secret/i', $key) === 1;
    }

    /** @return list<array<string, mixed>> a password never leaves the server, only whether there is one */
    public static function rows(string $text): array
    {
        $said = Cfg::read($text);
        $rows = [];
        foreach (self::ALL as $group => $settings) {
            foreach ($settings as $key => $rule) {
                $value = isset($said[$key]) ? mb_scrub($said[$key]) : null;
                $hidden = $rule[0] === 'secret';
                $rows[] = ['id' => $key, 'group' => $group, 'kind' => $rule[0], 'value' => $hidden ? null : self::shown($rule[0], $value), 'set' => $hidden ? ($value ?? '') !== '' : $value !== null,
                    'min' => $rule[0] === 'choice' ? null : $rule[1] ?? null, 'max' => $rule[0] === 'choice' ? null : $rule[2] ?? null, 'choices' => $rule[0] === 'choice' ? $rule[1] : [], 'usual' => self::USUAL[$key] ?? null];
            }
        }

        return $rows;
    }

    private static function shown(string $kind, ?string $value): ?string
    {
        return $value !== null && $kind === 'switch' ? (in_array(strtolower($value), ['0', 'false', ''], true) ? '0' : '1') : $value;
    }

    /** The value as it goes into the file; null takes it out. */
    public static function value(string $key, mixed $sent): ?string
    {
        $rule = self::rule($key) ?? throw new Refused('unknown', 422, ['name' => $key]);
        if ($sent === null) {
            // Without its line a password would hold until the next start: it is emptied instead.
            return $rule[0] === 'secret' ? '' : null;
        }
        $value = is_int($sent) || is_float($sent) ? (string) $sent : $sent;
        $good = is_string($value) && match ($rule[0]) {
            // A quote would end the value, and there is no way to write one inside.
            'text', 'secret' => mb_strlen($value) <= $rule[2] && preg_match('/["\\\\\x00-\x1f\x7f\x{2028}\x{2029}]/u', $value) === 0,
            'switch' => in_array($value, ['0', '1'], true),
            'choice' => in_array($value, $rule[1], true),
            'number' => preg_match('/^\d{1,9}$/D', $value) === 1 && $value >= $rule[1] && $value <= $rule[2],
            'decimal' => preg_match('/^\d{1,9}(\.\d{1,4})?$/D', $value) === 1 && $value >= $rule[1] && $value <= $rule[2],
        };
        throw_unless($good, new Refused('value', 422, ['name' => $key]));

        return $value;
    }
}
