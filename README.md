# Simplify Server Maker

A [Pelican](https://pelican.dev) plugin to create a game server in a few clear steps: pick Minecraft or another game,
give it a name, choose the resources and press Create. It works on its own, and inside Simplify when both are installed.

## Highlights

- Make a server in a few clear steps: game, name, resources, Create. The Server Maker picks the egg, the port and the
  Docker image.
- Every Minecraft type and version, and modpacks from Modrinth, CurseForge, FTB and Technic.
- Any game from the official Pelican egg index, installed on the panel when you pick it.
- Let people make their own servers within an allowance you set.
- Change a server's software, resources and ports later, from its own page.

## All features

### Making a server

- Steps: Game, Minecraft (type, version or modpack), Game settings, Server, Resources and Review. A draft is kept, so you can
  carry on later, and Create says why it stopped when a field of an earlier step is the reason.
- Games: Minecraft, the games already on the panel, and (for administrators) every game in the official Pelican egg
  index. A missing egg is downloaded, checked against its published checksum and added to the panel.
- Minecraft: Vanilla, Paper, Purpur, Fabric, Forge, NeoForge, Quilt, a modpack, Bedrock or a proxy, with the version
  list from Mojang and the right Java version.
- Modpacks from Modrinth, CurseForge (with an API key), FTB and Technic, with the pack's release.
- Server step: a name (or a random one), the node and the port, extra ports for a query port, a web map or an API, and
  for administrators Add ports to put new ports on the node right there.
- Resources: starting amounts per Minecraft type that an administrator sets, or your own RAM, CPU and disk within the
  limits.
- First settings for Minecraft: maximum players, game mode, difficulty and, for Java, the MOTD, view distance, spawn
  protection, PvP, whitelist, allow flight and a server icon. They are written once the server is installed.
- The Minecraft EULA: tick it on the last step and the first start does not ask again; leave it and the first start
  asks.
- Steam games can take their Steam banner and icon along. Games such as CS2, Unturned and Insurgency: Sandstorm get
  their login token from your own Steam Web API key, by themselves if you like.

### After a server is made

- Server software: switch the Minecraft type, version or modpack. It needs a recent backup and the server's name to
  confirm (with a Create backup button right there), and the old settings come back when it fails.
- Update pack: on a modpack server, one button updates the pack to its newest version (or another one). It stops the
  server, makes a backup, installs the version and starts the server again; the outcome comes in the bell. The steps
  run from Pelican's scheduler, so no queue worker is needed.
- Performance: change CPU, RAM and disk within the limits, and the number of extra ports.

### Servers made by users

- Choose which roles, nodes and eggs may be used, whether missing eggs may be added, and an allowance per person
  (servers, RAM and disk over all their servers, CPU and backups per server).
- Those people find Create server in the normal panel and cannot go over their allowance.

### With Simplify

- Create server opens the Server Maker in a Simplify popup from every entry point: the overview, the server menu and
  Admin › Servers. Its settings are in Simplify settings › Add-ons.
- A colour for the new server, from Simplify's colours.
- A subdomain for the new server, suggested from its name, when Simplify's subdomains are set up.
- With Simplify Toolkit also installed: the MOTD maker with colours and a preview, and the new server's own automatic
  backup schedule.

## Use

Install the plugin from the [Pelican Hub](https://pelican.dev). Administrators find **Server Maker** in the
admin area. The gear button on that page opens the settings; with Simplify installed they open from Simplify's add-on list.

### Letting people make their own servers

Turn on **Users can make servers** in the settings and choose:

- which roles, which nodes and which eggs. Leave a list empty for all of them. **Minecraft (all types)** in the egg
  list gives the Server Maker's own Minecraft choices: Vanilla, Plugins, Mods, Modpack, Bedrock and Proxy;
- whether missing eggs may be added: Minecraft from the bundled eggs and, only in Simplify's friends mode while every
  egg is allowed, other games from the official Pelican egg index. Off by default;
- the allowance per person: servers, RAM and disk over all their servers, CPU and backups per server.

Those people find the Server Maker in the normal panel. They only see the chosen nodes and eggs, and cannot go over
their allowance. Administrators who may create servers in Pelican can always use everything.

### CurseForge

CurseForge modpacks need an API key from [console.curseforge.com](https://console.curseforge.com). Paste it in the
settings. It is stored encrypted and never shown again.

That key is for the servers administrators make. Someone who makes their own server needs a CurseForge key of their
own, because the key goes into the server, where its owner can read it. They save it with Simplify Toolkit, under
Connections in their account menu. Without Simplify Toolkit only administrators make CurseForge servers.

## What it sends where

- **Mojang** (`piston-meta.mojang.com`): the list of Minecraft releases and the Java version each one needs. No
  data about your panel is sent. Answers are cached for six hours.
- **Modrinth** (`api.modrinth.com`), **FTB** (`api.feed-the-beast.com`, `api.modpacks.ch`) and, only when you add an
  API key in the settings, **CurseForge** (`api.curseforge.com`): searching modpacks and listing their versions, when
  someone picks Modpack. Only the search words are sent. The browser shows the packs' icons from those sites.
  Technic packs come from a list in the plugin.
- A server made from a **CurseForge** modpack gets the API key as its egg variable `API_KEY`, because the egg's
  install script downloads the pack with it. The Startup page does not show that variable, but the server itself can
  read it, like every egg variable. So a server an administrator makes gets the panel's key (or the administrator's
  own), and a server someone else makes gets only that person's own key, never the panel's.
- **Steam** (`store.steampowered.com`, pictures from `cdn.cloudflare.steamstatic.com`): for a game that is not
  Minecraft, the game's name (from the egg's name) is looked up in Steam's public store search, to offer its banner
  and icon for the new server. No key is sent; an answer is kept a week. A root admin can turn this off in the
  settings ("Offer Steam banners and icons").
- **Steam Web API** (`api.steampowered.com`), only for someone who added their own Steam Web API key under
  Connections: it makes a Game Server Login Token for their own new server of a game that needs one. The key is
  stored encrypted and goes to Steam only.
- **GitHub** (`raw.githubusercontent.com/pelican-eggs`): when someone who may add eggs picks a game that is not on
  the panel yet, its egg is downloaded from the official Pelican egg repositories, from a pinned address, and
  checked against the checksum that comes with the plugin.

## Bundled eggs

The Minecraft eggs (Vanilla, Paper, Purpur, Fabric, Forge, NeoForge, Quilt, Bedrock, Velocity, BungeeCord and the
modpack eggs for Modrinth, CurseForge, FTB and ten Technic packs) come
from [pelican-eggs/minecraft](https://github.com/pelican-eggs/minecraft) (MIT, see `resources/eggs/LICENSE`). When
the panel has no egg for the chosen type, the Server Maker adds the bundled one with Pelican's own egg importer. It
never changes an egg that is already on the panel. The eggs' install scripts download the server software on the
node, as every egg does.

## License

Source available, see [LICENSE.md](LICENSE.md). Copyright (c) 2026 Jeroen (jerajerajerajera).
