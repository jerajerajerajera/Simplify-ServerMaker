<?php

// SM-B19: a Toolkit that is installed but not running (disabled, or it did not load) can still have its classes found,
// but not its views: the Server Maker then failed with "No hint path defined for [simplify-toolkit]".

declare(strict_types=1);

namespace Simplify\Toolkit\Filament\Components {
    final class MotdEditor {}
}

namespace {
    require __DIR__.'/../bootstrap.php';

    use Simplify\ServerMaker\Toolkit;

    check('without Toolkit nothing of it is used', ! Toolkit::has(Toolkit::KEYS, ['simplify-toolkit' => ['/x']]));
    check('a Toolkit whose classes are there but whose views are not is not used', ! Toolkit::has(Toolkit::MOTD_EDITOR, ['simplify-servermaker' => ['/x']]));
    check('a running Toolkit is used', Toolkit::has(Toolkit::MOTD_EDITOR, ['simplify-toolkit' => ['/x'], 'simplify-servermaker' => ['/x']]));
    check('without a panel to ask, Toolkit is not used', ! Toolkit::has(Toolkit::MOTD_EDITOR));

    // Every use of Toolkit goes through Toolkit::has(), never class_exists() or a use of a Toolkit class alone.
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php' || $file->getFilename() === 'Toolkit.php') {
            continue;
        }
        $code = (string) file_get_contents($file->getPathname());
        if (preg_match('/Simplify\\\\{1,2}Toolkit\\\\{1,2}/', $code)) {
            $found[] = $file->getFilename();
        }
    }
    check('no file names a Toolkit class outside Toolkit.php ('.implode(', ', $found).')', $found === []);

    echo "PASS toolkit\n";
}
