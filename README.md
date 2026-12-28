# Garry's Mod

Everything a Garry's Mod server needs, on one page: Lua errors in plain words, every important setting as a form, addons from the Workshop and from
GitHub, what players download, game modes, maps, players and bans, admins, copies of the data and planned restarts.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of a Garry's Mod server: map, players, memory, what needs attention and Lua errors](art/page.webp)

This is not an official tool. It has nothing to do with Facepunch or Valve, nor with the makers of ULX and DarkRP.

## What you get

A page "Garry's Mod" on every server that runs the game:

- **Overview.** Running or not, map, game mode, who is on, memory, and in sentences what deserves a look: ULX without ULib, a game mode that is not on the
  server, Lua of players allowed. Below it the Lua errors, put together by the addon that throws them, with a guess at what each one means.
- **Players.** Who is on, a message to all, kick, ban for a time or for ever, the list of bans and the way out of it. With ULX its own bans, with
  reason and name.
- **Maps.** Every map on the server, also those inside addons. Change the map and the game mode, now or for every start, upload a map, delete one.
- **Settings.** `server.cfg` as a form with a search. Remarks and lines the page does not know stay as they are. Next to it what the start command
  decides: game mode, first map, slots and tick rate, as far as the egg has a variable for it.
- **Addons.**
  - From the Workshop: a collection and single addons, with names, sizes and a few words from Steam.
  - **What players download**: the cure for purple squares and ERROR models. The page looks into the addons, says which hold models, pictures or
    sounds that players do not get, and writes the list with one press.
  - In folders: from a release or the source of a project on GitHub, or from an uploaded archive. Switch off, update, delete.
  - Game modes: DarkRP with one press, together with the addon its settings belong into.
- **Admins.** ULX: people, groups and their rights. Without ULX the page says what is missing, installs ULib and ULX from the projects of their makers,
  and meanwhile looks after the two groups the game itself knows.
- **Data and restarts.** Copies of `garrysmod/data` and `sv.db`, where money, ranks and bans live, and the way back. Restarts at fixed times, with
  warnings in the game.

Every change to a file can be taken back under "Last changes". If somebody changed the file since, nothing is overwritten.

## Every feature in pictures

The pictures show the real page with a pretended server and made-up people.

### See how the server is doing

Map, players and memory stand on top. Lua errors are put together by the addon that throws them, each with a guess at what it means.

![Overview with a running server, five players and an addon with a Lua error](art/page.webp)

### Look after the players

Who is on, for how long and with which ping. Send a message to everybody, kick somebody, or lift a ban.

![List of five players and a bot with buttons to kick and ban](art/players.webp)

### Ban for a time or for ever

A ban has a length and a reason. With ULX it goes into the bans of ULX.

![Dialog to ban a player with a length and a reason](art/ban.webp)

### Change the map

Every map on the server is on the list, also those inside addons. Change it now, or let the server begin with it.

![List of maps from the game, the folder of the maps and the Workshop](art/maps.webp)

### Change the settings

What the server starts with is on top, everything of `server.cfg` below. Search by name or by the word in the file.

![Settings form with the name of the server, a covered password, the region and the loading screen](art/settings.webp)

### Give players what they need

Addons from the Workshop with names and sizes. The page says which of them hold models that players do not get, and puts them on the list with one press.

![Addons from the Workshop and the list of what players download, with one addon missing](art/addons.webp)

### Say who may do what in the game

People and groups of ULX with their rights.

![Three admins and the groups of ULX with their rights](art/admins.webp)

### Copy the data and plan restarts

Money, ranks and bans can be copied and brought back. Restarts come at fixed times, with a warning in the game.

