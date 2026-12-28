<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Makes jobs, one at a time for a server, and lets them run in the queue. */
final class Jobs
{
    /** @param array<string, mixed> $data steps, rights, about, restart, and what the steps need */
    public static function begin(Server $server, ?User $user, string $kind, array $data): Job
    {
        $job = Refused::locked('garrysmod:job:'.$server->id, 60, 5, function () use ($server, $user, $kind, $data): Job {
            throw_if(Job::running($server) !== null, new Refused('working'));
            Changes::mend($server);
            $state = (new Console($server))->state();
            // What is sent to a server that is coming up or going down is lost.
            throw_if(in_array($state, ['starting', 'stopping'], true), new Refused('moving'));
            throw_if($state !== 'offline' && ! ($data['restart'] ?? false) && ! ($data['live'] ?? false), new Refused('restart_needed'));

            return Job::query()->create(['server_id' => $server->id, 'user_id' => $user?->id, 'kind' => $kind, 'status' => 'running', 'step' => $data['steps'][0], 'data' => $data + ['start' => $state !== 'offline']]);
        });
        Work::next($job, 0);

        return $job;
    }

    public static function cancel(Server $server, Job $job): void
    {
        Refused::locked('garrysmod:job:'.$server->id, 60, 5, function () use ($job): void {
            // While a step is at work it holds this; then the person is asked to try again.
            $lock = Cache::lock('garrysmod:work:'.$job->id, 60);
            throw_unless($lock->get(), new Refused('working'));
            try {
                $job->refresh();
                throw_unless($job->cancellable(), new Refused('late'));
                $job->status = 'cancelled';
                $job->tick++;
                $job->save();
                app(Steps::class)->tidy($job);
            } finally {
                $lock->release();
            }
        });
    }

    /** Did a piece of work lose its worker? */
    public static function waits(): bool
    {
        return Job::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3))->exists() || self::broken()->exists();
    }

    /** Changes that broke off in the middle, each looked at every few minutes for a week. @return \Illuminate\Database\Eloquent\Builder<Change> */
    private static function broken(): \Illuminate\Database\Eloquent\Builder
    {
        return Change::query()->where('done', false)->where('updated_at', '<', now()->subMinutes(3))->where('created_at', '>', now()->subWeek())
            ->whereNotIn('server_id', Job::query()->select('server_id')->where('status', 'running'));
    }

    public static function tick(): void
    {
        foreach (Job::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3))->get() as $job) {
            $job->tick++;
            $job->updated_at = now();
            $job->save();
            Work::next($job, 0);
        }
        $until = time() + 20;
        foreach (self::broken()->orderBy('updated_at')->limit(20)->get() as $one) {
            if (time() > $until) {
                break;
            }
            $one->touch();
            $server = Server::query()->find($one->server_id);
            $server === null ? $one->delete() : rescue(fn () => Refused::locked('garrysmod:job:'.$server->id, 60, 1, fn () => Job::running($server) ?? Changes::mend($server)), report: false);
        }
        foreach (File::glob(storage_path('app/garrysmod/*.bin')) as $old) {
            filemtime($old) < time() - 86_400 && File::delete($old);
        }
    }
}
