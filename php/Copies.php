<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Str;

/**
 * Copies of garrysmod/data and sv.db: what players have, money, ranks, bans, everything addons keep. Each is one archive in our folder with a note
 * beside it that says what has to be in it.
 */
final readonly class Copies
{
    public const string AT = ServerFiles::OURS.'/copies';

    public const string STAMP = '/^\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d-[0-9a-f]{4}$/D';

    public const string ARCHIVE = 'data.tar.gz';

    public function __construct(private Place $place) {}

    public static function stamp(): string
    {
        return gmdate('Y-m-d_H-i-s').'-'.Str::lower(bin2hex(random_bytes(2)));
    }

    /** What there is to copy. @return list<string> */
    public function parts(): array
    {
        $in = $this->place->files->in(Place::GAME);

        return array_values(array_filter(['data', 'sv.db'], fn (string $name): bool => isset($in[$name]) && $in[$name]['folder'] === ($name === 'data')));
    }

    /** @return array{at: string, why: string, by: ?string, size: int, db: ?int, parts: list<string>}|null null: none, or one that is not whole */
    public function note(string $stamp): ?array
    {
        throw_unless(preg_match(self::STAMP, $stamp) === 1, new Refused('gone', 404));
        $note = json_decode($this->place->files->text(self::AT."/$stamp/note.json", 20_000) ?? '', true, 4);
        // The file lies where people can write: it is not believed.
        if (! is_array($note) || ! is_int($note['size'] ?? null) || ! is_array($note['parts'] ?? null) || ($parts = array_values(array_intersect(['data', 'sv.db'], $note['parts']))) === []) {
            return null;
        }

        return ['at' => is_string($note['at'] ?? null) && strtotime($note['at']) !== false ? $note['at'] : gmdate('c', 0), 'why' => in_array($note['why'] ?? null, ['hand', 'plan'], true) ? $note['why'] : 'hand',
            'by' => is_string($note['by'] ?? null) ? mb_substr($note['by'], 0, 100) : null, 'size' => $note['size'], 'db' => is_int($note['db'] ?? null) ? $note['db'] : null, 'parts' => $parts];
    }

    /** @return list<array<string, mixed>> the newest first */
    public function all(): array
    {
        $all = [];
        foreach (array_keys($this->place->files->in(self::AT)) as $stamp) {
            if (preg_match(self::STAMP, (string) $stamp) === 1 && ($note = $this->note((string) $stamp)) !== null) {
                $all[] = ['id' => (string) $stamp, 'whole' => $this->place->files->size(self::AT."/$stamp/".self::ARCHIVE) === $note['size']] + $note;
            }
        }
        usort($all, fn (array $one, array $two): int => $two['id'] <=> $one['id']);

        return $all;
    }

    /** @param list<string> $parts */
    public function sign(string $stamp, string $why, ?string $by, int $size, ?int $db, array $parts): void
    {
        $this->place->files->write(self::AT."/$stamp/note.json", json_encode(['at' => gmdate('c'), 'why' => $why, 'by' => $by, 'size' => $size, 'db' => $db, 'parts' => $parts], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Copies made by planned restarts, over the number the owner of the panel chose. Those made by hand stay. */
    public function tidy(int $most): void
    {
        $old = array_slice(array_values(array_filter($this->all(), fn (array $copy): bool => $copy['why'] === 'plan')), max(1, $most));
        $old === [] || $this->place->files->remove(...array_map(fn (array $copy): string => self::AT."/$copy[id]", $old));
    }

    /** The two files of the database: they must not change while it is copied. */
    public function mark(): string
    {
        $this->place->files->fresh();

        return json_encode(array_map(fn (string $name): ?array => $this->place->files->in(Place::GAME)[$name] ?? null, ['sv.db', 'sv.db-journal', 'sv.db-wal']), JSON_INVALID_UTF8_SUBSTITUTE) ?: '';
    }
}
