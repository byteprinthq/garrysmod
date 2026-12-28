<?php

declare(strict_types=1);

namespace GarrysMod;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What is remembered about a server: its planned restarts, and where addons came from.
 *
 * @property int $server_id
 * @property int|null $user_id
 * @property array{times: list<string>, days: list<int>, zone: string, minutes: int, message: string, copy: bool}|null $plan
 * @property int|null $next_at when the first warning of the next restart is due
 * @property string|null $note how the last one went, when it did not go well
 * @property array{from?: array<string, array<string, string>>}|null $data
 */
final class Keep extends Model
{
    /** Minutes before a restart at which people hear of it. */
    public const array LEADS = [60, 30, 15, 10, 5, 2, 1];

    protected $table = 'garrysmod_servers';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['plan' => 'array', 'next_at' => 'integer', 'data' => 'array'];

    public static function of(Server $server): self
    {
        return self::query()->find($server->id) ?? new self(['server_id' => $server->id]);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    /** Where an addon came from, by the name of its folder. @param array<string, string>|null $from */
    public static function from(Server $server, string $what, ?array $from): void
    {
        // One after the other: two addons may be put in place in the same moment.
        Refused::locked('garrysmod:keep:'.$server->id, 10, 5, function () use ($server, $what, $from): void {
            $keep = self::of($server);
            $data = $keep->data ?? [];
            unset($data['from'][$what]);
            $from === null || $data['from'][$what] = $from;
            $keep->data = $data;
            $keep->save();
        });
    }

    /** @param array{times: list<string>, days: list<int>, zone: string, minutes: int} $plan */
    public static function due(array $plan, int $after): ?int
    {
        $next = self::next($plan['times'], $plan['days'], $plan['zone'], $after + $plan['minutes'] * 60);

        return $next === null ? null : $next - $plan['minutes'] * 60;
    }

    /**
     * The next of these times after $after. Read in the zone of the person, so that it stays five in the morning when the clocks change.
     *
     * @param  list<string>  $times  "05:00"
     * @param  list<int>  $days  1 Monday to 7 Sunday
     */
    public static function next(array $times, array $days, string $zone, int $after): ?int
    {
        $home = new DateTimeZone($zone);
        $day = (new DateTimeImmutable("@$after"))->setTimezone($home)->setTime(0, 0);
        sort($times);
        for ($more = 0; $more <= 8; $more++) {
            $one = $day->modify("+$more day");
            if (! in_array((int) $one->format('N'), $days, true)) {
                continue;
            }
            foreach ($times as $time) {
                [$hour, $minute] = array_map(intval(...), explode(':', $time));
                $at = $one->setTime($hour, $minute)->getTimestamp();
                if ($at > $after) {
                    return $at;
                }
            }
        }

        return null;
    }
}
