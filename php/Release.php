<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** Releases and source archives on GitHub. Asked by the panel, never by the browser, and only after somebody pressed something. */
final class Release
{
    /** What the page offers by itself, from the projects of its makers. */
    public const array READY = ['ulib' => 'TeamUlysses/ulib', 'ulx' => 'TeamUlysses/ulx', 'darkrp' => 'FPtje/DarkRP', 'darkrpmodification' => 'FPtje/darkrpmodification'];

    public static function allowed(): bool
    {
        return (bool) (new ExtensionSettings('garrysmod')->get('online') ?? true);
    }

    /** "https://github.com/owner/repo", also with /releases/tag/... behind it. @return array{string, ?string}|null */
    public static function address(string $typed): ?array
    {
        return preg_match('~^https://github\.com/([\w-]{1,60}/[\w.-]{1,100}?)(?:\.git)?(?:/releases(?:/latest|/tag/([\w.+-]{1,100}))?)?/?$~D', trim($typed), $part) === 1 && ! str_contains($part[1], '..') ? [$part[1], $part[2] ?? null] : null;
    }

    private static function ask(string $path): mixed
    {
        throw_unless(self::allowed(), new Refused('online_off', 403));
        $key = 'garrysmod:hub:'.hash('sha256', $path);
        $known = Cache::get($key);
        if ($known !== null) {
            return $known ?: null;
        }
        $url = "https://api.github.com/repos/$path";
        try {
            $answer = Outside::to($url, 15, 8_000_000)->acceptJson()->get($url);
        } catch (Throwable) {
            throw new Refused('unreachable', 502);
        }
        throw_if(in_array($answer->status(), [403, 429], true), new Refused('github_busy', 503));
        // 422 is what GitHub says to a name that is no commit, 409 to a project without any.
        $gone = in_array($answer->status(), [404, 409, 422], true);
        throw_unless($gone || $answer->successful(), new Refused('unreachable', 502));
        $found = $gone ? null : $answer->json();
        Cache::put($key, $found ?? false, 900);

        return $found;
    }

    /**
     * The newest release with a zip in it, or the one with this tag. Many projects have none: then only their source is there.
     *
     * @return array{repo: string, tag: ?string, assets: list<array{name: string, size: int, sum: ?string, url: string}>}
     */
    public static function find(string $repo, ?string $tag = null): array
    {
        $said = self::ask("$repo/releases".($tag === null ? '?per_page=10' : '/tags/'.rawurlencode($tag)));
        throw_if($said === null, new Refused('no_release', 404));
        foreach ($tag === null ? (array) $said : [$said] as $one) {
            $name = is_array($one) && ! ($one['draft'] ?? false) ? $one['tag_name'] ?? null : null;
            $assets = is_string($name) && preg_match('/^[\w.+-]{1,100}$/D', $name) === 1 ? self::assets($repo, $one) : [];
            if ($assets !== [] || ($tag !== null && is_string($name))) {
                return ['repo' => $repo, 'tag' => $name, 'assets' => $assets];
            }
        }

        return ['repo' => $repo, 'tag' => null, 'assets' => []];
    }

    /** @param array<string, mixed> $one @return list<array<string, mixed>> */
    private static function assets(string $repo, array $one): array
    {
        $assets = [];
        foreach (is_array($one['assets'] ?? null) ? $one['assets'] : [] as $asset) {
            [$name, $url, $size] = [$asset['name'] ?? null, $asset['browser_download_url'] ?? null, $asset['size'] ?? null];
            if (is_string($name) && is_string($url) && is_int($size) && preg_match('/^[\w.+() -]{1,150}\.zip$/iD', $name) === 1 && str_starts_with(strtolower($url), strtolower("https://github.com/$repo/releases/download/"))) {
                $assets[] = ['name' => $name, 'size' => $size, 'sum' => preg_match('/^sha256:([0-9a-f]{64})$/D', (string) ($asset['digest'] ?? ''), $part) === 1 ? $part[1] : null, 'url' => $url];
            }
        }

        return $assets;
    }

    /** The project itself at its newest state, or at a tag. GitHub writes the number of that state into the archive, which is what it is checked against. @return array<string, mixed> what a job fetches */
    public static function source(string $repo, ?string $tag = null): array
    {
        $said = self::ask("$repo/commits/".rawurlencode($tag ?? 'HEAD'));
        $commit = is_array($said) ? $said['sha'] ?? null : null;
        throw_unless(is_string($commit) && preg_match('/^[0-9a-f]{40}$/D', $commit) === 1, new Refused('no_release', 404));

        return ['name' => basename($repo).'.zip', 'size' => null, 'sum' => null, 'commit' => $commit, 'url' => "https://codeload.github.com/$repo/zip/$commit", 'repo' => $repo, 'tag' => $tag ?? substr($commit, 0, 7), 'source' => true];
    }

    /** The newest name of what was installed before. */
    public static function newest(array $from): ?string
    {
        return ($from['source'] ?? '') === '1' ? self::source($from['repo'])['tag'] : self::find($from['repo'])['tag'];
    }
}
