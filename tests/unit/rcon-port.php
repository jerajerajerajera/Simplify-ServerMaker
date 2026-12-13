<?php

// SM-B21: Factorio with RCON stopped at its first start because RCON_PORT stayed empty; ARK kept 37015, a port the
// server does not have. The Server Maker gives each RCON port variable a port of the server and fills it in.

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

use Simplify\ServerMaker\Creation\RconPort;

check('RCON_PORT is an RCON port', RconPort::is('RCON_PORT') && RconPort::is('RCONPORT') && RconPort::is('rcon_port') && RconPort::is('GAME_RCON_PORT'));
check('other ports and RCON settings are not', ! RconPort::is('SERVER_PORT') && ! RconPort::is('RCON_PASSWORD') && ! RconPort::is('ENABLE_RCON') && ! RconPort::is('QUERY_PORT') && ! RconPort::is('PORCON_PORT'));
$factorio = ['FACTORIO_VERSION' => 'latest', 'ENABLE_RCON' => 'true', 'RCON_PASSWORD' => 'x', 'RCON_PORT' => ''];
check('Factorio\'s empty RCON port is found', RconPort::variables($factorio) === ['RCON_PORT']);
check('Factorio\'s empty RCON port is filled in', RconPort::fill($factorio, [27016])['RCON_PORT'] === '27016');
check('ARK\'s default 37015 is replaced by a port of the server', RconPort::fill(['RCON_PORT' => '37015', 'QUERY_PORT' => '27015'], ['7778']) === ['RCON_PORT' => '7778', 'QUERY_PORT' => '27015']);
check('an egg without RCON port is left as it is', RconPort::variables(['SERVER_NAME' => 'x']) === [] && RconPort::fill(['SERVER_NAME' => 'x'], [1]) === ['SERVER_NAME' => 'x']);

echo "PASS rcon port\n";
