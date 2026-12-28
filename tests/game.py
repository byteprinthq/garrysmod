"""Pretends to be a Garry's Mod server for the tests: a console, a map, people, bans, ULX, and the files the real one has.
Nothing here comes from the game itself. How "status" and "listid" look is taken from what people posted in public, see README, "What was tried"."""
import os, re, sqlite3, sys, time

GAME = 'garrysmod'


def read(path):
    try:
        with open(path, encoding='utf8') as file:
            return file.read()
    except OSError:
        return ''


def write(path, text):
    os.makedirs(os.path.dirname(path) or '.', exist_ok=True)
    with open(path, 'w', encoding='utf8') as file:
        file.write(text)


def note(line):
    with open('told.txt', 'a', encoding='utf8') as file:
        file.write(line + '\n')


def say(line):
    print(line, flush=True)


def value(name, usual):
    at = [i for i, one in enumerate(sys.argv) if one[1:] == name and one[0] in '+-']
    said = sys.argv[at[0] + 1] if at and at[0] + 1 < len(sys.argv) else usual
    return usual if said[:1] in '+-' else said


write(GAME + '/steam.inf', 'PatchVersion=2026.10.01\nProductName=garrysmod\nappID=4000\n')
for name in ['gm_construct', 'gm_flatgrass', 'gm_own', 'ttt_test']:
    os.path.exists(f'{GAME}/maps/{name}.bsp') or write(f'{GAME}/maps/{name}.bsp', 'VBSP')
for name in ['base', 'sandbox', 'terrortown']:
    os.path.exists(f'{GAME}/gamemodes/{name}/{name}.txt') or write(f'{GAME}/gamemodes/{name}/{name}.txt', f'"{name}"\n{{\n\t"title"\t"{name.title()}"\n}}\n')
os.path.exists(GAME + '/data/shop/money.txt') or write(GAME + '/data/shop/money.txt', '100')
os.makedirs(GAME + '/addons', exist_ok=True)
os.makedirs(GAME + '/cfg', exist_ok=True)

cvars = {}
people = [[2, '01:23', 'A "quoted"; name', 'STEAM_0:1:22202'], [3, '1:02:03', 'لاعب', 'STEAM_0:0:5'], [4, 'BOT', 'Bot01', 'BOT']]
now = {'map': value('map', 'gm_construct'), 'shape': 'usual'}
mode = value('gamemode', 'sandbox')
bans = {}
addons = sorted(os.listdir(GAME + '/addons'))
ulx = 'ulib' in addons and 'ulx' in addons
base = sqlite3.connect(GAME + '/sv.db')
base.execute('CREATE TABLE IF NOT EXISTS playerpdata (infoid TEXT PRIMARY KEY, value TEXT)')
GROUPS = GAME + '/data/ulib/groups.txt'
groups = {'user': [None, []], 'admin': ['user', ['ulx kick', 'ulx ban']], 'superadmin': ['admin', ['ulx rcon']]}


def keep_groups():
    write(GROUPS, ''.join('"%s"\n{\n\t"allow"\n\t{\n%s\t}\n%s}\n' % (name, ''.join(f'\t\t"{one}"\n' for one in allow), f'\t"inherit_from"\t"{above}"\n' if above else '') for name, (above, allow) in groups.items()))


if ulx:
    base.execute('CREATE TABLE IF NOT EXISTS ulib_users (steamid TEXT PRIMARY KEY, name TEXT, usergroup TEXT, allow TEXT, deny TEXT)')
    base.execute('CREATE TABLE IF NOT EXISTS ulib_bans (steamid TEXT PRIMARY KEY, time INTEGER, unban INTEGER, reason TEXT, name TEXT, admin TEXT)')
    keep_groups()
base.commit()


def run(name):
    for line in read(f'{GAME}/cfg/{name}').split('\n'):
        part = re.match(r'\s*(\w+)\s+(?:"([^"]*)"|(\S+))', line)
        if part and part[1] != 'banid':
            cvars[part[1].lower()] = part[2] if part[2] is not None else part[3]
        elif part:
            bans[line.split()[2].strip('"')] = 0


def status():
    if now['shape'] == 'odd':
        say('Something nobody has seen before 10.1.2.3:27005')
        return
    bots = sum(1 for one in people if one[1] == 'BOT')
    say('hostname: ' + cvars.get('hostname', 'Test'))
    say('version : 2026.10.01/24 9500 secure')
    say('udp/ip  : 0.0.0.0:27015  (public ip: 10.1.2.3)')
    say(f'map     : {now["map"]} at: 0 x, 0 y, 0 z')
    say(f'players : {len(people) - bots} humans, {bots} bots ({value("maxplayers", "16")} max)')
    say('')
    say('# userid name                uniqueid            connected ping loss state  adr')
    for number, since, name, account in people:
        say(f'# {number:6} "{name}" BOT active' if since == 'BOT' else f'# {number:6} "{name}" {account} {since} 35 0 active 10.1.2.3:27005')


