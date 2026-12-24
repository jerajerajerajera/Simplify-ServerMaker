# Changelog

## Unreleased

## 2.0.0-rc.10

- Changed: with the newest Simplify, its settings are one page in the Admin menu, Settings › Plugins › Server Maker, with the allowance and the starting resources folded. The line about CurseForge packs names the page the key is on.

## 2.0.0-rc.9

- Changed: a Minecraft type whose egg is not on the panel says "Not available here" on its card and cannot be picked. Someone who has no servers left sees that at once, instead of after five steps.
- Changed: Create server has one blue button. The draft is kept with Keep draft when you leave with answers filled in; there is no Save next to Create server any more.
- Changed: with the newest Simplify, its settings stand at their subject in the Admin menu: Who can create servers and Defaults for new servers under Servers, and the CurseForge key and Steam under Connections.
- Fixed: someone whose server has more RAM, CPU, disk or extra ports than they may have now (for example because an administrator gave it more) could not save anything in that server's Settings, not even its name ("The selected RAM is invalid."). What the server has now stays as it is; a new amount still has to fit in what they may have.
- Fixed: with Simplify Toolkit, the line about CurseForge packs in Create server now names the Toolkit settings, where the CurseForge key is, instead of the Server Maker settings.
- Fixed: someone who may make servers but not add eggs could pick a Minecraft type whose egg is not on the panel yet, and Next on the following step then did nothing, without a word. It now says that the egg is missing and what to ask an administrator.
- Fixed: changing only the extra ports, or only one limit, of an existing server could also change its other limits: 1.5 GB of RAM became 1 GB, and an unlimited server got a limit. Only what you change is saved now (SM-B31).

## 2.0.0-rc.8

### Changed
- Server software for existing servers is in Simplify Toolkit now: Server Maker only makes new servers. With a Toolkit
  that has it, Server Maker's own section is left out, so it never shows twice. Without Toolkit, the Server software
  page says it is in Toolkit, with a button to Plugins for an administrator. An older Toolkit keeps Server Maker's.

## 2.0.0-rc.7

- Fixed: updating a modpack under a server's Settings no longer refuses the server name you typed to confirm with "Type the exact server name." Spaces at the ends, double spaces and capitals no longer count. Thanks to Jeroen for the report.
- Changed: on a modpack server, Server software now starts at the pack and version the server runs (FTB, Modrinth and CurseForge), so updating the pack is picking a newer version.
- Fixed: on a FTB or CurseForge modpack server, every Save in the server settings (also for only the MOTD or the limits) asked for the server name, as if other software was chosen.
- Fixed: the Install button on the Server software page (without Simplify Toolkit) now accepts the name as people see it too.

## 2.0.0-rc.6

