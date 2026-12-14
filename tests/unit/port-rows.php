<?php

// Ports as rows on the Server step (tester Markus, 14-12): each extra port with its own alias, and the port players join on.

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

use Simplify\ServerMaker\Creation\PortRows;

$rows = [['port' => '27016', 'alias' => ' Valheim Query '], ['port' => 25565], ['port' => 27016], [], 'x', ['port' => 27017, 'alias' => '']];
check('rows: the main port, doubles and empty rows go', PortRows::clean($rows, 25565, 10, true) === [
    ['port' => 27016, 'alias' => 'Valheim Query'],
    ['port' => 27017, 'alias' => null],
]);
check('rows: no aliases for players', PortRows::clean($rows, 25565, 10, false)[0]['alias'] === null);
check('rows: at most the limit', count(PortRows::clean($rows, 25565, 1, true)) === 1 && PortRows::clean($rows, 25565, 0, true) === []);
check('rows: nothing sent', PortRows::clean(null, 25565, 10, true) === []);
check('port: from 1024 to 65535', PortRows::valid(1024) && PortRows::valid('65535') && ! PortRows::valid(1023) && ! PortRows::valid(65536));
check('port: whole numbers only', ! PortRows::valid('27015.5') && ! PortRows::valid('abc') && ! PortRows::valid(null));
check('alias: one line, trimmed', PortRows::alias("Game\nPort\t") === 'Game Port');
check('alias: empty is none', PortRows::alias('   ') === null && PortRows::alias(null) === null && PortRows::alias(5) === null);
check('alias: as long as Pelican keeps', mb_strlen((string) PortRows::alias(str_repeat('é', 300))) === PortRows::ALIAS_MAX);
$clean = PortRows::clean($rows, 25565, 10, true);
check('primary: one of the rows', PortRows::primary('27017', 25565, $clean) === 27017);
check('primary: else the main port', PortRows::primary(30000, 25565, $clean) === 25565 && PortRows::primary(null, 25565, $clean) === 25565);
check('suggest: the free port right after the main one', PortRows::suggest([25566, 25567, 25560], 25565, [25565]) === 25566);
check('suggest: skips ports already on a row', PortRows::suggest([25566, 25567], 25565, [25565, 25566]) === 25567);
check('suggest: else the nearest below', PortRows::suggest([25560, 25564], 25565, [25565]) === 25564);
check('suggest: none free', PortRows::suggest([25566], 25565, [25565, 25566]) === null);

echo "PASS port-rows\n";