def tell_ulx(words):
    global people
    what, rest = words[0], words[1:]
    if what == 'adduserid' and rest[1] in groups:
        base.execute('INSERT OR REPLACE INTO ulib_users VALUES (?, ?, ?, NULL, NULL)', [rest[0], None, rest[1]])
        say(f'(Console) added userid {rest[0]} to group {rest[1]}')
    elif what == 'removeuserid':
        base.execute('DELETE FROM ulib_users WHERE steamid = ?', [rest[0]])
        say(f'(Console) removed {rest[0]} from all access rights')
    elif what == 'addgroup':
        groups[rest[0]] = [rest[1], []]
        say(f'(Console) created group {rest[0]}')
    elif what == 'removegroup':
        groups.pop(rest[0], None)
        say(f'(Console) removed group {rest[0]}')
    elif what in ('groupallow', 'groupdeny'):
        allow = groups[rest[0]][1]
        what == 'groupallow' and rest[1] not in allow and allow.append(rest[1])
        what == 'groupdeny' and rest[1] in allow and allow.remove(rest[1])
        say(f'(Console) changed access of group {rest[0]}')
    elif what == 'banid':
        until = int(time.time()) + 60 * int(rest[1]) if int(rest[1]) else 0
        base.execute('INSERT OR REPLACE INTO ulib_bans VALUES (?, ?, ?, ?, ?, ?)', [rest[0], int(time.time()), until, rest[2] if len(rest) > 2 else None, 'Somebody', '(Console)'])
        people = [one for one in people if one[3] != rest[0]]
        say(f'(Console) banned steamid {rest[0]}')
    elif what == 'unban':
        base.execute('DELETE FROM ulib_bans WHERE steamid = ?', [rest[0]])
        say(f'(Console) unbanned steamid {rest[0]}')
    else:
        say('Invalid command')
    base.commit()
    keep_groups()


run('server.cfg')
run('banned_user.cfg')
note(f'START {now["map"]} {mode} collection={value("host_workshop_collection", "")} addons={",".join(addons)} slots={value("maxplayers", "")} tick={value("tickrate", "")}')
time.sleep(1)
say('Running the pretended game')
for line in sys.stdin:
    line = line.strip()
    if not line:
        continue
    note(line)
    word, _, rest = line.partition(' ')
    rest = rest.strip()
    words = [a or b for a, b in re.findall(r'"([^"]*)"|(\S+)', rest)]
    if word == 'quit':
        say('Bye')
        break
    elif word == 'status':
        status()
    elif word == 'gamemode':
        mode = rest
    elif word == 'changelevel':
        now['map'] = rest
    elif word == 'kickid':
        people = [one for one in people if str(one[0]) != words[0]]
    elif word == 'banid':
        bans[words[1]] = float(words[0])
        people = [one for one in people if one[3] != words[1]]
    elif word == 'removeid':
        bans.pop(words[0], None)
        say(f'removeid: filter removed for {words[0]}')
    elif word == 'writeid':
        write(GAME + '/cfg/banned_user.cfg', ''.join(f'banid 0 {one}\n' for one, end in bans.items() if not end))
    elif word == 'listid':
        say(f'ID filter list: {len(bans)} entries' if bans else 'ID filter list: empty')
        for at, (one, end) in enumerate(bans.items()):
            say(f'{at + 1} {one} : ' + (f'{end:.3f} min' if end else 'permanent'))
    elif word == 'exec':
        run(rest)
        say(f'hostname is {cvars.get("hostname", "")}')
    elif word == 'ulx' and ulx:
        tell_ulx(words)
    elif word == 'pretend_link':
        os.path.lexists(GAME + '/cfg/server.cfg') or os.symlink('../../linked.txt', GAME + '/cfg/server.cfg')
    elif word == 'pretend_shape':
        now['shape'] = rest
    elif word == 'pretend_empty':
        people = [one for one in people if one[1] == 'BOT']
    elif word == 'pretend_people':
        people = [[7, '00:10', 'Visitor', 'STEAM_0:0:77']]
    elif word == 'pretend_errors':
        for _ in range(3):
            say("[ERROR] addons/broken/lua/autorun/x.lua:12: attempt to index global 'foo' (a nil value)")
            say('  1. unknown - addons/broken/lua/autorun/x.lua:12')
        say("[Cool Addon] lua/autorun/cool.lua:3: unexpected symbol near '='")
    elif word != 'say':
        say(f'Unknown command "{word}"')
note('STOP')
