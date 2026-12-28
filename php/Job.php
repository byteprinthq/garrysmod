<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Long work, step by step: fetch, check, send, unpack, stop, put in place, start.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $status
 * @property string $step
 * @property string|null $note
 * @property int $tick
 * @property array<string, mixed> $data
 * @property \Carbon\CarbonInterface $created_at
 * @property \Carbon\CarbonInterface $updated_at
 */
final class Job extends Model
{
    protected $attributes = ['tick' => 0];

    protected $table = 'garrysmod_jobs';

    protected $guarded = [];

    protected $casts = ['data' => 'array'];

    public function server(): ?Server
    {
        return Server::query()->find($this->server_id);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    public static function running(Server $server): ?self
    {
        return self::query()->where('server_id', $server->id)->where('status', 'running')->first();
    }

    /** What may still be called off: nothing is stopped or changed yet. */
    public function cancellable(): bool
    {
        return $this->status === 'running' && in_array($this->step, ['fetch', 'send', 'unpack', 'open', 'warn'], true);
    }

    /** The archive while it is in the panel. */
    public function box(): string
    {
        return storage_path("app/garrysmod/$this->id.bin");
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        clearstatcache();
        $size = (int) ($this->data['sources'][$this->data['turn'] ?? 0]['size'] ?? 0);

        return ['id' => $this->id, 'kind' => $this->kind, 'status' => $this->status, 'step' => $this->step, 'note' => $this->note, 'about' => (object) ($this->data['about'] ?? []), 'area' => $this->data['area'] ?? 'addons', 'until' => $this->step === 'warn' ? $this->data['at'] ?? null : null, 'cancellable' => $this->cancellable(), 'at' => $this->created_at->toAtomString(),
            'percent' => $this->status === 'running' && $this->step === 'fetch' && $size > 0 && is_file($this->box()) ? min(99, intdiv(100 * (int) filesize($this->box()), $size)) : null];
    }
}
