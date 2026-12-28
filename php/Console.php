<?php

declare(strict_types=1);

namespace GarrysMod;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/** Says something to the server and listens for what it prints. */
final readonly class Console
{
    private const int LINES = 100;

    public function __construct(private Server $server) {}

    public function state(): string
    {
        $details = (array) json_decode((string) json_encode(Daemon::server($this->server)->details()), true);
        $state = $details['state'] ?? null;
        // Files of the world move only while it is off, so no answer never counts as off.
        throw_unless(is_string($state) && $state !== '', \RuntimeException::class, 'The node did not say how the server is.');

        return $state;
    }

    public function say(string $command): void
    {
        // A line break would be a second command, whoever put it there.
        throw_if(preg_match('/[\x00-\x1f\x7f]/', $command) === 1, new Refused('value', 422));
        try {
            Daemon::server($this->server)->commands($command);
        } catch (DaemonConnectionException $problem) {
            throw $problem->getStatusCode() === 502 ? new Refused('offline') : $problem;
        }
    }

    /**
     * Sends a command and gives back what appeared in the console after it, so that a person reads the server's own answer.
     *
     * @return list<string>
     */
    public function tell(string $command, int $seconds = 4): array
    {
        return $this->locked(function () use ($command, $seconds): array {
            $before = $this->lines();
            $this->say($command);
            $until = microtime(true) + $seconds;
            $new = [];
            do {
                usleep(400_000);
                try {
                    $found = self::fresh($before, $this->lines());
                } catch (DaemonConnectionException) {
                    // The command was taken; only its answer cannot be heard.
                    break;
                }
                $done = $found !== [] && count($found) === count($new);
                $new = $found;
            } while (! $done && microtime(true) < $until);

            return array_values(array_filter($new, fn (string $line): bool => trim($line, ': ') !== ''));
        });
    }

    /**
     * Sends a command and waits until what $read finds in the new lines is there.
     *
     * @template T
     *
     * @param  \Closure(list<string>): (T|null)  $read
     * @return T|null null: the answer did not come or was not understood
     */
    public function ask(string $command, \Closure $read, int $seconds = 6): mixed
    {
        return $this->locked(function () use ($command, $read, $seconds): mixed {
            $before = $this->lines();
            $this->say($command);
            $began = microtime(true);
            do {
                usleep(400_000);
                $now = $this->lines();
                $found = $read(self::fresh($before, $now));
                // The same answer once more, in a console that holds nothing else, looks as if nothing had come.
                if ($found === null && $now === $before && microtime(true) - $began > 1.5) {
                    $found = $read(self::repeated($now));
                }
            } while ($found === null && microtime(true) < $began + $seconds);

            return $found;
        });
    }

    /** What the console shows now, the oldest line first. @return list<string> */
    public function shown(): array
    {
        return $this->lines();
    }

    /**
     * The lines of the second look that were not in the first.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<string>
     */
    public static function fresh(array $before, array $after): array
    {
        for ($shift = 0; $shift < count($before); $shift++) {
            $kept = count($before) - $shift;
            if ($kept <= count($after) && array_slice($before, $shift) === array_slice($after, 0, $kept)) {
                return array_slice($after, $kept);
            }
        }

        return $after;
    }

    /**
     * The last piece of a console that is full of one and the same answer, again and again; empty when it is not.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    public static function repeated(array $lines): array
    {
        for ($long = 1; count($lines) >= self::LINES && $long <= intdiv(self::LINES, 2); $long++) {
            if (array_slice($lines, $long) === array_slice($lines, 0, -$long)) {
                return array_slice($lines, -$long);
            }
        }

        return [];
    }

    private function locked(\Closure $work): mixed
    {
        return Refused::locked('garrysmod:console:'.$this->server->id, 20, 15, $work);
    }

    /** @return list<string> */
    private function lines(): array
    {
        return array_values(array_map(
            fn (mixed $line): string => mb_scrub((string) preg_replace('/\e\][^\x07\e]*(?:\x07|\e\\\\)|\e\[[0-9;?]*[A-Za-z]|[\x00-\x08\x0b-\x1f]/', '', (string) $line)),
            Daemon::server($this->server)->logs(self::LINES),
        ));
    }
}
