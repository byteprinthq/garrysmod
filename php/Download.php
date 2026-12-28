<?php

declare(strict_types=1);

namespace GarrysMod;

use Throwable;

/** Fetches an archive from GitHub in pieces, so that a slow line never holds a worker, and checks it against the sum GitHub names. */
final class Download
{
    private const array HOSTS = ['github.com', 'codeload.github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'];

    private const int SECONDS = 35;

    /** Why the last piece did not come, for the log of the panel. */
    public static ?string $last = null;

    /** @param array<string, mixed> $source url, size, sum @return bool true: it is all here and right */
    public static function more(array $source, string $path, int $most): bool
    {
        if ($source['size'] === null) {
            return self::whole($source, $path, $most);
        }
        throw_if($source['size'] > $most, new Refused('too_big'));
        clearstatcache();
        $have = is_file($path) ? (int) filesize($path) : 0;
        if ($have < $source['size']) {
            self::piece($source['url'], $path, $have, $source['size']);
            clearstatcache();
            $have = is_file($path) ? (int) filesize($path) : 0;
        }
        if ($have < $source['size']) {
            return false;
        }
        if ($have !== $source['size'] || ($source['sum'] !== null && ! hash_equals($source['sum'], (string) hash_file('sha256', $path)))) {
            unlink($path);
            throw new Refused('sum');
        }

        return true;
    }

    /** The source of a project is packed while it is sent: nobody says how long it is, so it comes in one go or again. */
    private static function whole(array $source, string $path, int $most): bool
    {
        is_file($path) && unlink($path);
        self::piece($source['url'], $path, 0, $most);
        clearstatcache();
        if (self::$last !== null || ! is_file($path)) {
            is_file($path) && unlink($path);

            return false;
        }
        // GitHub writes the number of the state into the archive: another one is not what was asked for.
        $zip = new \ZipArchive;
        $said = $zip->open($path, \ZipArchive::RDONLY) === true ? (string) $zip->getArchiveComment() : '';
        if (isset($source['commit']) && ! hash_equals($source['commit'], $said)) {
            unlink($path);
            throw new Refused('sum');
        }

        return true;
    }

    private static function piece(string $url, string $path, int $have, int $size): void
    {
        self::$last = null;
        $until = microtime(true) + self::SECONDS;
        for ($hop = 0; $hop < 5; $hop++) {
            throw_unless(in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), self::HOSTS, true), new Refused('unreachable'));
            $file = fopen($path, 'ab');
            try {
                $answer = Outside::to($url, max(5, (int) ($until - microtime(true))))->withHeaders($have > 0 ? ['Range' => "bytes=$have-"] : [])->withOptions([
                    'sink' => $file,
                    // Only what is announced is taken, also from somebody who sends without end.
                    'progress' => function (mixed $all, mixed $now) use ($have, $size): void {
                        throw_if($now > $size - $have + 65_536, new Refused('too_big'));
                    },
                ])->get($url);
                $status = $answer->status();
            } catch (Refused $problem) {
                throw $problem;
            } catch (Throwable $problem) {
                // Broken off or too slow: what came stays, the next step goes on from there.
                self::$last = $problem->getMessage();

                return;
            } finally {
                is_resource($file) && fclose($file);
            }
            if ($status === 206 || ($status === 200 && $have === 0)) {
                return;
            }
            // Whatever else came, a page that sends us on for one, is not part of the archive.
            $file = fopen($path, 'r+b');
            ftruncate($file, $status === 200 ? 0 : $have);
            fclose($file);
            if (! in_array($status, [301, 302, 303, 307, 308], true)) {
                self::$last = "$url answered $status.";
                throw_if($status >= 400 && $status < 500, new Refused('unreachable'));

                return;
            }
            $url = (string) $answer->header('Location');
        }
        throw new Refused('unreachable');
    }
}
