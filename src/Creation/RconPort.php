<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Creation;

/**
 * A game's RCON port (Factorio, ARK and other eggs with an RCON_PORT variable): the Server Maker gives the new server
 * an extra port of its own for it and fills the variable in. Left empty, Factorio stops at its first start; left at the
 * egg's default (ARK: 37015), RCON listens on a port the server does not have, so nothing can reach it (SM-B21). Pure.
 */
final class RconPort
{
    /** RCON_PORT, RCONPORT, RCON_PORT_NUMBER, GAME_RCON_PORT: a variable that holds the RCON port. */
    private const NAME = '/(^|_)RCON_?PORT(_|$)/i';

    public static function is(string $variable): bool
    {
        return preg_match(self::NAME, $variable) === 1;
    }

    /**
     * @param  array<string, string>  $environment
     * @return list<string> the RCON port variables of this environment, in its order
     */
    public static function variables(array $environment): array
    {
        return array_values(array_filter(array_map('strval', array_keys($environment)), self::is(...)));
    }

    /**
     * The RCON port variables set to the given ports, one each, in order.
     *
     * @param  array<string, string>  $environment
     * @param  list<int|string>  $ports
     * @return array<string, string>
     */
    public static function fill(array $environment, array $ports): array
    {
        foreach (self::variables($environment) as $i => $name) {
            if (isset($ports[$i])) {
                $environment[$name] = (string) $ports[$i];
            }
        }

        return $environment;
    }
}
