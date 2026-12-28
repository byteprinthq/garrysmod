<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** The steps of a job. Every one can run again without harm. */
final class Steps
{
    private const int STOP = 180;

    private const int AWAY = 900;

    private Server $server;

    private Place $place;

    private Console $console;

    public function __construct(private readonly SendsServerPower $power) {}

    /** @return int seconds to wait before the next step */
    public function run(Job $job): int
    {
        if (! $this->prepare($job)) {
            return 0;
        }
        // In the worker nobody is signed in: the log names who asked. In a request the person who is there stays.
        $user = $job->user();
        $borrowed = ! Auth::check() && $user !== null;
        $borrowed && Auth::setUser($user);
        try {
            throw_if($this->server->isSuspended() || $this->server->transfer !== null || $this->server->status !== null, new Refused('busy'));
            if ($job->step !== 'start') {
                throw_unless(Allowed::open($this->server), new Refused('closed'));
                throw_unless(array_all($job->data['rights'] ?? [], fn (string $right): bool => $user !== null && $user->can($right, $this->server)), new Refused('rights'));
            }
            $wait = $this->{$job->step}($job);
            $this->remember($job, ['away' => null]);

            return $wait;
        } catch (Refused $problem) {
            // Broken off in the middle, and the node takes nothing back yet: tried again like a node that is away.
            if ($problem->getMessage() === 'half') {
                $since = $job->data['away'] ?? time();
                $this->remember($job, ['away' => $since]);
                if (time() - $since < self::AWAY) {
                    return 20;
                }
            }
            $this->fail($job, $problem->getMessage());
        } catch (DaemonConnectionException $problem) {
            if (ServerFiles::full($problem)) {
                $this->fail($job, 'full');

                return 0;
            }
            $since = $job->data['away'] ?? time();
            $this->remember($job, ['away' => $since]);
            if (time() - $since < self::AWAY) {
                return 20;
            }
            $this->fail($job, 'node');
        } catch (Throwable $problem) {
            report($problem);
            $this->fail($job, 'trouble');
        } finally {
            $borrowed && Auth::forgetGuards();
        }

        return 0;
    }

    private function prepare(Job $job): bool
    {
        $server = $job->server();
        // Gone, or another game by now: there is nothing left to do here.
        if ($server === null || ! Place::fits($server)) {
            $job->status = 'failed';
            $job->note = 'gone';
            $job->save();
            File::delete($job->box());

            return false;
        }
        $this->server = $server;
        $this->place = Place::of($server);
        $this->console = new Console($server);

        return true;
    }

    /** The work on it died three times: it is not given out again. */
    public function abandon(Job $job): void
    {
        if ($this->prepare($job)) {
            $job->data = array_diff_key($job->data, ['tried' => 0]);
            $this->fail($job, 'trouble');
        }
    }

    private static function most(): int
    {
        return max(1, (int) (new ExtensionSettings('garrysmod')->get('largest') ?? 300)) * 1_048_576;
    }

    /** @return array<string, mixed> the archive whose turn it is */
    private static function source(Job $job): array
    {
        return $job->data['sources'][$job->data['turn'] ?? 0];
    }

    /** The archive comes into the panel: from GitHub, or from the server where a person put it. */
    private function fetch(Job $job): int
    {
        $source = self::source($job);
        File::ensureDirectoryExists(dirname($job->box()));
        if (isset($source['arrival'])) {
            $path = ServerFiles::ARRIVALS.'/'.$source['arrival'];
            $size = $this->place->files->size($path) ?? throw new Refused('arrival_gone');
            throw_if($size > self::most(), new Refused('too_big'));
            $to = fopen($job->box(), 'wb');
            try {
                $this->place->files->pour($path, fn (string $piece) => fwrite($to, $piece), 45);
            } finally {
                fclose($to);
            }
            clearstatcache();
            throw_unless(filesize($job->box()) === $size, new Refused('archive'));
        } elseif (! Download::more($source, $job->box(), self::most())) {
            $tries = 1 + (int) ($job->data['tries'] ?? 0);
            $have = is_file($job->box()) ? (int) filesize($job->box()) : 0;
            // While something comes it goes on at once. If not, it asks less and less often, for about ten minutes.
            $still = $have > ($job->data['have'] ?? 0) ? 0 : 1 + (int) ($job->data['still'] ?? 0);
            if ($tries > 60 || $still > 25) {
                Log::warning('[garrysmod] The download did not come: '.(Download::$last ?? 'no reason named'));
                throw new Refused('unreachable');
            }
            $this->remember($job, ['tries' => $tries, 'still' => $still, 'have' => $have]);

            return 1 + 2 * $still;
        }
        $plan = Pack::plan(Pack::entries($job->box()), (string) ($source['said'] ?? $source['name']), $source['as'] ?? null);
        $this->remember($job, ['plans' => [...($job->data['plans'] ?? []), $plan], 'folder' => $job->data['folder'] ?? Changes::folder(), 'tries' => null, 'still' => null, 'have' => null]);

        return $this->next($job);
    }

