<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Simplify\ServerMaker\Creation\ApplyFirstSettings;
use Simplify\ServerMaker\Livewire\MakerSettingsForm;
use Simplify\ServerMaker\Livewire\SteamConnection;
use Simplify\ServerMaker\Problems\ServerMakerProblems;
use Simplify\ServerMaker\ServerMakerAddon;
use Simplify\ServerMaker\ServerSettings\ToolkitSections;
use Simplify\ServerMaker\Software\PackUpdate;

final class ServerMakerProvider extends ServiceProvider
{
    public function register(): void
    {
        // Only a class name: Simplify loads it when it asks for its add-ons, so without Simplify nothing is loaded.
        $this->app->tag([ServerMakerAddon::class], 'simplify.addons');
        // Simplify-Explain asks this for the lines behind an error the Server Maker showed.
        $this->app->tag([ServerMakerProblems::class], 'simplify.problems');
        // Simplify Toolkit's server settings show Server software and Performance as their sections.
        $this->app->tag([ToolkitSections::class], 'simplify.server-settings-sections');
    }

    public function boot(): void
    {
        Livewire::component('simplify-servermaker-steam-connection', SteamConnection::class);
        Livewire::component('simplify-servermaker-settings-form', MakerSettingsForm::class);
        // The first settings of a new server are written by Pelican's scheduler, so they need no queue worker.
        $this->app->booted(function () {
            Schedule::command('simplify-servermaker:first-settings')->everyMinute()->withoutOverlapping(10);
        });
        // And straight after Wings reports a finished installation (SM-B15), so the EULA ticked in the Server Maker is
        // there before anyone presses First start. After the answer to Wings, which waits for it.
        Event::listen('App\\Events\\Server\\Installed', function (object $event): void {
            if (($event->successful ?? false) && isset($event->server)) {
                $serverId = (int) $event->server->id;
                $this->app->terminating(fn () => ApplyFirstSettings::writeSoon($serverId));
            }
            // A pack update waits for this installation: start the server now rather than at the next minute.
            if (isset($event->server)) {
                $server = $event->server;
                $this->app->terminating(function () use ($server): void {
                    if (PackUpdate::running($server)) {
                        PackUpdate::advance($server);
                    }
                });
            }
        });
    }
}
