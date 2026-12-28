<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Cache;

/** What the running game says and what it can be told, through its console. */
final readonly class Game
{
    /** Every question is a line in the console people read, so an answer is good for a while. */
    private const int KEPT = 45;

    private string $key;

    public function __construct(private Place $place, private Console $console)
    {
        $this->key = 'garrysmod:look:'.$place->server->id;
    }

    /** @return array{status: ?array<string, mixed>, raw: ?string, at: int} status null: no answer, or one that was not understood; then it is in raw */
    public function look(bool $new = false): array
    {
        $known = $new ? null : Cache::get($this->key);
        if (is_array($known)) {
            return $known;
        }
        $heard = [];
        $read = function (array $lines) use (&$heard): ?array {
            $heard = $lines;
            $status = Status::read($lines);

            return $status !== null && $status['ended'] ? $status : null;
        };
        $status = $this->console->ask('status', $read, 4) ?? Status::read($heard);
        $found = ['status' => $status, 'raw' => $status === null && $heard !== [] ? Status::plain($heard) : null, 'at' => time()];
        Cache::put($this->key, $found, self::KEPT);

        return $found;
    }

    public function forget(): void
    {
        Cache::forget($this->key);
    }

    /** Words for the console: nothing in them can end the quotes, the line or the command. */
    public static function clean(string $text, int $most = 200): string
    {
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]+/u', ' ', mb_scrub($text));

        return mb_substr(trim(strtr($text, ['"' => "'", ';' => ',', '\\' => '/'])), 0, $most);
    }

    public function say(string $text): void
    {
        $this->console->say('say "'.self::clean($text).'"');
    }

    /** The number of a person is given anew when they leave, so it is asked whether it still is the same one. */
    private function here(int $id, string $name): array
    {
        return array_find($this->look(true)['status']['players'] ?? [], fn (array $one): bool => $one['id'] === $id && $one['name'] === $name) ?? throw new Refused('left');
    }

    /** Null: nobody can say whether they are gone. */
    public function kick(int $id, string $name, string $reason): ?bool
    {
        $this->here($id, $name);
        $reason = self::clean($reason);
        $this->console->say("kickid $id".($reason === '' ? '' : " \"$reason\""));
        usleep(1_500_000);
        // It was sent: a node that breaks off now only means that nobody can say how it went.
        $after = rescue(fn (): ?array => $this->look(true)['status'], null, false);

        return $after === null ? null : ! array_any($after['players'], fn (array $one): bool => $one['id'] === $id && $one['name'] === $name);
    }

    public function change(string $map, ?string $mode): ?string
    {
        // Read by the game when the next map begins, so it comes first.
        $mode === null || $this->console->say("gamemode $mode");
        $this->console->say("changelevel $map");
        $this->forget();
        sleep(3);

        return rescue(fn (): ?string => $this->look(true)['status']['map'] ?? null, null, false);
    }
}
