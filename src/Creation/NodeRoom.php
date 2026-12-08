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
     * Pure: the first resource that does not fit, with what is left of it, or null when everything fits.
     *
     * @param  array<string, int|float|string|null>  $node  memory, memory_overallocate, cpu, cpu_overallocate, disk, disk_overallocate
     * @param  array<string, int|float|string|null>  $used  memory, cpu, disk the node's servers have together
     * @param  array<string, int>  $want  memory, cpu, disk to add (MB, %, MB)
     * @return array{field: string, left: int}|null
     */
    public static function short(array $node, array $used, array $want): ?array
    {
        foreach (self::RESOURCES as $field => $column) {
            $limit = (int) ($node[$column] ?? 0);
            $over = (int) ($node[$column.'_overallocate'] ?? 0);
            if ($limit <= 0 || $over < 0) {
                continue;
            }
            $left = (int) floor($limit * (1 + $over / 100) - (int) ($used[$column] ?? 0));
            if ((int) ($want[$column] ?? 0) > $left) {
                return ['field' => $field, 'left' => max(0, $left)];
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
            throw ValidationException::withMessages([$prefix.$short['field'] => self::message($short['field'], $short['left'])]);
        }
    }

    /** "This node has 0.5 GB RAM left…", in the user's language. */
    public static function message(string $field, int $left): string
    {
        $amount = $field === 'cpu' ? $left.'%' : rtrim(rtrim(number_format($left / 1024, 1, '.', ''), '0'), '.').' GB';

        return __('simplify-servermaker::maker.resources.no_room', [
            'left' => $amount,
            'resource' => __('simplify-servermaker::maker.resources.'.$field),
        ]);
    }
}
