<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Creation;

use App\Models\Allocation;
use App\Models\Node;
use App\Services\Allocations\AssignmentService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * New ports (allocations) on a node, added by an administrator while making a server, so nobody has to leave for
 * Nodes › Allocations first. Pelican's own AssignmentService stores them; ports the node already has are skipped.
 */
final class NewPorts
{
    /** Pelican's limits (AssignmentService): ports below 1024 are not handed out, at most 1000 at a time. */
    public const LOWEST = 1024;

    public const HIGHEST = 65535;

    public const MAX = 1000;

    /**
     * Pure: "27015-27020, 8211" as a sorted list of ports, or null when a part is not a port from LOWEST to HIGHEST, a
     * range runs backwards, or there are more than MAX.
     *
     * @return list<int>|null
     */
    public static function parse(string $text): ?array
    {
        $ports = [];
        foreach (preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (preg_match('/^(\d{1,5})(?:-(\d{1,5}))?$/', $part, $match) !== 1) {
                return null;
            }
            $from = (int) $match[1];
            $to = isset($match[2]) ? (int) $match[2] : $from;
            if ($from < self::LOWEST || $to > self::HIGHEST || $to < $from || $to - $from >= self::MAX) {
                return null;
            }
            foreach (range($from, $to) as $port) {
                $ports[$port] = $port;
            }
            if (count($ports) > self::MAX) {
                return null;
            }
        }
        if ($ports === []) {
            return null;
        }
        ksort($ports);

        return array_values($ports);
    }

    /**
     * The addresses to offer: the ones the node already has ports on, then the node's own (Pelican asks Wings; that
     * may fail or be slow, and then only the first list counts).
     *
     * @return array<string, string>
     */
    public static function ips(Node $node): array
    {
        $ips = Allocation::withoutGlobalScopes()->where('node_id', $node->id)->distinct()->orderBy('ip')->pluck('ip')->all();
        if (method_exists($node, 'ipAddresses')) {
            $ips = [...$ips, ...(array) rescue(fn () => $node->ipAddresses(), [], false)];
        }
        $ips = array_values(array_unique(array_filter(array_map('strval', $ips), fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false)));

        return array_combine($ips, $ips) ?: [];
    }

    /**
     * Adds $ports on $ip to the node, without the ones it already has there.
     *
     * @param  list<int>  $ports  from parse()
     * @return int how many were added
     */
    public static function add(Node $node, string $ip, array $ports): int
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return 0;
        }
        $known = Allocation::withoutGlobalScopes()->where('node_id', $node->id)->where('ip', $ip)->whereIn('port', $ports)
            ->pluck('port')->map(fn ($port) => (int) $port)->all();
        $new = array_values(array_diff($ports, $known));
        if ($new === []) {
            return 0;
        }
        $level = DB::transactionLevel();
        try {
            return count(app(AssignmentService::class)->handle($node, ['allocation_ip' => $ip, 'allocation_ports' => array_map('strval', $new)]));
        } catch (Throwable $exception) {
            // Pelican's service opens a transaction of its own and does not close it when it fails.
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
            throw $exception;
        }
    }
}
