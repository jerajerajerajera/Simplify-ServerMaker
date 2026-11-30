<?php

// New ports while making a server (tester, rc.1): what an administrator types becomes a list of ports, within
// Pelican's limits (1024-65535, at most 1000 at a time).

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

use Simplify\ServerMaker\Creation\NewPorts;

check('one port', NewPorts::parse('27015') === [27015]);
check('a range and a port, with commas and spaces', NewPorts::parse('27015-27017, 8211') === [8211, 27015, 27016, 27017]);
check('a port twice counts once', NewPorts::parse('25565 25565,25565-25566') === [25565, 25566]);
check('nothing typed is not a list', NewPorts::parse('  ') === null);
check('below 1024 is refused', NewPorts::parse('80') === null && NewPorts::parse('1000-1030') === null);
check('above 65535 is refused', NewPorts::parse('65536') === null);
check('a range that runs backwards is refused', NewPorts::parse('27020-27015') === null);
check('text is refused', NewPorts::parse('27015, abc') === null && NewPorts::parse('27015-') === null);
check('at most 1000 ports', count(NewPorts::parse('20000-20999') ?? []) === 1000 && NewPorts::parse('20000-21000') === null
    && NewPorts::parse('20000-20999, 30000') === null);

echo "PASS new ports\n";
