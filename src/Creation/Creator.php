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
     * @param  list<array{port: int, alias: string|null}>  $rows  the server's own extra ports (PortRows::clean)
     * @param  int|null  $primary  the port players join on, when it is one of the rows (PortRows::primary)
     * @param  string|null  $mainAlias  an alias for the main port (administrators)
     * @param  bool  $addPorts  ports of the rows the node does not have yet are added (administrators, NewPorts)
     */
    public static function create(array $payload, ?callable $checkAllowance = null, array $rows = [], ?int $primary = null, ?string $mainAlias = null, bool $addPorts = false): Server
    {
        try {
            return Cache::lock('simplify-servermaker.create', 30)->block(10, function () use ($payload, $checkAllowance, $rows, $primary, $mainAlias, $addPorts): Server {
                $aliases = [];
                $payload = DB::transaction(function () use ($payload, $checkAllowance, $rows, $primary, $mainAlias, $addPorts, &$aliases): array {
                    $node = Node::query()->whereKey($payload['node_id'])->lockForUpdate()->first();
                    if (! $node || ! Ports::nodes()->whereKey($node->id)->exists()) {
                        self::fail('node_id', 'server.node_denied');
                    }
                    NodeRoom::check($node, ['memory' => (int) $payload['memory'], 'cpu' => (int) $payload['cpu'], 'disk' => (int) $payload['disk']]);
                    $allocation = Allocation::query()->whereKey($payload['allocation_id'])->lockForUpdate()->first();
                    if (! $allocation || $allocation->server_id !== null || (int) $allocation->node_id !== (int) $node->id) {
                        self::fail('allocation_id', 'server.port_taken');
                    }
                    $chosen = self::rowPorts($node, $allocation, $rows, $addPorts);
                    $primaryId = $primary !== null ? (array_search($primary, $chosen, true) ?: null) : null;
                    $payload = self::withPorts($payload, $allocation, $chosen, $primaryId);
                    $aliases = self::aliases($allocation, $mainAlias, $chosen, $rows);
                    if ($checkAllowance) {
                        $checkAllowance();
                    }

                    return $payload;
                });

                // Pelican saves the server before it asks Wings to make it, so this call runs outside our transaction.
                $server = app(ServerCreationService::class)->handle($payload);
                // The aliases once the ports are the server's: Pelican shows an alias instead of the address.
                foreach ($aliases as $id => $alias) {
                    Allocation::withoutGlobalScopes()->whereKey($id)->update(['ip_alias' => $alias]);
                }

                return $server;
            });
        } catch (LockTimeoutException) {
            self::fail('name', 'review.busy');
        }
    }

    /**
     * The allocations of the rows on the main port's address, locked: each must be free. A port the node does not have
     * yet is added first when $addPorts (administrators), else it is not free. Call within the lock and a transaction.
     *
     * @param  list<array{port: int, alias: string|null}>  $rows
     * @return array<int, int> allocation id => port, in the order of the rows
     */
    public static function rowPorts(Node $node, Allocation $main, array $rows, bool $addPorts): array
    {
        $wanted = array_column($rows, 'port');
        if ($wanted === []) {
            return [];
        }
        $find = fn () => Allocation::withoutGlobalScopes()->where('node_id', $node->id)->where('ip', $main->ip)->whereIn('port', $wanted)
            ->lockForUpdate()->get()->keyBy(fn (Allocation $allocation) => (int) $allocation->port);
        $found = $find();
        $missing = array_values(array_diff($wanted, $found->keys()->all()));
        if ($missing !== [] && $addPorts) {
            NewPorts::add($node, (string) $main->ip, $missing);
            $found = $find();
        }
        $chosen = [];
        foreach ($wanted as $port) {
            $allocation = $found->get($port);
            if (! $allocation || $allocation->server_id !== null) {
                throw ValidationException::withMessages(['data.ports' => __('simplify-servermaker::maker.server.ports_taken', ['port' => $port])]);
            }
            $chosen[(int) $allocation->id] = $port;
        }

        return $chosen;
    }

    /**
     * The aliases to give, by allocation id: the main port's and each row's that has one.
     *
     * @param  array<int, int>  $chosen  allocation id => port
     * @param  list<array{port: int, alias: string|null}>  $rows
     * @return array<int, string>
     */
    private static function aliases(Allocation $main, ?string $mainAlias, array $chosen, array $rows): array
    {
        $aliases = [];
        if (($mainAlias = PortRows::alias($mainAlias)) !== null) {
            $aliases[(int) $main->id] = $mainAlias;
        }
        $byPort = array_column($rows, 'alias', 'port');
        foreach ($chosen as $id => $port) {
            if (($alias = PortRows::alias($byPort[$port] ?? null)) !== null) {
                $aliases[$id] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * The ports chosen on the Server step, plus one of its own for each RCON port variable (SM-B21), filled into that
     * variable. Pelican gives them to the server together with the main port (allocation_additional). With $primaryId
     * one of the chosen ports becomes the port players join on, and the main port one of the others. Call within the
     * lock and a transaction.
     *
     * @param  array<string, mixed>  $payload  from Payload::build()
     * @param  array<int, int>  $chosen  allocation id => port (rowPorts)
     * @return array<string, mixed>
     */
    public static function withPorts(array $payload, Allocation $main, array $chosen = [], ?int $primaryId = null): array
    {
        $environment = (array) ($payload['environment'] ?? []);
        $rcon = count(RconPort::variables($environment));
        $rconPorts = $rcon > 0 ? self::extraPorts($main, $rcon, array_keys($chosen)) : [];
        $ids = [...array_keys($chosen), ...array_keys($rconPorts)];
        if ($ids === []) {
            return $payload;
        }
        if ($primaryId !== null && isset($chosen[$primaryId])) {
            $payload['allocation_id'] = $primaryId;
            $ids = [(int) $main->id, ...array_values(array_diff($ids, [$primaryId]))];
        }
        $payload['allocation_additional'] = array_values($ids);
        if ($rconPorts !== []) {
            $payload['environment'] = RconPort::fill($environment, array_values($rconPorts));
        }

        return $payload;
    }

    /**
     * $count free ports of the node on the main port's address, right after it when they can be (ExtraPorts::pick), for
     * the RCON ports.
     * Call within the lock and a transaction.
     *
     * @param  list<int>  $except  allocation ids already given to the server
     * @return array<int, int> allocation id => port, in the order picked
     */
    public static function extraPorts(Allocation $main, int $count, array $except = []): array
    {
        $count = max(0, $count);
        $free = Ports::free((int) $main->node_id)->where('ip', $main->ip)->whereKeyNot([$main->id, ...$except])
            ->lockForUpdate()->pluck('port', 'id')->all();
        $picked = ExtraPorts::pick((int) $main->port, $free, $count);
        if (count($picked) < $count) {
            self::fail('ports', 'server.extra_ports_none');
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
