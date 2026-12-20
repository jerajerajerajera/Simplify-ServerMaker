<?php

declare(strict_types=1);

namespace Simplify\ServerMaker;

use Illuminate\View\FileViewFinder;
use Throwable;

/**
 * Whether Simplify Toolkit runs, without needing it. Its classes alone do not say so: a Toolkit that is installed but
 * disabled (or did not load) can still have its classes found, while its views and texts are not registered, so its
 * MOTD maker failed with "No hint path defined for [simplify-toolkit]" (SM-B19). Toolkit runs when its views are there.
 */
final class Toolkit
{
    public const MOTD_EDITOR = 'Simplify\\Toolkit\\Filament\\Components\\MotdEditor';

    public const KEYS = 'Simplify\\Toolkit\\Services\\Keys';

    public const AUTOMATIC_BACKUPS = 'Simplify\\Toolkit\\Services\\AutomaticBackups';

    public const SETTINGS_SECTIONS = 'Simplify\\Toolkit\\Services\\SettingsSections';

    /** Toolkit's own Server software for existing servers; Server Maker then leaves its own out. */
    public const SERVER_SOFTWARE = 'Simplify\\Toolkit\\Services\\ServerSoftware';

    private const VIEWS = 'simplify-toolkit';

    /**
     * Whether this Toolkit class can be used: Toolkit runs and has the class.
     *
     * @param  array<string, mixed>|null  $hints  the panel's view namespaces; only tests pass them
     */
    public static function has(string $class, ?array $hints = null): bool
    {
        if (! class_exists($class)) {
            return false;
        }
        try {
            if ($hints === null) {
                $finder = app('view')->getFinder();
                $hints = $finder instanceof FileViewFinder ? $finder->getHints() : [];
            }
        } catch (Throwable) {
            return false;
        }

        return array_key_exists(self::VIEWS, $hints);
    }
}