- Changed: on the Server step each extra port has a row of its own, with "+ Add a port", instead of a number of ports. Administrators can give each port an alias (Pelican's Alias, shown instead of the address) and type a port the node does not have yet; it is added when you press Create. "Players join on" picks which port is the primary one. Thanks to Markus for the idea.
- Games with an RCON port (such as Factorio and ARK) get a port of their own for RCON when the server is made, filled into the egg's RCON port setting. Before, Factorio stopped at its first start because the setting was empty, and ARK kept 37015, a port the server did not have. The setting no longer shows in the Server Maker, because it is filled in for you.
- Changed: the Minecraft server type, Proxy included, is chosen once, on the first step. The Minecraft step only asks for the software and the version.
- Changed: nothing is saved by itself any more. A change shows "Changes made", and Save keeps your answers as a draft. Closing Create server or leaving with unsaved answers asks Save or Discard first (with Simplify 2.0.0). The bar at the bottom says Draft with Delete draft.
- Fixed: "Add ports" on the Server step showed as a loose + without words. It now has its words.

## 2.0.0-rc.5

- The node messages now say *reserved*, not *use*: what a node's servers may use at most, which is what its limit counts, not what they use right now. A root administrator who goes over a node's limit gets a warning with what would then be reserved (for example "This node's servers would then have 101.7 GB RAM reserved, above its limit of 31.3 GB."), no longer the error text that others get.
- With Simplify Toolkit installed but disabled, Create server no longer fails with "No hint path defined for [simplify-toolkit]". The Server Maker now uses Toolkit (its MOTD maker, CurseForge key, automatic backups, server settings sections) only while Toolkit runs; otherwise it uses its own, as without Toolkit.
- The EULA box on the last step of Create server shows its edge again while it is not ticked. In the Create server popup with Simplify it had no edge and no fill, so only its text showed.
- Thanks to Khion for the reports on Create server with Toolkit turned off and on the node message.

## 2.0.0-rc.4

- The node choice on the Server step says what each node still has free (for example "node-1 · 0.7 GB RAM · 0% CPU free", or "no limits"): what its servers have not reserved yet of the node's limits under Nodes.
- Root administrators may go over a node's limit, as in Pelican's own forms: the Resources step and Performance warn with the same message instead of stopping. Everyone else, also people who make servers from an allowance, is stopped as before.
- "This node has no room for these resources" now says which one is short and how much is left together with the node's limit and what its servers use (for example "This node has only 4% CPU left (its limit is 4%, its servers use 0%)"). Pelican itself does not check node limits when an administrator makes a server, so a limit set too low, such as a CPU limit typed as cores, only shows up in the Server Maker; the message now points at it, already on the Resources step at that field, and on Performance too. Before, it came only at Create, on RAM, whatever was full. The check is unchanged: the node's limits under Nodes, with overallocation, as Pelican counts them.
- A server whose EULA was ticked in the Server Maker no longer asks for it again at **First start**. The first settings (EULA, server.properties, icon) are now written as soon as Pelican hears that the installation finished, not only at the scheduler's next minute.
- Thanks to Khion for the report on nodes that seemed full.

## 2.0.0-rc.3

- Changed: updates come from pelican.dev, the Pelican Hub's new address. Panels with the Hub key get beta updates again.
- "This node has no free port" in the server step gets Explain's button when Simplify Explain is installed: Explain says why and how to add ports. Without Explain nothing changes.
- For developers: the list of connections between Simplify's plugins (`docs/koppelingen.md`) and its check are in this repository too.
- **Add ports** on the Server step puts new ports on the address the node's other ports use, not on 0.0.0.0. The address is only a choice when the node has ports on more than one; the one with the most ports is preselected, and 0.0.0.0 comes last.

- Making a server: on the Server step you can ask for extra ports (for a query port, a web map or an API such as a player count). They are picked right after the main port and given to the server when it is made, within the same limit as on the Performance page. Administrators can also add new ports to the node right there with **Add ports**, without going to Nodes first.
- Thanks to Markus for the suggestions on rc.1.

## 2.0.0-rc.2

- Minecraft › Vanilla or Mods no longer fails with "Error while loading page" on a panel whose cache is Redis (usual on a panel that came from Pterodactyl). Redis gives the cached Java version back as text; the Server Maker now reads it as a number, and a broken cached value falls back to the known Java table.

## 2.0.0-rc.1

- First release candidate of 2.0.0.
- A CurseForge modpack server made by someone who is no administrator gets only that person's own CurseForge key, never the panel's key: the key goes into the server, where its owner can read it. Without a key of their own they are not offered CurseForge packs; with Simplify and Simplify Toolkit the Modpack step says where to add one ("CurseForge packs need your own CurseForge key. Add it under Connections in your account menu."). Servers an administrator makes get the panel's key as before. A server made earlier keeps the key it got: replace the panel's key at console.curseforge.com if the owner of such a server should not have it.
- Fixed: on a phone, the names in the Starting resources table of the Server Maker settings no longer stick out of their column in languages with longer words. The name of each type now has its own row above its three fields.
- A click on a Minecraft type in the Server Maker answers at once. The list of Minecraft versions, which comes from Mojang, is asked after the step shows ("Getting the versions…") instead of holding the click; the newest version is picked when it arrives.
- An own amount of RAM, CPU or disk that is more than you may use says so with the name on the page ("The RAM may not be greater than 8."). Before, the message named the field "ram custom".
- README: "What it sends where" now also lists Steam's store search and pictures, the Steam Web API for a person's own key, the egg downloads from the Pelican egg repositories, and that a CurseForge modpack server gets the API key as an egg variable.

## 2.0.0-beta.15

- Create on the Review step says why it stopped when the reason is a field of an earlier step: no room on the node, a port that was just taken, or an allowance that is used up. Before, nothing visible happened.
- On a phone only the step of the wizard scrolls; at the Minecraft step the whole popup no longer scrolls with its bar of buttons.
- Without Simplify, people who may make servers find **Create server** in Pelican's user menu. Before, they had no link to the Server Maker.
- The first settings of a new server (players, game mode, MOTD, icon and the accepted EULA) are written by Pelican's scheduler once the server is installed. They no longer need a queue worker, so they are no longer skipped on a panel without one.
- With Simplify, admin › Servers › Create opens the Server Maker also when its address is typed, reloaded or opened in a new tab. Before, that showed Pelican's own form.
- An own amount of disk is typed in GB, like RAM. A draft from before opens with the same amount.
- The help of the EULA box says what ticking it does: the first start does not ask again. The server does not start by itself.
- Checks: the panel smoke also runs on Pelican 1.0.0-rc.4.

## 2.0.0-beta.10

- Released together with Simplify 2.0.0-beta.10, which runs the new code right after an update (no "Unable to find component" error).

## 2.0.0-beta.6

- Browsers no longer fill the saved panel password into the CurseForge key, the Steam key or a game's password
  variable in the Server Maker.

## 2.0.0-beta.5

- A Paper server can be made, and a server switched to Paper, on a panel with Pelican's own Paper egg. Its User
  Agent is required, has no default and is hidden; it now gets Server Maker's name, or keeps the server's own value on
  a change of software. When another required value is missing, the Server Maker shows Pelican's message instead of
  doing nothing.
- With Simplify-Explain, the errors **The server could not be created**, **The software could not be changed** and
  **No token created** get an Explain button. Only the person who got the error and root admins can explain it; the
  technical details go to root admins only.
- With Simplify 2.0 (add-on API 8), the Server Maker settings open in Simplify's settings › Add-ons, with its Save
  bar, and admin › Server Maker is no longer in the menu. Without Simplify the settings page stays as it was.
- Checks: PHPStan (level 5) runs in CI, and the panel smoke also runs with the real Simplify core (main) instead of a stub.
- Uninstalling the Server Maker keeps its settings and drafts, so installing it again brings them back. Before, an
  uninstall removed them.
- Checks: CI updates from 1.4.2 (the Hub's stable version) and from 2.0.0-beta.4 with every setting filled in, and puts
  the old version back over the new tables to see its pages still open.
- Server software and Performance have a title and subtitle in the card head like the other server pages. On Server
  software the warning is a quiet line under the name you type to confirm, and Install is a button with its name.
- With Simplify's Connections page (add-on API 6 and later) the separate Steam page no longer opens: the key is on
  Connections only. Checks: with Simplify 2.0 the admin menu no longer links the Server Maker.
- Checks: the PHPStan clean-up list is empty: new and old code pass level 5.
- With Simplify Toolkit, Server software and Performance are sections of Toolkit's server settings, saved with its
  one Save (other software still needs the server name typed), instead of pages of their own in the server menu.
  Without Toolkit the two pages stay.
- With Simplify Toolkit, CurseForge modpacks use Toolkit's CurseForge key, so the panel has one key. The Server
  Maker's own key field is then gone from its settings; a key saved there before keeps working until it is removed.

## 2.0.0-beta.4

- Version aligned with Simplify 2.0.0-beta.4.

## 2.0.0-beta.3

- Clearer settings for who may make servers. The switch is now **Users can make servers**, and an empty list of roles,
  nodes or eggs means all of them (nodes no longer have to be chosen). Minecraft is one entry in the list of eggs,
  **Minecraft (all types)**, instead of its own switch next to "Other games".
- **Add missing eggs**: in Simplify's friends mode, while every egg is allowed, people may also add games from the
  official Pelican egg index. Otherwise only administrators add those.
- Updating keeps the old choice: Minecraft and the other games chosen before end up in the one list, and a setup that
  let nobody make a server (no nodes, or no game at all) has the switch turned off.
- Steam is a row on Simplify's **Connections** page in the account menu (Simplify 2.0 and later) instead of its own
  icon. **Connect key** or **Change** opens a popup with the key and **Create tokens automatically**, saved with its
  Save button only; an empty key field keeps the current key. **Disconnect** is in the ⋯ menu. Without Connections
  the same row is on the Steam page.

## 2.0.0-beta.1

- First version on the Hub. The same as 1.5.0; a download of the repository holds the plugin only, without its docs,
  tests and scripts (0.3 MB instead of 1.7 MB).

## 1.5.0

- The Server Maker follows the width it gets instead of the window: in a narrow card (an admin page next to the menu
  on a tablet) the step bar takes the compact phone form instead of cutting steps off.
- Nothing saves itself: the Steam switch waits for Save, and Steam, Performance and the settings show "Changes made"
  with Save and Discard and ask before you leave with changes.
- Extra ports per server: the Performance page lists a server's ports, the main one first, and gives it extra ports
  (for a voice chat, a map or a query port) from the free ports of its machine, right after the main port when it can.
  Fewer ports removes the newest ones; the main port never changes. Administrators up to 10; owners who may make
  servers themselves up to the new "Extra ports per server" allowance (0 by default).
- Steam: connect your own Steam Web API key once (in Simplify's account menu, or Pelican's user menu without
  Simplify), as in Simplify 0.7.0. Games that need a login token per server (CS2, Unturned, Insurgency: Sandstorm …)
  then get one with one click in the Server Maker, or automatically when the field is left empty. The key is stored
  encrypted and never shown again; only its last four characters.
- New Performance page on every server, as in Simplify 0.7.0: the CPU, RAM and disk limits, and new ones with the
  same choices as the Server Maker. Administrators change them freely; owners who may make servers themselves within
  their allowance; everyone else sees the limits only. New limits apply after the next restart.
- New Server software page on Minecraft Java servers, as in Simplify 0.7.0: switch to other software, another
  Minecraft version or a modpack, with the same choices as the Server Maker. Only the owner or an administrator, with
  the server stopped, a successful backup from the last 30 minutes and the server name typed to confirm. The old
  startup settings are kept and put back when the reinstall fails.
- The settings have a Starting resources table: the CPU, RAM and disk a new Minecraft server starts with, per type
  (Vanilla, Plugins, Mods, Modpack, Bedrock, Proxy), as in Simplify 0.7.0. The Resources step starts from these
  values, within each person's allowance.

## 1.4.2

- Next and Back sit in the middle of their buttons again.
- In Simplify's Create server popup the wizard runs to the popup's edges: no second padding around it.
- With Simplify installed there is no Settings button above the wizard any more (it opened Pelican's admin inside the
  popup); the settings open from Simplify's add-on list. Without Simplify the button stays.

## 1.4.1

- Back, Next, Create and Edit settings in the Server Maker use Simplify's button style instead of Filament's.
- With Simplify installed, the Server Maker settings page fits the window: only the form scrolls, never the page.

## 1.4.0

- With Simplify installed, the Server step lets you pick the server's colour, from the same colours as Simplify's
  colour menu (as in Simplify 0.7.0). Needs a Simplify version with its colour list.
- With Simplify Toolkit's automatic backups on, the Resources step can give the new server its own backup schedule
  (interval, recovery points, skip while it has not run), as in Simplify 0.7.0. Off keeps the panel's schedule.
- Minecraft Java servers get the rest of their first settings on the Minecraft step: MOTD, view distance, spawn
  protection, PvP, whitelist and allow flight. With Simplify Toolkit installed the MOTD uses its MOTD maker with colours
  and a preview.
- Other games found in the Steam store offer to copy their Steam banner and a square icon to the new server, as in
  Simplify 0.7.0. The icon becomes the server icon; with Simplify the banner becomes the server's banner. Turn it off
  under Server Maker settings with Offer Steam banners and icons.

## 1.3.3

- Create server got stuck on the Review step. The Minecraft EULA box is optional now: tick it and the server starts
  straight away after installing, or leave it and the server installs anyway and asks for the EULA when you start it.
- Opened from Simplify's Create server, the Server Maker sends you to the new server as a whole page, not inside
  Simplify's window.

## 1.3.2

- Minecraft Java servers ask for the Minecraft EULA on the Review step: a box you tick yourself, with a link to the
  official EULA (minecraft.net/eula). It is required, so Create server waits for it, and eula.txt is written as soon
  as the installation is done, so the server starts right away.

## 1.3.1

- Create server showed "Error while loading page" after the server was made, and the first settings (players, game
  mode, difficulty, icon) were not applied: the job's helper was called queue(), a name Laravel's dispatcher uses
  itself. It has its own name now, the settings travel with the job instead of a separate table, and a problem there
  never stops the Server Maker from opening the new server.

## 1.3.0

- Minecraft servers get their first settings in the Server Maker again, as in Simplify 0.7.0: maximum players, game
  mode and difficulty, and for Java a server icon (a 64 × 64 PNG). They are written to server.properties and
  server-icon.png as soon as the installation is done, and shown on the Review step.

## 1.2.0

- The Server Maker looks and works like it did in Simplify 0.7.0 again:
  - one bar at the bottom with Back, the steps (click a step you have done to go back to it), the saved draft with
    Discard, and Next. On a phone the bar shows the current step; tap it for the list of steps.
  - the Game step shows Minecraft in its own block with its server types; picking a type moves on by itself. Other
    games are listed below with their initials, with a search on longer lists.
  - administrators see every game from the official Pelican egg index too, with All, Popular and Installed filters.
    A game that is not on the panel yet is downloaded, checked against its published checksum and added when you
    press Next, with an Installing screen in between.
  - the Minecraft step shows the server types as cards with an icon, so you can still switch type (Proxy is here).
  - RAM, CPU and disk are one grid of equal cards with a small icon next to the amount.
  - the Review step is a server overview in two columns; administrators open Edit settings under it for the egg, Java
    version, Docker image, backups, startup command, environment variables and install script.
  - cards have a subtle background again, so buttons and the picked choice stand out.
- Start over above the Server Maker is now Discard in the bar at the bottom.

## 1.1.2

- The Server Maker is one box that fits the window: the steps stay on top and Back and Next at the bottom, and only the
  step in between scrolls. Before, the whole page scrolled, with announcements and the title moving out of view.

## 1.1.1

- Installing Server Maker from Admin → Plugins or the Hub now also removes the old copy right away. Those installs run in the
  panel's queue, where 1.1.0 only removed it once the queue worker restarted.

## 1.1.0

- The plugin id is now `simplify-servermaker` (it was `simplify-server-maker`), like the other Simplify plugins.
  Installing this version over the old one keeps every setting and draft and removes the old copy, so the panel
  never shows Server Maker twice.

## 1.0.5

- The Settings and Start over buttons above the Server Maker are Simplify icon buttons (a quiet bordered square, accent
  colour on hover) instead of plain Pelican icons, like the rest of Simplify.

## 1.0.4

- Simplify 1.3's setup now also asks who may make servers and how much, so a new panel is set up in one go.
  On older Simplify versions, or without Simplify, nothing changes.

## 1.0.3

- Works with the subdomains built into Simplify 1.2. The separate Simplify Subdomains plugin still works too.

## 1.0.2

- Server Maker now sits in the Simplify group of Pelican's admin menu, together with the other Simplify add-ons,
  in the same order everywhere. This works with or without the Simplify core.

## 1.0.1

- Simplify's add-on list shows the same icon as the admin menu.
- Ctrl+S (Cmd+S on a Mac) saves the settings.

## 1.0.0

First version as its own plugin.

- A wizard in five steps: game, game settings, server, resources and review.
- Minecraft: Vanilla, Plugins (Paper, Purpur), Mods (Fabric, Forge, NeoForge, Quilt), Modpack, Bedrock and Proxy
  (Velocity, BungeeCord), with the right Java version for each Minecraft version.
- Modpacks from Modrinth, FTB, Technic and CurseForge (with an API key).
- Every other game on the panel, with the egg's own settings.
- Bundled Minecraft eggs, added with Pelican's egg importer when the panel has none.
- Drafts: carry on where you left off.
- Settings: let people make their own servers within an allowance, on chosen nodes and games.
- Works with Simplify (Create server on the dashboard) and Simplify Subdomains (a subdomain for the new server).
- In 32 languages.
