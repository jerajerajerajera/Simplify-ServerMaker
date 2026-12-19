<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Software;

/**
 * The server name typed to confirm a reinstall, compared as people see it (SM-B25): spaces at the ends, more spaces in
 * a row, a no-break space or a zero-width character and capitals do not count. The page shows the name with its
 * spaces folded, so a name with a space at the end could never be typed exactly. Nothing typed never matches.
 */
final class ConfirmName
{
    public static function matches(string $name, string $typed): bool
    {
        $typed = self::fold($typed);

        return $typed !== '' && hash_equals(self::fold($name), $typed);
    }

    private static function fold(string $text): string
    {
        $text = (string) preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $text);

        return mb_strtolower(trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $text)));
    }
}