    private function send(Job $job): int
    {
        // Under one name that stays, so that a step that runs again finds what the first one sent.
        $to = $job->data['folder'].'/new.zip';
        $this->place->files->send($job->box(), $to, 45);
        clearstatcache();
        throw_unless($this->place->files->size($to) === filesize($job->box()), new Refused('archive'));

        return $this->next($job);
    }

    private function unpack(Job $job): int
    {
        $files = $this->place->files;
        $turn = $job->data['turn'] ?? 0;
        $stage = $job->data['folder']."/new/$turn";
        $plan = $job->data['plans'][$turn];
        if (! isset($job->data['unpacking'])) {
            $files->folder($stage);
            $this->remember($job, ['unpacking' => time()]);
            try {
                $told = $files->unpack($job->data['folder'].'/new.zip', $stage);
            } catch (DaemonConnectionException $problem) {
                // Nothing is being unpacked: asked again, not waited for.
                $this->remember($job, ['unpacking' => null]);
                throw_if(ServerFiles::refused($problem), new Refused('archive'));
                throw $problem;
            }
            if (! $told) {
                return 5;
            }
        }
        // The node goes on by itself after we stopped waiting. All is there once every file has its size.
        $files->fresh();
        $there = $files->tree($stage, [], 14);
        if (count($there) < $plan['count'] || array_sum($there) < $plan['size']) {
            throw_if(time() - $job->data['unpacking'] > 600, new Refused('archive'));

            return 5;
        }
        $files->remove($job->data['folder'].'/new.zip');
        File::delete($job->box());
        $source = self::source($job);
        isset($source['arrival']) && $files->has(ServerFiles::ARRIVALS.'/'.$source['arrival']) && $files->remove(ServerFiles::ARRIVALS.'/'.$source['arrival']);
        if (isset($job->data['sources'][$turn + 1])) {
            $this->remember($job, ['turn' => $turn + 1, 'unpacking' => null]);
            $job->step = 'fetch';
            $job->save();

            return 0;
        }

        return $this->next($job);
    }

    /** Whoever plays hears of it: at once with some seconds to go, or minutes before, again and again. */
    private function warn(Job $job): int
    {
        if (($job->data['live'] ?? false) || $this->console->state() !== 'running') {
            return $this->next($job);
        }
        $minutes = (int) ($job->data['minutes'] ?? 0);
        $game = new Game($this->place, $this->console);
        if (! isset($job->data['told'])) {
            $empty = rescue(fn (): bool => $game->look(true)['status']['humans'] === 0, false, false);
            // Nobody has to be warned. A planned one still keeps to its time.
            if ($empty && ! ($job->data['planned'] ?? false)) {
                return $this->next($job);
            }
            $this->remember($job, ['told' => [], 'empty' => $empty, 'at' => $job->data['at'] ?? time() + ($minutes > 0 ? $minutes * 60 : 10)]);
        }
        $left = $job->data['at'] - time();
        if ($left <= 0) {
            return $this->next($job);
        }
        $leads = array_values(array_filter(Keep::LEADS, fn (int $lead): bool => $lead <= max(1, $minutes)));
        // The nearest of those that are due. What was missed before it is not said any more.
        $due = $minutes === 0 ? 0 : array_find(array_reverse($leads), fn (int $lead): bool => $left <= $lead * 60 + 5);
        if ($due !== null && ! in_array($due, $job->data['told'], true)) {
            $this->remember($job, ['told' => $minutes === 0 ? [0] : array_values(array_filter($leads, fn (int $lead): bool => $lead >= $due))]);
            $job->data['empty'] || rescue(fn () => $game->say(self::words($job, $due)), report: false);
        }

        return max(1, min(20, $left));
    }

