<?php

declare(strict_types=1);

namespace GarrysMod;

/** Every minute, inside the scheduler: only asks the database what there is to do and hands it to the queue. */
final class Watch
{
    /** Asked before anything runs. While the tables are missing the answer is no. */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => Jobs::waits() || Keep::query()->where('next_at', '<=', time())->exists(), false, false);
    }

    public static function tick(): void
    {
        Jobs::tick();
        foreach (Keep::query()->where('next_at', '<=', time())->orderBy('next_at')->limit(500)->pluck('server_id') as $server) {
            Round::dispatch((int) $server);
        }
    }
}
