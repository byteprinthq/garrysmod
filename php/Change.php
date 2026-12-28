<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\User;

/**
 * One change to the files of a server and everything needed to take it back.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $area
 * @property string $folder where the files from before lie
 * @property array{about: array<string, mixed>, moves: list<list<array{from: string, to: string}>>, texts: array<string, array{had: bool, sum: ?string}>, off: bool, big: bool} $data
 * @property bool $done
 * @property bool $undone
 * @property \Carbon\CarbonInterface $created_at
 */
final class Change extends Model
{
    protected $table = 'garrysmod_changes';

    protected $guarded = [];

    protected $casts = ['data' => 'array', 'done' => 'boolean', 'undone' => 'boolean'];

    /** @return array<string, mixed> no path of the server is in it */
    public function shown(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'area' => $this->area, 'about' => (object) array_diff_key($this->data['about'], ['from' => 0]), 'at' => $this->created_at->toAtomString(), 'by' => $this->user_id === null ? null : User::query()->whereKey($this->user_id)->value('username'),
            'undone' => $this->undone, 'off' => $this->data['off']];
    }

    /** What it touched, without our own folder. @return list<string> */
    public function touched(): array
    {
        $moved = array_merge(...array_map(fn (array $some): array => [...array_column($some, 'from'), ...array_column($some, 'to')], $this->data['moves']));

        return array_values(array_unique(array_filter([...$moved, ...array_keys($this->data['texts'])], fn (string $path): bool => ! str_starts_with($path, ServerFiles::OURS.'/'))));
    }

    /** One lies in the other, or they are the same. */
    public function meets(self $other): bool
    {
        return array_any($this->touched(), fn (string $one): bool => array_any($other->touched(), fn (string $two): bool => str_starts_with("$one/", "$two/") || str_starts_with("$two/", "$one/")));
    }
}
