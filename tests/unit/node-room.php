<?php

// SM-B16: which resource a node has no room for, and how much is left. Same sums as Pelican's Node::isViable().

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

use Simplify\ServerMaker\Creation\NodeRoom;

$node = ['memory' => 8192, 'memory_overallocate' => 0, 'cpu' => 400, 'cpu_overallocate' => 0, 'disk' => 51200, 'disk_overallocate' => 0];
$want = ['memory' => 1024, 'cpu' => 100, 'disk' => 1024];

check('an empty node has room', NodeRoom::short($node, ['memory' => 0, 'cpu' => 0, 'disk' => 0], $want) === null);
check('exactly full still fits', NodeRoom::short($node, ['memory' => 7168, 'cpu' => 300, 'disk' => 50176], $want) === null);
check('RAM is named with what is left', NodeRoom::short($node, ['memory' => 7680, 'cpu' => 0, 'disk' => 0], $want) === ['field' => 'ram', 'left' => 512]);
check('CPU is named, as on a node whose servers already use all its CPU', NodeRoom::short($node, ['memory' => 0, 'cpu' => 400, 'disk' => 0], $want) === ['field' => 'cpu', 'left' => 0]);
check('disk is named', NodeRoom::short($node, ['memory' => 0, 'cpu' => 0, 'disk' => 51000], $want) === ['field' => 'disk', 'left' => 200]);
check('a node already over its limit has 0 left, not less', NodeRoom::short($node, ['memory' => 9000, 'cpu' => 0, 'disk' => 0], $want) === ['field' => 'ram', 'left' => 0]);
check('overallocation counts, as in Pelican', NodeRoom::short([...$node, 'memory_overallocate' => 50], ['memory' => 11264, 'cpu' => 0, 'disk' => 0], $want) === null);
check('a limit of 0 is no limit', NodeRoom::short([...$node, 'cpu' => 0], ['memory' => 0, 'cpu' => 5000, 'disk' => 0], $want) === null);
check('an overallocate of -1 is no limit', NodeRoom::short([...$node, 'disk_overallocate' => -1], ['memory' => 0, 'cpu' => 0, 'disk' => 999999], $want) === null);
check('values as text (Redis, a migrated panel) count the same', NodeRoom::short(array_map('strval', $node), ['memory' => '7680', 'cpu' => '0', 'disk' => '0'], $want) === ['field' => 'ram', 'left' => 512]);

check('the message says what is left of RAM', NodeRoom::message('ram', 512) === 'This node has only 0.5 GB RAM left. Pick less, or another node.', NodeRoom::message('ram', 512));
check('the message says what is left of CPU', NodeRoom::message('cpu', 0) === 'This node has only 0% CPU left. Pick less, or another node.');
check('whole gigabytes have no decimals', NodeRoom::message('disk', 2048) === 'This node has only 2 GB Disk left. Pick less, or another node.', NodeRoom::message('disk', 2048));

echo "PASS node room\n";
