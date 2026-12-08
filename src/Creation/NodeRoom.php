<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Creation;

use App\Models\Node;
use Illuminate\Validation\ValidationException;

/**
 * Whether a node has room for more RAM, CPU and disk, and which one it lacks. Same sums as Pelican's Node::isViable()
 * (limit × (1 + overallocate %), a limit of 0 or an overallocate of -1 means no limit), but it says which resource is
 * short and how much is left, so "no room" no longer leaves people guessing (SM-B16).
 */
final class NodeRoom
{
    /** Form field => node column. */
    public const RESOURCES = ['ram' => 'memory', 'cpu' => 'cpu', 'disk' => 'disk'];

    /**
     * Pure: the first resource that does not fit, with what is left of it, the node's limit (with overallocation) and
     * what its servers use, or null when everything fits.
     *
     * @param  array<string, int|float|string|null>  $node  memory, memory_overallocate, cpu, cpu_overallocate, disk, disk_overallocate
     * @param  array<string, int|float|string|null>  $used  memory, cpu, disk the node's servers have together
     * @param  array<string, int>  $want  memory, cpu, disk to add (MB, %, MB)
     * @return array{field: string, left: int, limit: int, used: int}|null
     */
    public static function short(array $node, array $used, array $want): ?array
    {
        foreach (self::RESOURCES as $field => $column) {
            $limit = (int) ($node[$column] ?? 0);
            $over = (int) ($node[$column.'_overallocate'] ?? 0);
            if ($limit <= 0 || $over < 0) {
                continue;
            }
            $total = (int) floor($limit * (1 + $over / 100));
            $inUse = (int) ($used[$column] ?? 0);
            if ((int) ($want[$column] ?? 0) > $total - $inUse) {
                return ['field' => $field, 'left' => max(0, $total - $inUse), 'limit' => $total, 'used' => $inUse];
            }
        }

        return null;
    }

    /**
     * Throws a ValidationException on the field that does not fit on $node, saying how much is left.
     *
     * @param  array<string, int>  $want  memory, cpu, disk to add (MB, %, MB)
     */
    public static function check(Node $node, array $want, string $prefix = 'data.'): void
    {
        $used = [];
        foreach (self::RESOURCES as $column) {
            $used[$column] = (int) $node->servers()->sum($column);
        }
        $short = self::short($node->only(['memory', 'memory_overallocate', 'cpu', 'cpu_overallocate', 'disk', 'disk_overallocate']), $used, $want);
        if ($short !== null) {
            throw ValidationException::withMessages([$prefix.$short['field'] => self::message($short['field'], $short['left'], $short['limit'], $short['used'])]);
        }
    }

    /**
     * "This node has only 512 MB RAM left (limit 2 GB, in use 1.5 GB)…", in the user's language. The limit is in it
     * because Pelican does not check node limits when an admin makes a server, so a node limit set too low (a CPU
     * limit typed as cores, a RAM limit typed in GB) only shows up here, on an empty node (SM-B17).
     */
    public static function message(string $field, int $left, int $limit, int $used): string
    {
        return __('simplify-servermaker::maker.resources.no_room', [
            'left' => self::amount($field, $left),
            'resource' => __('simplify-servermaker::maker.resources.'.$field),
            'limit' => self::amount($field, $limit),
            'used' => self::amount($field, $used),
        ]);
    }

    /** CPU in %, RAM and disk in MB below 1 GB, else in GB with at most one decimal. */
    public static function amount(string $field, int $value): string
    {
        if ($field === 'cpu') {
            return $value.'%';
        }

        return $value < 1024 ? $value.' MB' : rtrim(rtrim(number_format($value / 1024, 1, '.', ''), '0'), '.').' GB';
    }
}
