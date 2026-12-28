<?php

declare(strict_types=1);

namespace GarrysMod;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class AdminsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'admins', ...self::READ);
        [$ulib, $ulx] = [$place->has('ulib'), $place->has('ulx')];
        $answer = ['state' => (new Console($server))->state(), 'online' => Release::allowed(), 'ulib' => $ulib, 'ulx' => $ulx, 'people' => null, 'groups' => null, 'stop' => null, 'begun' => true];
        if ($ulx !== null && $ulib !== null) {
            $groups = $place->files->text(Ulib::GROUPS);
            // Its files are made at the first start with it.
            $answer['begun'] = $groups !== null;
            $answer['groups'] = Ulib::groups($groups);
            try {
                $answer['people'] = Ulib::people(Db::read($place, $request->boolean('new'))['ulib_users'], $place->files->text(Ulib::USERS));
            } catch (Refused $problem) {
                $answer['stop'] = $problem->getMessage();
            }

            return new JsonResponse($answer);
        }
        $text = $place->files->text(Natives::FILE);

        return new JsonResponse(['own' => Natives::read($text), 'sum' => hash('sha256', (string) $text)] + $answer);
    }

    /** An address with a name in it becomes the account behind it. */
    public function account(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'admins');
        $long = SteamId::typed((string) $request->validate(['typed' => ['required', 'string', 'max:200']])['typed']);

        return new JsonResponse(['steam' => $long, 'id' => SteamId::game($long)]);
    }

    /** The two groups of the game itself, in settings/users.txt. Without a group the person is taken out. */
    public function own(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'admins', ...self::WRITE);
        $sent = $request->validate(['sum' => ['required', 'string'], 'steam' => ['required', 'string', 'max:200'], 'name' => ['nullable', 'string', 'max:60'], 'group' => ['nullable', 'in:'.implode(',', Natives::GROUPS)]]);
        $long = SteamId::typed($sent['steam']);
        $name = trim(strtr(Game::clean((string) ($sent['name'] ?? ''), 60), ['/' => ' ', '{' => ' ', '}' => ' ']));
        $group = $sent['group'] ?? null;
        $this->alone($server, function () use ($request, $place, $sent, $long, $name, $group): void {
            $text = $place->files->text(Natives::FILE);
            throw_unless(hash_equals(hash('sha256', (string) $text), $sent['sum']), new Refused('changed'));
            Changes::write($place, $request->user(), $group === null ? 'admin_out' : 'admin_in', 'admins', [Natives::FILE => Natives::put($text, $long, $name === '' ? SteamId::game($long) : $name, $group)], ['name' => $name === '' ? SteamId::game($long) : $name]);
        });
        $this->log($server, $group === null ? 'admin_out' : 'admin_in', ['name' => SteamId::game($long)]);

        return new JsonResponse(['done' => true]);
    }

    /** One command of ULX. It changes its own list, so nothing here writes into it, and what it answers is shown. */
    private function tell(Request $request, Server $server, string $command, string $what, string $name): JsonResponse
    {
        $place = $this->may($request, $server, 'admins', ...self::SPEAK, ...self::READ);
        throw_unless($place->ulx(), new Refused('ulx_first'));
        $this->speaking($place);
        $said = (new Console($server))->tell($command, 3);
        $this->log($server, $what, ['name' => $name]);

        return new JsonResponse(['said' => Status::plain($said)]);
    }

    public function user(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'admins');
        $sent = $request->validate(['steam' => ['required', 'string', 'max:200'], 'group' => ['nullable', 'string', 'max:60']]);
        $id = SteamId::game(SteamId::typed($sent['steam']));
        $group = $sent['group'] ?? null;
        $group = $group === null || $group === 'user' ? null : Ulib::name($group, 'group');

        return $group === null ? $this->tell($request, $server, "ulx removeuserid \"$id\"", 'admin_out', $id) : $this->tell($request, $server, "ulx adduserid \"$id\" \"$group\"", 'admin_in', "$id, $group");
    }

    public function group(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'admins');
        $sent = $request->validate(['name' => ['required', 'string', 'max:60'], 'inherit' => ['nullable', 'string', 'max:60']]);
        $name = Ulib::name($sent['name'], 'group');
        throw_if(in_array(strtolower($name), ['user', 'admin', 'superadmin'], true), new Refused('group_stock', 422, ['name' => $name]));

        return $this->tell($request, $server, "ulx addgroup \"$name\" \"".Ulib::name((string) ($sent['inherit'] ?? 'user'), 'group').'"', 'group_in', $name);
    }

    public function ungroup(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'admins');
        $name = Ulib::name((string) $request->validate(['name' => ['required', 'string', 'max:60']])['name'], 'group');
        // ULX itself needs these three.
        throw_if(in_array(strtolower($name), ['user', 'admin', 'superadmin'], true), new Refused('group_stock', 422, ['name' => $name]));

        return $this->tell($request, $server, "ulx removegroup \"$name\"", 'group_out', $name);
    }

    public function allow(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'admins');
        $sent = $request->validate(['group' => ['required', 'string', 'max:60'], 'what' => ['required', 'string', 'max:60'], 'on' => ['required', 'boolean']]);
        [$group, $what] = [Ulib::name($sent['group'], 'group'), Ulib::name($sent['what'], 'access')];

        return $this->tell($request, $server, 'ulx '.($sent['on'] ? 'groupallow' : 'groupdeny')." \"$group\" \"$what\"", $sent['on'] ? 'allow' : 'deny', "$group, $what");
    }
}