    /** A person's own words; {minutes} stands for the time that is left. */
    public static function words(Job $job, int $minutes): string
    {
        $own = Game::clean((string) ($job->data['message'] ?? ''));
        $language = $job->user()?->language ?? 'en';

        return $minutes === 0 ? (string) trans('ext-garrysmod::game.now', [], $language)
            : ($own === '' ? trans_choice('ext-garrysmod::game.restart', $minutes, ['count' => $minutes], $language) : str_replace('{minutes}', (string) $minutes, $own));
    }

    private function stop(Job $job): int
    {
        if (($job->data['live'] ?? false) || $this->console->state() === 'offline') {
            return $this->next($job);
        }
        if (! isset($job->data['stopping'])) {
            $this->power->send($this->server, 'stop');
            $this->remember($job, ['stopping' => time()]);
        }
        throw_if(time() - $job->data['stopping'] > self::STOP, new Refused('stubborn'));

        return 3;
    }

    private function place(Job $job): int
    {
        throw_if(! ($job->data['live'] ?? false) && $this->console->state() !== 'offline', new Refused('running'));
        $folder = $job->data['folder'];
        $files = $this->place->files;
        $put = $names = [];
        $before = Keep::of($this->server)->data['from'] ?? [];
        $from = [];
        foreach ($job->data['plans'] as $turn => $plan) {
            foreach ($plan['put'] as $one => $to) {
                $put[rtrim("$folder/new/$turn/$one", '/')] = $to;
            }
            $source = $job->data['sources'][$turn];
            foreach ([...$plan['names'], ...$plan['modes']] as $name) {
                $names[] = $name;
                $now = array_filter(['repo' => $source['repo'] ?? null, 'tag' => $source['tag'] ?? null, 'source' => ($source['source'] ?? false) ? '1' : null]) + ['at' => (string) time()];
                $from[] = ['what' => $name, 'before' => $before[$name] ?? null, 'now' => $now];
            }
        }
        $about = ['name' => $job->data['about']['name'] ?? implode(', ', $names), 'tag' => $job->data['about']['tag'] ?? '', 'from' => $from];
        // A step that was cut off right after the change does not change anything twice.
        $made = Change::query()->where(['server_id' => $this->server->id, 'folder' => $folder, 'kind' => $job->kind, 'done' => true])->exists();
        if (! $made) {
            Changes::apply($this->place, $job->user(), $job->kind, 'addons', Pack::moves($files, $put, $folder), [], $about, $folder, false, true);
            foreach ($from as $one) {
                Keep::from($this->server, $one['what'], $one['now']);
            }
        }
        // What was not needed from the archive.
        $files->fresh();
        $files->has("$folder/new") && rescue(fn () => $files->remove("$folder/new"), report: false);
        isset($job->data['mode']) && $this->place->start->put('gamemode', $job->data['mode'], $job->user());
        $this->remember($job, ['about' => ['name' => $about['name'], 'tag' => $about['tag'], 'left' => array_sum(array_column($job->data['plans'], 'left')), 'modes' => array_merge(...array_column($job->data['plans'], 'modes'))]]);

        return $this->next($job);
    }

