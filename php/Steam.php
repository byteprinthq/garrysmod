<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** Steam's public questions about the Workshop, which need no key. Asked by the panel, never by the browser. Only the numbers of addons are sent. */
final class Steam
{
    private const string AT = 'https://api.steampowered.com/ISteamRemoteStorage/';

    private const int MOST = 500;

    /** @param array<string, int|string> $form @return array<string, mixed> */
    private static function ask(string $what, array $form): array
    {
        throw_unless(Release::allowed(), new Refused('online_off', 403));
        $url = self::AT."$what/v1/";
        try {
            $answer = Outside::to($url, 15, 12_000_000)->asForm()->post($url, $form)->throw()->json('response');
        } catch (Throwable) {
            throw new Refused('steam_silent', 502);
        }

        return is_array($answer) ? $answer : throw new Refused('steam_silent', 502);
    }

    /**
     * Everything in a collection and in the collections inside it.
     *
     * @return list<string>|null null: there is no such collection, or nobody may see it
     */
    public static function collection(string $id, bool $new = false): ?array
    {
        $known = $new ? null : Cache::get("garrysmod:collection:$id");
        if (is_array($known)) {
            return $known;
        }
        $all = [];
        $seen = [$id => true];
        $next = [$id];
        for ($deep = 0; $deep < 4 && $next !== []; $deep++) {
            $form = ['collectioncount' => count($next)];
            foreach ($next as $at => $one) {
                $form["publishedfileids[$at]"] = $one;
            }
            $next = [];
            foreach (self::ask('GetCollectionDetails', $form)['collectiondetails'] ?? [] as $one) {
                if (! is_array($one) || ($one['result'] ?? 0) !== 1) {
                    if ($deep === 0) {
                        return null;
                    }

                    continue;
                }
                foreach (is_array($one['children'] ?? null) ? $one['children'] : [] as $child) {
                    $number = (string) ($child['publishedfileid'] ?? '');
                    if (preg_match('/^\d{1,20}$/D', $number) !== 1 || isset($seen[$number]) || count($seen) > self::MOST) {
                        continue;
                    }
                    $seen[$number] = true;
                    if (($child['filetype'] ?? 0) === 2) {
                        count($next) < 50 && $next[] = $number;
                    } else {
                        $all[] = $number;
                    }
                }
            }
        }
        Cache::put("garrysmod:collection:$id", $all, 86_400);

        return $all;
    }

    /** What was heard about a collection before, without asking. @return list<string> */
    public static function known(string $id): array
    {
        return Cache::get("garrysmod:collection:$id") ?? [];
    }

    /** @param list<string> $ids @return array<string, array<string, mixed>|null> null: gone, hidden, or not for this game */
    public static function items(array $ids, bool $new = false): array
    {
        $all = [];
        foreach ($ids as $id) {
            $known = $new ? null : Cache::get("garrysmod:item:$id");
            $known === null || $all[$id] = $known ?: null;
        }
        foreach (array_chunk(array_values(array_diff($ids, array_map(strval(...), array_keys($all)))), 100) as $some) {
            $form = ['itemcount' => count($some)];
            foreach ($some as $at => $one) {
                $form["publishedfileids[$at]"] = $one;
            }
            foreach (self::ask('GetPublishedFileDetails', $form)['publishedfiledetails'] ?? [] as $one) {
                $id = is_array($one) ? (string) ($one['publishedfileid'] ?? '') : '';
                if (in_array($id, $some, true)) {
                    $all[$id] = self::item($one);
                    Cache::put("garrysmod:item:$id", $all[$id] ?? false, 6 * 3600);
                }
            }
        }

        return $all;
    }

    /** @param array<string, mixed> $one @return array<string, mixed>|null */
    private static function item(array $one): ?array
    {
        if (($one['result'] ?? 0) !== 1 || ($one['consumer_app_id'] ?? 0) !== 4000 || ($one['banned'] ?? 0) !== 0) {
            return null;
        }
        $tags = array_filter(array_map(fn (mixed $tag): mixed => is_array($tag) ? $tag['tag'] ?? null : null, is_array($one['tags'] ?? null) ? $one['tags'] : []), is_string(...));

        return ['title' => mb_substr(mb_scrub((string) ($one['title'] ?? '')), 0, 160), 'size' => (int) ($one['file_size'] ?? 0), 'text' => self::plain((string) ($one['description'] ?? '')), 'updated' => (int) ($one['time_updated'] ?? 0),
            'tags' => array_slice(array_values(array_filter(array_map(fn (string $tag): string => mb_substr($tag, 0, 30), $tags), fn (string $tag): bool => strtolower($tag) !== 'addon')), 0, 5)];
    }

    /** The first words of a description, without its marks and addresses. */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace(['~\[img\].*?\[/img\]~is', '~\[/?[a-z*][^\]]{0,300}\]~i', '~https?://\S+~i', '/\s+/u'], ['', ' ', '', ' '], mb_substr(mb_scrub($text), 0, 4000));
        $text = trim($text);

        return mb_strlen($text) > 220 ? rtrim(mb_substr($text, 0, 217)).'...' : $text;
    }
}
