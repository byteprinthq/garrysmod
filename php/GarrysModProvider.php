<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class GarrysModProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-garrysmod::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'maps', 'players', 'settings', 'addons', 'admins', 'data', 'restart'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
            Setting::make('online', 'online', true, ['boolean'])->field('toggle')->label($say('online'))->help($say('online_help')),
            Setting::make('largest', 'largest', 300, ['integer', 'between:1,2000'])->field('number')->label($say('largest'))->help($say('largest_help')),
            Setting::make('copies', 'copies', 20, ['integer', 'between:3,100'])->field('number')->label($say('copies'))->help($say('copies_help')),
            Setting::make('kept', 'kept', 10, ['integer', 'between:1,100'])->field('number')->label($say('kept'))->help($say('kept_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.garrysmod.view', $server) && Place::fits($server)]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Only when there is something: a panel that does not use it runs nothing.
            $schedule->call(Watch::tick(...))->everyMinute()->name('garrysmod:watch')->withoutOverlapping(5)->when(Watch::waits(...));
        });
        // A server that goes takes what we know about it along.
        Server::deleted(static function (Server $server): void {
            rescue(function () use ($server): void {
                foreach (['jobs', 'changes', 'servers'] as $table) {
                    DB::table("garrysmod_$table")->where('server_id', $server->id)->delete();
                }
            });
        });
        // The panel deletes our files before it says "removed": what clears up must need none of our classes.
        Event::listen(static function (ExtensionRemoved $event): void {
            if ($event->identifier !== 'garrysmod') {
                return;
            }
            foreach (['jobs', 'changes', 'servers'] as $table) {
                Schema::dropIfExists("garrysmod_$table");
            }
            DB::table('migrations')->where('migration', '2026_12_28_200000_create_garrysmod_tables')->delete();
            File::deleteDirectory(storage_path('app/garrysmod'));
        });
    }
}