    /** Packs the data of the server into one archive in our folder. */
    private function copy(Job $job): int
    {
        $files = $this->place->files;
        $copies = new Copies($this->place);
        $s = $job->data['s'] ?? [];
        $made = fn (): array => array_values(array_filter(array_map(strval(...), array_keys($files->in(Place::GAME))), fn (string $name): bool => str_ends_with($name, '.tar.gz')));
        if (isset($s['stamp']) && $files->size(Copies::AT."/$s[stamp]/".Copies::ARCHIVE) === $s['seen']) {
            return $this->sign($job, $copies);
        }
        if (! isset($s['packing'])) {
            $parts = $copies->parts();
            if ($parts === []) {
                // Before a planned restart there may simply be nothing yet.
                throw_if($job->kind === 'copy', new Refused('no_data'));

                return $this->next($job);
            }
            $mark = $copies->mark();
            $s = ['parts' => $parts, 'before' => $made(), 'mark' => $mark, 'db' => $files->size(Place::DB), 'packing' => time()] + $s;
            $this->remember($job, ['s' => $s]);
            try {
                $files->pack(Place::GAME, $parts);
            } catch (DaemonConnectionException $problem) {
                // Nothing is being packed: asked again, not waited for with the server off.
                $this->remember($job, ['s' => array_diff_key($s, ['packing' => 0])]);
                throw $problem;
            }
        }
        $files->fresh();
        $new = array_values(array_diff($made(), $s['before']));
        $size = $new === [] ? 0 : (int) $files->size(Place::GAME."/$new[0]");
        if ($size === 0 || $size !== ($s['seen'] ?? null)) {
            throw_if(time() - $s['packing'] > 3600, new Refused('copy_failed'));
            $this->remember($job, ['s' => ['seen' => $size] + $s]);

            return 2;
        }
        if ($s['mark'] !== $copies->mark()) {
            // The game wrote in between: such a copy of the database may hold two different moments.
            $files->remove(Place::GAME."/$new[0]");
            throw_if(($s['again'] ?? 0) >= 6, new Refused('restless'));
            $this->remember($job, ['s' => ['again' => ($s['again'] ?? 0) + 1]]);

            return 2;
        }
        // Known before the archive moves: a step that breaks off after that finds it there.
        $stamp = $s['stamp'] ?? Copies::stamp();
        $this->remember($job, ['s' => ['stamp' => $stamp] + $s]);
        $files->folder(Copies::AT."/$stamp");
        $files->move([['from' => Place::GAME."/$new[0]", 'to' => Copies::AT."/$stamp/".Copies::ARCHIVE]]);

        return $this->sign($job, $copies);
    }

    /** The note beside the archive. Without it nobody sees the copy. */
    private function sign(Job $job, Copies $copies): int
    {
        $s = $job->data['s'];
        $copies->sign($s['stamp'], $job->data['why'] ?? 'hand', $job->user()?->username, $s['seen'], $s['db'], $s['parts']);
        rescue(fn () => $copies->tidy((int) (new ExtensionSettings('garrysmod')->get('kept') ?? 10)), report: false);

        return $this->next($job);
    }

    /** Unpacks a copy beside the server, so that it is known to be whole before anything is stopped. */
    private function open(Job $job): int
    {
        $files = $this->place->files;
        $note = (new Copies($this->place))->note($job->data['copy']) ?? throw new Refused('gone');
        $path = Copies::AT.'/'.$job->data['copy'].'/'.Copies::ARCHIVE;
        $folder = $job->data['folder'] ?? Changes::folder();
        if (! isset($job->data['unpacking'])) {
            throw_unless($files->size($path) === $note['size'], new Refused('copy_broken'));
            $this->remember($job, ['folder' => $folder]);
            $files->folder("$folder/new");
            $this->remember($job, ['unpacking' => time()]);
            try {
                $told = $files->unpack($path, "$folder/new");
            } catch (DaemonConnectionException $problem) {
                $this->remember($job, ['unpacking' => null]);
                throw_if(ServerFiles::refused($problem), new Refused('copy_broken'));
                throw $problem;
            }
            $this->remember($job, ['told' => null, 'answered' => $told]);
        }
        $files->fresh();
        if (! $job->data['answered']) {
            // Without a word from the node it is finished when nothing grows any more.
            $tree = md5(json_encode($files->tree("$folder/new", [], 12), JSON_INVALID_UTF8_SUBSTITUTE) ?: '');
            if ($tree !== ($job->data['seen'] ?? null)) {
                throw_if(time() - $job->data['unpacking'] > 3600, new Refused('copy_broken'));
                $this->remember($job, ['seen' => $tree]);

                return 8;
            }
        }
        throw_unless(array_all($note['parts'], fn (string $one): bool => $files->has("$folder/new/$one")) && (! in_array('sv.db', $note['parts'], true) || $files->size("$folder/new/sv.db") === $note['db']), new Refused('copy_broken'));
        $this->remember($job, ['parts' => $note['parts'], 'seen' => null]);

        return $this->next($job);
    }

