<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Filament\Server\Pages;

use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Simplify\ServerMaker\ServerSettings\SoftwareSection;
use Simplify\ServerMaker\ServerSettings\ToolkitSections;
use Throwable;

/**
 * Server software without Simplify Toolkit: Server Maker only makes new servers, so updating or changing the software
 * of an existing server is in Toolkit (Jeroen, 19-12). This page says so where it used to be, with a way to Toolkit
 * for an administrator. With Toolkit it is a section of Toolkit's server settings and this page does not open.
 */
final class ServerSoftware extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'tabler-packages';

    protected static ?int $navigationSort = 13;

    protected static ?string $slug = 'software';

    protected string $view = 'simplify-servermaker::pages.software';

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && ! ToolkitSections::available() && SoftwareSection::canUse($server);
    }

    public static function getNavigationLabel(): string
    {
        return __('simplify-servermaker::maker.software.title');
    }

    public function getTitle(): string
    {
        return self::getNavigationLabel();
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    /** Where an administrator installs Toolkit: Pelican's Plugins page; null for everybody else. */
    public function pluginsUrl(): ?string
    {
        if (! user()?->isRootAdmin()) {
            return null;
        }
        $resource = 'App\\Filament\\Admin\\Resources\\Plugins\\PluginResource';
        try {
            return class_exists($resource) ? $resource::getUrl(panel: 'admin') : url('/admin/plugins');
        } catch (Throwable) {
            return url('/admin/plugins');
        }
    }
}
