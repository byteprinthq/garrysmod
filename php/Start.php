<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** The start command: what it says about a value, and the variable of the egg behind it. */
final readonly class Start
{
    /**
     * @param  array<string, string>  $values  name of a variable => value
     * @param  array<string, EggVariable>  $variables
     */
    private function __construct(private Server $server, private string $command, private array $values, private array $variables) {}

    public static function of(Server $server): self
    {
        $values = $variables = [];
        foreach ($server->resolvedVariables() as $variable) {
            $values[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
            $variables[$variable->env_variable] = $variable;
        }

        return new self($server, (string) $server->startup, $values, $variables);
    }

    public function said(string $variable): ?string
    {
        return $this->values[$variable] ?? null;
    }

    /** What stands behind "+map" or "-map", with the {{NAMES}} still in it. Null: it is not there. */
    public static function option(string $command, string $name): ?string
    {
        return preg_match('/(?:^|\s)[+-]'.preg_quote($name, '/').'\s+(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/i', $command, $part, PREG_UNMATCHED_AS_NULL) === 1 ? $part[1] ?? $part[2] ?? $part[3] : null;
    }

    public function value(string $name): ?string
    {
        $template = self::option($this->command, $name);

        return $template === null ? null : (string) preg_replace_callback('/\{\{\s*(\w+)\s*\}\}|\$\{?(\w+)\}?/', fn (array $part): string => $this->values[$part[1] ?: $part[2]] ?? '', $template);
    }

    /** The one variable that decides this value; null when the start command says it itself, or says nothing. */
    private function variable(string $name): ?EggVariable
    {
        return preg_match('/^\{\{\s*(\w+)\s*\}\}$/D', self::option($this->command, $name) ?? '', $part) === 1 ? $this->variables[$part[1]] ?? null : null;
    }

    /** May this person change it? A value the owner of the panel keeps for themselves stays theirs. */
    public function open(string $name, ?User $user): bool
    {
        $variable = $this->variable($name);

        return $variable !== null && $user !== null && $user->can('startup.update', $this->server) && ($user->root_admin || $variable->user_editable);
    }

    /** False: the egg does not take this value, or this person may not change it. */
    public function put(string $name, string $value, ?User $user): bool
    {
        $variable = $this->variable($name);
        if (! $this->open($name, $user) || Validator::make(['value' => $value], ['value' => $variable->rules])->fails()) {
            return false;
        }
        app(UpdatesServerVariable::class)->update($this->server, $variable->id, $value);

        return true;
    }
}
