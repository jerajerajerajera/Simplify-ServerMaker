<?php

// SM-B16: which resource a node has no room for, and how much is left. Same sums as Pelican's Node::isViable().

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

use Simplify\ServerMaker\Creation\NodeRoom;

$node = ['memory' => 8192, 'memory_overallocate' => 0, 'cpu' => 400, 'cpu_overallocate' => 0, 'disk' => 51200, 'disk_overallocate' => 0];
$want = ['memory' => 1024, 'cpu' => 100, 'disk' => 1024];

check('an empty node has room', NodeRoom::short($node, ['memory' => 0, 'cpu' => 0, 'disk' => 0], $want) === null);
check('exactly full still fits', NodeRoom::short($node, ['memory' => 7168, 'cpu' => 300, 'disk' => 50176], $want) === null);
check('RAM is named with what is left', NodeRoom::short($node, ['memory' => 7680, 'cpu' => 0, 'disk' => 0], $want) === ['field' => 'ram', 'left' => 512, 'limit' => 8192, 'used' => 7680]);
check('CPU is named, as on a node whose servers already use all its CPU', NodeRoom::short($node, ['memory' => 0, 'cpu' => 400, 'disk' => 0], $want) === ['field' => 'cpu', 'left' => 0, 'limit' => 400, 'used' => 400]);
check('disk is named', NodeRoom::short($node, ['memory' => 0, 'cpu' => 0, 'disk' => 51000], $want) === ['field' => 'disk', 'left' => 200, 'limit' => 51200, 'used' => 51000]);
check('a node already over its limit has 0 left, not less', NodeRoom::short($node, ['memory' => 9000, 'cpu' => 0, 'disk' => 0], $want) === ['field' => 'ram', 'left' => 0, 'limit' => 8192, 'used' => 9000]);
check('overallocation counts, as in Pelican', NodeRoom::short([...$node, 'memory_overallocate' => 50], ['memory' => 11264, 'cpu' => 0, 'disk' => 0], $want) === null);
check('a limit of 0 is no limit', NodeRoom::short([...$node, 'cpu' => 0], ['memory' => 0, 'cpu' => 5000, 'disk' => 0], $want) === null);
check('an overallocate of -1 is no limit', NodeRoom::short([...$node, 'disk_overallocate' => -1], ['memory' => 0, 'cpu' => 0, 'disk' => 999999], $want) === null);
check('values as text (Redis, a migrated panel) count the same', NodeRoom::short(array_map('strval', $node), ['memory' => '7680', 'cpu' => '0', 'disk' => '0'], $want) === ['field' => 'ram', 'left' => 512, 'limit' => 8192, 'used' => 7680]);

// SM-B17: on an empty node the limit itself is too low (Pelican does not check it when an admin makes a server), so
// the message has to show the limit: a CPU limit of 4 (typed as cores) or a RAM limit of 16 (typed in GB).
check('an empty node with a CPU limit typed as cores is named, with its limit', NodeRoom::short([...$node, 'cpu' => 4], ['memory' => 0, 'cpu' => 0, 'disk' => 0], $want) === ['field' => 'cpu', 'left' => 4, 'limit' => 4, 'used' => 0]);
check('an empty node with a RAM limit typed in GB is named, with its limit', NodeRoom::short([...$node, 'memory' => 16], ['memory' => 0, 'cpu' => 0, 'disk' => 0], $want) === ['field' => 'ram', 'left' => 16, 'limit' => 16, 'used' => 0]);
check('the message shows what is left, the limit and what is reserved', NodeRoom::message('ram', 16, 16, 0) === 'This node has only 16 MB RAM left to reserve (its limit is 16 MB, its servers have 0 MB reserved). Pick less, or another node.', NodeRoom::message('ram', 16, 16, 0));
check('the message shows CPU in %', NodeRoom::message('cpu', 4, 4, 0) === 'This node has only 4% CPU left to reserve (its limit is 4%, its servers have 0% reserved). Pick less, or another node.');
// SM-B20 (Khion): a root administrator who goes over gets a warning that says reserved, not used, with the total after.
check('a root administrator is warned with what would be reserved, not with an error', NodeRoom::warning('ram', 104141, 32051) === "This node's servers would then have 101.7 GB RAM reserved, above its limit of 31.3 GB.", NodeRoom::warning('ram', 104141, 32051));
check('no text says servers use what they only reserved', ! str_contains(NodeRoom::message('ram', 0, 32051, 102093), ' use ') && ! str_contains(NodeRoom::warning('ram', 104141, 32051), ' use '));
check('GB from 1 GB up, whole without decimals', NodeRoom::amount('disk', 2048) === '2 GB' && NodeRoom::amount('ram', 1536) === '1.5 GB' && NodeRoom::amount('ram', 512) === '512 MB');

echo "PASS node room\n";
