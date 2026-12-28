<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Pterodactyl\Models\Server;
use Throwable;

/** Begins one planned restart. In the queue, because it asks the node: a slow one holds up no schedule of any server. */
final class Round implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Later than this the time of day is another one, and nobody expects it any more. */
    private const int LATE = 900;

    public const array RIGHTS = ['ext.garrysmod.restart', 'control.stop', 'control.start', 'control.restart'];

    public int $tries = 1;

    public int $timeout = 55;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $number)
    {
        $this->onQueue('low');
    }

    public function uniqueId(): string
    {
        return (string) $this->number;
    }

    public function handle(): void
    {
        $keep = Keep::query()->find($this->number);
        $plan = $keep?->plan;
        if ($keep === null || $plan === null || $keep->next_at === null || $keep->next_at > time()) {
            return;
        }
        $server = Server::query()->find($this->number);
        if ($server === null) {
            $keep->delete();

            return;
        }
        $at = $keep->next_at;
        // The next one is written down first: whatever happens now happens once.
        [$keep->next_at, $keep->note] = [Keep::due($plan, max(time(), $at)), null];
        $keep->save();
        $user = $keep->user();
        // It works in the name of whoever set it, and only as long as they may.
        if ($user === null || ! Place::fits($server) || ! array_all([...self::RIGHTS, ...($plan['copy'] ? self::copies() : [])], fn (string $right): bool => $user->can($right, $server))) {
            $keep->update(['plan' => null, 'next_at' => null, 'note' => 'rights']);

            return;
        }
        if (! Allowed::open($server)) {
            return;
        }
        try {
            throw_if(time() - $at > self::LATE, new Refused('missed'));
            throw_if($server->isSuspended() || $server->status !== null || $server->transfer !== null, new Refused('busy'));
            // One that is off stays off.
            throw_if((new Console($server))->state() === 'offline', new Refused('was_off'));
            // The node may take its time: whoever switched the plan off meanwhile is right.
            if (Keep::query()->whereKey($this->number)->where('next_at', $keep->next_at)->whereNotNull('plan')->doesntExist()) {
                return;
            }
            Jobs::begin($server, $user, 'restart', self::job($plan['minutes'], $plan['message'], $plan['copy']) + ['at' => $at + $plan['minutes'] * 60, 'planned' => true]);
        } catch (Refused $problem) {
            $keep->update(['note' => $problem->getMessage()]);
        } catch (Throwable $problem) {
            report($problem);
            $keep->update(['note' => 'node']);
        }
    }

    /** @return list<string> */
    public static function copies(): array
    {
        return ['ext.garrysmod.data', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.archive'];
    }

    /** @return array<string, mixed> */
    public static function job(int $minutes, string $message, bool $copy): array
    {
        return ['steps' => ['warn', 'stop', ...($copy ? ['copy'] : []), 'start'], 'area' => 'restart', 'rights' => [...self::RIGHTS, ...($copy ? self::copies() : [])], 'restart' => true, 'minutes' => $minutes, 'message' => $message, 'why' => 'plan'];
    }
}
