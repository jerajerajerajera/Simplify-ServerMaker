<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Creation;

use App\Models\Allocation;
use App\Models\Node;
use App\Models\Server;
use App\Services\Servers\ServerCreationService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes the server with Pelican's own ServerCreationService, after checking that the node has room and the port is
 * still free. One Server Maker at a time, so two people never get the same port or the last bit of room.
 */
final class Creator
{
    /**
     * @param  array<string, mixed>  $payload  from Payload::build()
     * @param  callable(): void|null  $checkAllowance  throws when a user would go over their allowance
     * @param  int  $extraPorts  free ports of the same address to give the server as well (ExtraPorts::pick)
     */
    public static function create(array $payload, ?callable $checkAllowance = null, int $extraPorts = 0): Server
    {
        try {
            return Cache::lock('simplify-servermaker.create', 30)->block(10, function () use ($payload, $checkAllowance, $extraPorts): Server {
                $payload = DB::transaction(function () use ($payload, $checkAllowance, $extraPorts): array {
                    $node = Node::query()->whereKey($payload['node_id'])->lockForUpdate()->first();
                    if (! $node || ! Ports::nodes()->whereKey($node->id)->exists()) {
                        self::fail('node_id', 'server.node_denied');
                    }
                    NodeRoom::check($node, ['memory' => (int) $payload['memory'], 'cpu' => (int) $payload['cpu'], 'disk' => (int) $payload['disk']]);
                    $allocation = Allocation::query()->whereKey($payload['allocation_id'])->lockForUpdate()->first();
                    if (! $allocation || $allocation->server_id !== null || (int) $allocation->node_id !== (int) $node->id) {
                        self::fail('allocation_id', 'server.port_taken');
                    }
                    $payload = self::withPorts($payload, $allocation, $extraPorts);
                    if ($checkAllowance) {
                        $checkAllowance();
                    }

                    return $payload;
                });

                // Pelican saves the server before it asks Wings to make it, so this call runs outside our transaction.
                return app(ServerCreationService::class)->handle($payload);
            });
        } catch (LockTimeoutException) {
            self::fail('name', 'review.busy');
        }
    }

    /**
     * The extra ports asked for, plus one of its own for each RCON port variable (SM-B21), filled into that variable.
     * Pelican gives them to the server together with the main port (allocation_additional). Call within the lock and a
     * transaction.
     *
     * @param  array<string, mixed>  $payload  from Payload::build()
     * @return array<string, mixed>
     */
    public static function withPorts(array $payload, Allocation $main, int $extraPorts): array
    {
        $extraPorts = min(max(0, $extraPorts), ExtraPorts::MAX);
        $environment = (array) ($payload['environment'] ?? []);
        $rcon = count(RconPort::variables($environment));
        if ($extraPorts + $rcon === 0) {
            return $payload;
        }
        $ports = self::extraPorts($main, $extraPorts + $rcon);
        $payload['allocation_additional'] = array_keys($ports);
        $payload['environment'] = RconPort::fill($environment, array_slice(array_values($ports), $extraPorts));

        return $payload;
    }

    /**
     * $count free ports of the node on the main port's address, right after it when they can be (ExtraPorts::pick).
     * Call within the lock and a transaction.
     *
     * @return array<int, int> allocation id => port, in the order picked
     */
    public static function extraPorts(Allocation $main, int $count): array
    {
        $count = max(0, $count);
        $free = Ports::free((int) $main->node_id)->where('ip', $main->ip)->whereKeyNot($main->id)
            ->lockForUpdate()->pluck('port', 'id')->all();
        $picked = ExtraPorts::pick((int) $main->port, $free, $count);
        if (count($picked) < $count) {
            self::fail('extra_ports', 'server.extra_ports_none');
        }

        $ports = [];
        foreach ($picked as $id) {
            $ports[$id] = (int) $free[$id];
        }

        return $ports;
    }

    private static function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages(['data.'.$field => __('simplify-servermaker::maker.'.$key)]);
    }
}