    /** What the server has now goes aside, the copy takes its place. That is a change like any other, so it can be taken back. */
    private function back(Job $job): int
    {
        throw_if($this->console->state() !== 'offline', new Refused('running'));
        $files = $this->place->files;
        $folder = $job->data['folder'];
        if (! Change::query()->where(['server_id' => $this->server->id, 'folder' => $folder, 'kind' => 'back_data', 'done' => true])->exists()) {
            // A journal of the old database would be played into the new one.
            $old = array_values(array_filter([...$job->data['parts'], ...(in_array('sv.db', $job->data['parts'], true) ? ['sv.db-journal', 'sv.db-wal', 'sv.db-shm'] : [])], fn (string $one): bool => $files->has(Place::GAME."/$one")));
            Changes::apply($this->place, $job->user(), 'back_data', 'data', [
                array_map(fn (string $one): array => ['from' => Place::GAME."/$one", 'to' => "$folder/old/$one"], $old),
                array_map(fn (string $one): array => ['from' => "$folder/new/$one", 'to' => Place::GAME."/$one"], $job->data['parts']),
            ], [], ['name' => $job->data['about']['name'] ?? ''], $folder, true, true);
        }

        return $this->next($job);
    }

    private function start(Job $job): int
    {
        if (! ($job->data['start'] ?? false) || ($job->data['live'] ?? false)) {
            return $this->next($job);
        }
        if (! isset($job->data['starting'])) {
            $this->power->send($this->server, 'start');
            $this->remember($job, ['starting' => time()]);

            return 3;
        }
        // A busy node says "offline" for a while after it was told to start.
        if (time() - $job->data['starting'] < 60 && rescue(fn (): string => $this->console->state(), 'offline', false) === 'offline') {
            return 3;
        }

        return $this->next($job);
    }

    private function next(Job $job): int
    {
        $steps = $job->data['steps'];
        $next = $steps[array_search($job->step, $steps, true) + 1] ?? null;
        if ($next === null) {
            $job->status = 'done';
            Activity::event("server:garrysmod.$job->kind")->subject($this->server)->property(['name' => (string) ($job->data['about']['name'] ?? ''), 'tag' => (string) ($job->data['about']['tag'] ?? '')])->log();
        } else {
            $job->step = $next;
        }
        $job->save();

        return 0;
    }

    /** What was stopped for this is started again. */
    private function fail(Job $job, string $why): void
    {
        // While the game is still off. If the node does not let it happen, the planner goes on trying.
        rescue(fn () => Changes::mend($this->server), report: false);
        if (isset($job->data['stopping']) && ($job->data['start'] ?? false) && $job->step !== 'start') {
            rescue(function (): void {
                $this->console->state() === 'offline' && $this->power->send($this->server, 'start');
            });
        }
        $job->status = 'failed';
        $job->note = $why;
        $job->save();
        Activity::event("server:garrysmod.failed_$job->kind")->subject($this->server)->property(['name' => (string) ($job->data['about']['name'] ?? '')])->log();
        $this->tidy($job);
    }

    /** What a job that ended early leaves behind: the archive here, and the folder there unless a change needs it. */
    public function tidy(Job $job): void
    {
        File::delete($job->box());
        $folder = $job->data['folder'] ?? null;
        $server = $job->server();
        if ($folder !== null && $server !== null && ! Change::query()->where(['server_id' => $server->id, 'folder' => $folder])->exists()) {
            rescue(function () use ($server, $folder): void {
                $files = new ServerFiles($server);
                $files->has($folder) && $files->remove($folder);
            }, report: false);
        }
    }

    private function remember(Job $job, array $more): void
    {
        $data = array_filter($more + $job->data, fn (mixed $value): bool => $value !== null);
        if ($data !== $job->data) {
            $job->data = $data;
            $job->save();
        }
    }
}