![Two copies of the data, and planned restarts with their times and days](art/data.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## Install

    blx install https://github.com/bloxent/garrysmod

You need Pterodactyl v2 and [blx](https://github.com/bloxent/bloxent). Without blx: take the `.blx` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

## Rights

| Right | |
| --- | --- |
| `ext.garrysmod.view` | See the page and the overview |
| `ext.garrysmod.maps` | Change maps, upload and delete them |
| `ext.garrysmod.players` | See players, kick, ban, speak to everybody |
| `ext.garrysmod.settings` | See and change settings. Passwords are never shown |
| `ext.garrysmod.addons` | Addons, game modes, what players download. An addon can do anything the server can do |
| `ext.garrysmod.admins` | Decide who is an admin in the game |
| `ext.garrysmod.data` | Copy the data, bring a copy back, delete one |
| `ext.garrysmod.restart` | Restart with a warning, now or as planned |

On top of these a person needs the rights of the panel for what is touched: files, console, power, startup. A planned restart checks all of them again
before it does anything, and stops for good when the person who set it may no longer.

## Settings

Admin, Extensions, Garry's Mod:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of the game | empty | Empty: recognised by themselves |
| Ask GitHub and Steam | on | Off: no names from the Workshop, nothing from GitHub. Uploads still work |
| Largest archive, megabytes | 300 | For downloads and uploads |
| Changes that can be taken back | 20 | For each server. Of installed addons and data brought back the last three |
| Copies from planned restarts | 10 | For each server. Those made by hand are never cleared away |

## What leaves the panel

The panel asks, over https, with a limit of time and size:

| Host | When | What is sent |
| --- | --- | --- |
| `api.steampowered.com` | Somebody opens the addons or adds one | The numbers of Workshop addons |
| `steamcommunity.com` | Somebody types the address of a profile with a name in it | That name |
| `api.github.com`, `github.com`, `codeload.github.com`, and the hosts GitHub sends its release files from | Somebody looks for, installs or updates an addon | The name of the project |

Nothing about your servers is sent. No key is needed. The browser asks nobody.

A file from a release is checked against the checksum GitHub names. The source of a project has none: there the panel asks which state is the newest,
fetches exactly that one, and checks that the archive says the same. Every archive is looked through before it is unpacked: links, paths that lead out
of it, and archives that would unpack to far too much are refused.

## How it works

- **The list for players** is a file of its own, `garrysmod/lua/autorun/server/gmod_panel_downloads.lua`, with one `resource.AddWorkshop` line for each
  addon. A file there that this page did not write is not touched.
- **Single addons** are written to `garrysmod/cfg/srcds_workshop_ids.txt`, which the game reads since version 2026.09.22.
- **Addons that are switched off** lie in `garrysmod/addons_off`, beside the folder the game looks into.
- **ULX** changes its own lists: the page tells it through the console and shows its answer. It only ever reads `sv.db`, from a copy.
- **What a person types** never ends a command. Quotes, `;` and line breaks are taken out of everything that goes to the console.
- **Our folder** on the server is `.gmod-panel`: files before a change, uploads that wait, and the copies of the data.

## What was tried and what was not

**Only a pretended game was used, never the real one.** `tests/game.py` answers the way the real one is described. On a real panel with a real node it
was tried: every route with and without its rights, the settings, bans, maps, addons from GitHub and from archives, DarkRP and ULX, copies and their way
back, restarts with and without warnings, planned ones, a node that does not answer, one that is too busy, and changes that break off half way. GitHub and Steam were pretended in the tests.

**Read at the source:** the egg of Pterodactyl and its variables, the public questions of Steam, the wiki of the game about `resource.AddWorkshop`,
collections and `srcds_workshop_ids.txt`, the format of `.gma` files, the settings of the sandbox mode, `settings/users.txt`, the commands and files of
ULX and ULib, and how DarkRP is laid out.

**Not confirmed by an official page**, taken from what is commonly described:

- The exact words of `status`, `listid`, `banid` and `writeid`. If an answer is not understood, the page shows it as it came.
- The form `[addon] file.lua:12: words` of Lua errors, `lua_log_sv` with `lua_errors_server.txt`, and `console.log`.
- Where the server keeps Workshop files (`steam_cache/content/4000`, `garrysmod/cache/srcds`). If they are elsewhere, the page cannot say which addons
  hold content; the list for players can still be filled by hand.
- The numbers of the regions, and the network settings beyond those in the egg's own `server.cfg`.

**Not tried:** real people on the server, a real Workshop download, ULX and DarkRP running for real, addons of many gigabytes, a server on Windows.

Other limits:

- Game modes that come from the Workshop are not in the list of game modes.
- Bans of the game without ULX know no names and no reasons, and those with an end do not outlive a restart. That is how the game keeps them.
- Deleting a group of ULX, and everything else ULX does, cannot be taken back here.
- `sv.db` larger than 64 MB is not read, so the people and bans of ULX are not shown then.

## Remove it

    blx remove garrysmod

This also clears its tables in the panel's database. Settings, addons, maps and everything else of the server stay. So does the folder `.gmod-panel`
with the copies of the data, and `garrysmod/addons_off`. Delete them when you no longer need them.

## With Plans

`plans.json`: open on `garrysmod`. When a plan ends, everything stays as it is; planned restarts no longer happen.

## Tests

    bash tests/run.sh <panel>        words of the page, units, the schedule, then every route on a real panel and node with a pretended game, and a node in trouble

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com/), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
