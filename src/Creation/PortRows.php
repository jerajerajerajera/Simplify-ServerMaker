<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Creation;

/**
 * The Server step's own ports (tester Markus, 14-12): each extra port on a row of its own with an alias, instead of a
 * number of ports picked right after the main one. Pure: what the form sent, cleaned.
 */
final class PortRows
{
    /** Pelican keeps an allocation's alias (ip_alias) in a column of 191 characters. */
    public const ALIAS_MAX = 191;

    /**
     * The rows as [port, alias], without empty rows, the main port and ports given twice; at most $max. An alias only
     * when $aliases (administrators: Pelican lets only them change an allocation).
     *
     * @return list<array{port: int, alias: string|null}>
     */
    public static function clean(mixed $rows, int $mainPort, int $max, bool $aliases): array
    {
        $out = [];
        $seen = [$mainPort => true];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $port = is_array($row) && is_numeric($row['port'] ?? null) ? (int) $row['port'] : 0;
            if ($port < 1 || isset($seen[$port])) {
                continue;
            }
            $seen[$port] = true;
            $out[] = ['port' => $port, 'alias' => $aliases ? self::alias($row['alias'] ?? null) : null];
        }

        return array_slice($out, 0, max(0, $max));
    }

    /** A port that may be asked for: from 1024 to 65535, as Pelican hands them out. */
    public static function valid(mixed $port): bool
    {
        return is_numeric($port) && (int) $port == $port && (int) $port >= NewPorts::LOWEST && (int) $port <= NewPorts::HIGHEST;
    }

    /** An alias as Pelican can keep it: one line of text, trimmed, at most ALIAS_MAX characters; null when empty. */
    public static function alias(mixed $alias): ?string
    {
        if (! is_string($alias)) {
            return null;
        }
        $alias = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $alias));

        return $alias === '' ? null : mb_substr($alias, 0, self::ALIAS_MAX);
    }

    /**
     * The port players join on: the main port, unless $primary names one of the rows.
     *
     * @param  list<array{port: int, alias: string|null}>  $rows
     */
    public static function primary(mixed $primary, int $mainPort, array $rows): int
    {
        $primary = is_numeric($primary) ? (int) $primary : 0;

        return in_array($primary, array_column($rows, 'port'), true) ? $primary : $mainPort;
    }

    /**
     * The free port to suggest on a new row: the first free one after the main port and the rows, else the nearest below.
     *
     * @param  list<int>  $free  free ports on the main port's address
     * @param  list<int>  $taken  the main port and the rows
     */
    public static function suggest(array $free, int $mainPort, array $taken): ?int
    {
        $left = array_values(array_diff(array_map('intval', $free), array_map('intval', $taken)));
        if ($left === []) {
            return null;
        }
        $picked = ExtraPorts::pick($mainPort, array_combine($left, $left), 1);

        return $picked === [] ? null : (int) $picked[0];
    }
}
