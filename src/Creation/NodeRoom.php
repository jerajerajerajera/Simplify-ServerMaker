<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Creation;

use App\Models\Node;
use Filament\Notifications\Notification;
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
     * Throws a ValidationException on the field that does not fit on $node, saying how much is left. Root administrators
     * may go over the node's limit, as in Pelican's own forms (Jeroen, 8-12): for them nothing is thrown, and with $warn
     * they get a warning that says what would then be reserved, not an error (SM-B20).
     *
     * @param  array<string, int>  $want  memory, cpu, disk to add (MB, %, MB)
     * @return string|null the message a root administrator went over the limit with, else null
     */
    public static function check(Node $node, array $want, bool $warn = false, string $prefix = 'data.'): ?string
    {
        $short = self::short(self::limits($node), self::used($node), $want);
        if ($short === null) {
            return null;
        }
        if (! self::mayGoOver()) {
            throw ValidationException::withMessages([$prefix.$short['field'] => self::message($short['field'], $short['left'], $short['limit'], $short['used'])]);
        }
        $message = self::warning($short['field'], $short['used'] + (int) ($want[self::RESOURCES[$short['field']]] ?? 0), $short['limit']);
        if ($warn) {
            Notification::make()->title($message)->body(__('simplify-servermaker::maker.resources.over_limit'))->warning()->send();
        }

        return $message;
    }

    /** Only root administrators, never someone making servers from an allowance or a role with create rights. */
    public static function mayGoOver(): bool
    {
        return (bool) user()?->isRootAdmin();
    }

    /**
     * "0.7 GB RAM · 0% CPU free" for the node choice, or "no limits" (SM-B17 follow-up).
     */
    public static function free(Node $node): string
    {
        $limits = self::limits($node);
        $used = self::used($node);
        $parts = [];
        foreach (self::RESOURCES as $field => $column) {
            $limit = (int) ($limits[$column] ?? 0);
            $over = (int) ($limits[$column.'_overallocate'] ?? 0);
            if ($limit > 0 && $over >= 0) {
                $left = max(0, (int) floor($limit * (1 + $over / 100)) - $used[$column]);
                $parts[] = self::amount($field, $left).' '.__('simplify-servermaker::maker.resources.'.$field);
            }
        }

        return $parts === []
            ? __('simplify-servermaker::maker.server.node_no_limits')
            : __('simplify-servermaker::maker.server.node_free', ['amounts' => implode(' · ', $parts)]);
    }

    /** @return array<string, mixed> */
    private static function limits(Node $node): array
    {
        return $node->only(['memory', 'memory_overallocate', 'cpu', 'cpu_overallocate', 'disk', 'disk_overallocate']);
    }

    /** @return array<string, int> what the node's servers have together, per column */
    private static function used(Node $node): array
    {
        $used = [];
        foreach (self::RESOURCES as $column) {
            $used[$column] = (int) $node->servers()->sum($column);
        }

        return $used;
    }

    /**
     * "This node has only 512 MB RAM left to reserve (its limit is 2 GB, its servers have 1.5 GB reserved)…", in the
     * user's language. The limit is in it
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

    /**
     * The warning for a root administrator who goes over the limit: "This node's servers would then have 101.7 GB RAM
     * reserved, above its limit of 31.3 GB." Reserved, not used: what the servers may use at most (SM-B20).
     */
    public static function warning(string $field, int $total, int $limit): string
    {
        return __('simplify-servermaker::maker.resources.over_reserved', [
            'total' => self::amount($field, $total),
            'resource' => __('simplify-servermaker::maker.resources.'.$field),
            'limit' => self::amount($field, $limit),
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
