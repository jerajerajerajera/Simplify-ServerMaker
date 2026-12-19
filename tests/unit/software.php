<?php

// Server software: which Minecraft Java software a server runs, from its egg.

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

use Simplify\ServerMaker\Software\ConfirmName;
use Simplify\ServerMaker\Software\CurrentSoftware;

check('Paper is Plugins', CurrentSoftware::of('Paper') === ['type' => 'plugins', 'software' => 'paper']);
check('Forge Minecraft is Mods', CurrentSoftware::of('Forge Minecraft') === ['type' => 'mods', 'software' => 'forge']);
check('Vanilla Minecraft is Vanilla', CurrentSoftware::of('Vanilla Minecraft') === ['type' => 'vanilla', 'software' => null]);
check('a modpack egg is Modpack', CurrentSoftware::of('Modrinth Generic')['type'] === 'modpack');
check('a bundled pack without a telling name is Modpack', CurrentSoftware::of('The 1.12.2 Pack')['type'] === 'modpack');
check('Spigot is other Java software', CurrentSoftware::of('Spigot') === ['type' => 'other', 'software' => null]);
check('Bedrock is left out', CurrentSoftware::of('Vanilla Bedrock') === null);
check('proxies are left out', CurrentSoftware::of('Velocity') === null && CurrentSoftware::of('Bungeecord') === null);
check('other games are left out', CurrentSoftware::of('Rust') === null && CurrentSoftware::of('Paperboy') === null);
check('the version comes from the egg variables', CurrentSoftware::version(['BUILD_NUMBER' => 'latest', 'MINECRAFT_VERSION' => '1.21.1']) === '1.21.1');
check('latest is no version', CurrentSoftware::version(['MINECRAFT_VERSION' => 'latest']) === null);

// SM-B25: the typed name is compared as people see it: spaces at the ends, double spaces, a no-break space and capitals
// do not count. Another name never matches, and nothing typed never matches.
check('SM-B25 the exact name matches', ConfirmName::matches('FTB EVO 2', 'FTB EVO 2'));
check('SM-B25 a space at the end of the typed name matches', ConfirmName::matches('FTB EVO 2', 'FTB EVO 2 '));
check('SM-B25 a server name with a space at the end matches what is shown', ConfirmName::matches('FTB EVO 2 ', 'FTB EVO 2'));
check('SM-B25 a double space or a no-break space in the name matches one space', ConfirmName::matches("FTB  EVO\u{00A0}2", 'FTB EVO 2'));
check('SM-B25 capitals do not count', ConfirmName::matches('FTB EVO 2', 'ftb evo 2'));
check('SM-B25 another name does not match', ! ConfirmName::matches('FTB EVO 2', 'FTB EVO') && ! ConfirmName::matches('FTB EVO 2', 'FTB EVO 3'));
check('SM-B25 nothing typed does not match', ! ConfirmName::matches('FTB EVO 2', '') && ! ConfirmName::matches('FTB EVO 2', '   ') && ! ConfirmName::matches('', ''));

// SM-B26: a modpack server's settings start at the pack and version it runs, so updating it is picking a newer version.
check('SM-B26 an FTB server runs its FTB pack', CurrentSoftware::modpack('FTB Server', ['FTB_MODPACK_ID' => '135', 'FTB_MODPACK_VERSION_ID' => '100123']) === ['modpack' => 'ftb:135', 'modpack_version' => '100123']);
check('SM-B26 a Modrinth server runs its Modrinth pack', CurrentSoftware::modpack('Modrinth Generic', ['PROJECT_ID' => '1KVo5zza', 'VERSION_ID' => 'TZx5yt37']) === ['modpack' => 'modrinth:1KVo5zza', 'modpack_version' => 'TZx5yt37']);
check('SM-B26 a CurseForge server runs its CurseForge pack', CurrentSoftware::modpack('CurseForge Generic', ['PROJECT_ID' => '925200', 'VERSION_ID' => '6000000', 'API_KEY' => '']) === ['modpack' => 'curseforge:925200', 'modpack_version' => '6000000']);
check('SM-B26 a pack without a chosen version keeps the version empty', CurrentSoftware::modpack('FTB Server', ['FTB_MODPACK_ID' => '135', 'FTB_MODPACK_VERSION_ID' => '']) === ['modpack' => 'ftb:135', 'modpack_version' => null]);
check('SM-B26 a server without a pack id has no pack', CurrentSoftware::modpack('Paper', ['MINECRAFT_VERSION' => '1.21.1']) === null && CurrentSoftware::modpack('FTB Server', ['FTB_MODPACK_ID' => '']) === null);
check('SM-B26 an id that is no pack id is left out', CurrentSoftware::modpack('FTB Server', ['FTB_MODPACK_ID' => 'abc"<']) === null);

echo "PASS software\n";
