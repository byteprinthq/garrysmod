<?php

declare(strict_types=1);

namespace GarrysMod;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Whether a server runs Garry's Mod, and where on it things lie. Paths are seen from the root of the server, without a slash in front. */
final readonly class Place
{
    public const string GAME = 'garrysmod';

    public const string CFG = self::GAME.'/cfg/server.cfg';

    public const string ADDONS = self::GAME.'/addons';

    /** Beside the folder the game looks into: what is switched off waits here. */
    public const string OFF = self::GAME.'/addons_off';

    public const string MODES = self::GAME.'/gamemodes';

    public const string MAPS = self::GAME.'/maps';

    public const string DB = self::GAME.'/sv.db';

    public const string DOWNLOADS = self::GAME.'/lua/autorun/server/gmod_panel_downloads.lua';

    public const string SINGLES = self::GAME.'/cfg/srcds_workshop_ids.txt';

    public const string BANS = self::GAME.'/cfg/banned_user.cfg';

    public const string ERRORS = self::GAME.'/lua_errors_server.txt';

    public const string LOG = self::GAME.'/console.log';

    /** ULib and ULX in the Workshop, as their own pages on GitHub name them. */
    public const array WORKSHOP = ['ulib' => '557962238', 'ulx' => '557962280'];

    private function __construct(public Server $server, public ServerFiles $files, public Start $start) {}

    /** The menu of every server asks this, so nothing here asks the node. */
    public static function fits(Server $server): bool
    {
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('garrysmod')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($server->egg->name), $chosen, true);
        }

        return preg_match('/-game\s+["\']?garrysmod\b/i', (string) $server->startup) === 1
            || preg_match('/\bgarry\W{0,2}s[ -]?mod\b|\bg-?mod\b/iu', $server->egg->name) === 1
            || Start::of($server)->said('SRCDS_APPID') === '4020';
    }

    public static function of(Server $server): self
    {
        throw_unless(self::fits($server), new Refused('game', 404));

        return new self($server, new ServerFiles($server), Start::of($server));
    }

    /** "2026.09.22" as the game itself writes it. */
    public function version(): ?string
    {
        return preg_match('/^\s*PatchVersion\s*=\s*([\d.]{3,20})/mi', $this->files->text(self::GAME.'/steam.inf', 10_000) ?? '', $part) === 1 ? $part[1] : null;
    }

    public function collection(): ?string
    {
        $said = $this->start->value('host_workshop_collection');

        return $said !== null && preg_match('/^\d{6,20}$/D', $said) === 1 ? $said : null;
    }

    /** Where ULib or ULX comes from; null: it is not there as far as anybody can see. @return 'folder'|'workshop'|null */
    public function has(string $what): ?string
    {
        foreach ($this->files->in(self::ADDONS) as $name => $one) {
            if ($one['folder'] && preg_match("/^$what(?:-(?:master|main))?$/iD", (string) $name) === 1) {
                return 'folder';
            }
        }
        $id = $this->collection();
        if (in_array(self::WORKSHOP[$what], [...Workshop::singles($this->files->text(self::SINGLES)) ?? [], ...($id === null ? [] : Steam::known($id))], true)) {
            return 'workshop';
        }
        // Its data says that it was there once, not that it still is: that stays when the addon is deleted. So the collection is asked.
        if ($id === null || ! $this->files->has(self::GAME."/data/$what")) {
            return null;
        }
        $in = Release::allowed() ? rescue(fn (): ?array => Steam::collection($id), null, false) : (Steam::known($id) ?: null);

        return $in === null || in_array(self::WORKSHOP[$what], $in, true) ? 'workshop' : null;
    }

    public function ulx(): bool
    {
        return $this->has('ulx') !== null && $this->has('ulib') !== null;
    }

    /** Game modes on the server: its own folder and those that came with an addon. @return list<array{name: string, title: string, from: ?string, stock: bool}> */
    public function modes(): array
    {
        $all = [];
        foreach ($this->files->in(self::MODES) as $name => $one) {
            if ($one['folder'] && preg_match(Maps::MODE, (string) $name) === 1 && ! in_array($name, ['base', 'content'], true)) {
                $all[(string) $name] = ['name' => (string) $name, 'title' => $this->title(self::MODES."/$name", (string) $name), 'from' => null, 'stock' => in_array($name, ['sandbox', 'terrortown'], true)];
            }
        }
        foreach (array_slice(array_filter($this->files->in(self::ADDONS), fn (array $one): bool => $one['folder']), 0, 200) as $addon => $one) {
            foreach ($this->files->in(self::ADDONS."/$addon/gamemodes") as $name => $mode) {
                if ($mode['folder'] && preg_match(Maps::MODE, (string) $name) === 1 && $this->files->has(self::ADDONS."/$addon/gamemodes/$name/gamemode")) {
                    $all[(string) $name] ??= ['name' => (string) $name, 'title' => $this->title(self::ADDONS."/$addon/gamemodes/$name", (string) $name), 'from' => (string) $addon, 'stock' => false];
                }
            }
        }
        ksort($all, SORT_NATURAL);

        return array_values($all);
    }

    private function title(string $folder, string $name): string
    {
        return match ($name) {
            'sandbox' => 'Sandbox', 'terrortown' => 'Trouble in Terrorist Town',
            default => preg_match('/"title"\s+"([^"\r\n]{1,80})"/i', $this->files->text("$folder/$name.txt", 60_000) ?? '', $part) === 1 ? mb_scrub($part[1]) : $name,
        };
    }
}
