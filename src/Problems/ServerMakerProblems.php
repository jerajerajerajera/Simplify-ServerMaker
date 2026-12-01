<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Problems;

use App\Models\Allocation;
use App\Models\Node;
use App\Models\User;
use Simplify\ServerMaker\Access;
use Simplify\ServerMaker\Creation\Ports;

/**
 * The Server Maker's errors for Simplify-Explain (tag simplify.problems): who may see one, and the lines behind it.
 * Only the person who got the error and root admins; the exception and its trace only for root admins. A node without a
 * free port ("simplify-servermaker:no-port:<node id>") is no failure but a state: everyone who may make servers there
 * can have it explained while it lasts.
 */
final class ServerMakerProblems
{
    private const TITLES = [
        'create' => 'simplify-servermaker::maker.review.failed',
        'software' => 'simplify-servermaker::maker.software.failed',
        'token' => 'simplify-servermaker::maker.steam.token_failed',
    ];

    private const CONTEXT = [
        'create' => 'Creating a game server with the Server Maker (a Pelican panel plugin) failed.',
        'software' => 'Changing the server software of a Minecraft server with the Server Maker failed; the old settings were restored.',
        'token' => 'Creating a Steam game server login token with the user\'s own Steam Web API key failed.',
    ];

    public const NO_PORT = 'simplify-servermaker:no-port:';

    public static function noPortId(int $nodeId): string
    {
        return self::NO_PORT.$nodeId;
    }

    public function canExplainProblem(string $id, User $user): bool
    {
        if (str_starts_with($id, self::NO_PORT)) {
            return $this->noPortNode($id, $user) !== null;
        }
        $record = ProblemLog::find($id);

        return $record !== null && ($user->isRootAdmin() || $record['user_id'] === (int) $user->id);
    }

    /** @return array{title: string, context: string, lines: list<string>}|null */
    public function explainProblem(string $id, User $user): ?array
    {
        if (str_starts_with($id, self::NO_PORT)) {
            return $this->noPort($id, $user);
        }
        $record = ProblemLog::find($id);
        if ($record === null || ! $this->canExplainProblem($id, $user)) {
            return null;
        }
        $lines = [$record['message'], ...($user->isRootAdmin() ? $record['trace'] : [])];

        return [
            'title' => (string) __(self::TITLES[$record['kind']]),
            'context' => self::CONTEXT[$record['kind']],
            'lines' => array_slice(array_filter($lines, fn ($line) => $line !== ''), 0, 100),
        ];
    }

    /** @return array{title: string, context: string, lines: list<string>}|null */
    private function noPort(string $id, User $user): ?array
    {
        $node = $this->noPortNode($id, $user);
        if ($node === null) {
            return null;
        }
        $total = Allocation::withoutGlobalScopes()->where('node_id', $node->id)->count();

        return [
            'title' => (string) __('simplify-servermaker::maker.server.no_port', ['node' => $node->name]),
            'context' => 'Making a game server with the Server Maker (a Pelican panel plugin): the chosen node has no free allocation '
                .'(IP address and port), so no server can be made there. Admins add allocations in Pelican under Admin, Nodes, the node, Allocations.',
            'lines' => ['Node: '.$node->name, 'Allocations on this node: '.$total.', free: 0'],
        ];
    }

    /** The node of a no-port id, while this user may make servers there and it still has no free port. */
    private function noPortNode(string $id, User $user): ?Node
    {
        $nodeId = (int) substr($id, strlen(self::NO_PORT));
        if (! Access::canUse($user) || Ports::first($nodeId) !== null) {
            return null;
        }
        $node = Access::nodes()->find($nodeId);

        return $node instanceof Node ? $node : null;
    }
}
