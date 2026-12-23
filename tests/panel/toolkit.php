<?php

// With Simplify Toolkit installed (run after smoke.php, from the panel folder): the wizard uses Toolkit's MOTD maker
// and offers an own automatic backup schedule.

use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Simplify\ServerMaker\CoreApi;
use Simplify\ServerMaker\Creation\BackupSchedule;
use Simplify\ServerMaker\Filament\Admin\Pages\ServerMaker;
use Simplify\ServerMaker\Filament\App\Pages\ServerMaker as AppServerMaker;
use Simplify\ServerMaker\Filament\Server\Pages\Performance;
use Simplify\ServerMaker\Filament\Server\Pages\ServerSoftware;
use Simplify\ServerMaker\Games\BundledEggs;
use Simplify\ServerMaker\Modpacks\CurseForge;
use Simplify\ServerMaker\Modpacks\Remote;
use Simplify\ServerMaker\ServerSettings\SoftwareSection;
use Simplify\ServerMaker\ServerSettings\ToolkitSections;
use Simplify\ServerMaker\Settings;
use Simplify\ServerMaker\Software\Startup;
use Simplify\ServerMaker\Toolkit;
use Simplify\Toolkit\Filament\Server\Pages\ServerSettings;
use Simplify\Toolkit\Services\AutomaticBackups;
use Simplify\Toolkit\Services\Keys;
use Simplify\Toolkit\Services\SettingsSections;

define('LARAVEL_START', microtime(true));
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Filament::setCurrentPanel(Filament::getPanel('admin'));

$admin = User::where('email', 'smoke-maker@example.com')->firstOrFail();
$admin->syncRoles(Role::getRootAdmin());
$failed = false;

function step(string $what, callable $run): void
{
    global $failed;
    try {
        $run();
        echo "PASS $what\n";
    } catch (Throwable $e) {
        $failed = true;
        echo "FAIL $what: ".get_class($e).': '.substr($e->getMessage(), 0, 400).' ('.basename($e->getFile()).':'.$e->getLine().")\n";
    }
}

step('the MOTD uses Toolkit\'s MOTD maker', function () use ($admin) {
    Livewire::actingAs($admin)->test(ServerMaker::class)
        ->call('pickGame', 'minecraft', 'plugins')
        ->assertSeeHtml('simplifyMotdEditor');
});

step('the Resources step offers an own backup schedule with the panel\'s values', function () use ($admin) {
    if (! BackupSchedule::available()) {
        throw new RuntimeException('Toolkit\'s automatic backups are not seen');
    }
    $panel = AutomaticBackups::panel();
    Livewire::actingAs($admin)->test(ServerMaker::class)
        ->assertSet('data.backup_schedule', false)
        ->assertSet('data.backup_every', (int) $panel->every_minutes)
        ->assertSet('data.backup_keep', (int) $panel->keep);
});

step('Performance is a section of Toolkit\'s server settings; Server software is Toolkit\'s own, never twice', function () use ($admin) {
    $ours = array_filter(iterator_to_array(app()->tagged(SettingsSections::TAG)), fn ($sections) => $sections instanceof ToolkitSections);
    if (count($ours) !== 1) {
        throw new RuntimeException('Toolkit does not see the Server Maker\'s sections');
    }
    $sections = reset($ours);
    // A Toolkit with its own Server software: Server Maker leaves its own out. An older one keeps Server Maker's.
    $own = Toolkit::has(Toolkit::SERVER_SOFTWARE);
    $paper = Egg::query()->where('name', 'Paper')->firstOrFail();
    // The smoke's node has no memory limit, so new limits fit.
    $node = Node::query()->where('name', 'smoke-maker')->firstOrFail();
    $server = Server::factory()->create(['owner_id' => $admin->id, 'node_id' => $node->id, 'egg_id' => $paper->id, 'name' => 'smoke-settings', 'installed_at' => now(), 'memory' => 4096, 'cpu' => 100, 'disk' => 10240]);
    Startup::write($server, ['egg_id' => $paper->id, 'image' => (string) $server->image, 'startup' => (string) $server->startup, 'environment' => ['MINECRAFT_VERSION' => '1.21.1']]);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server);
    auth()->setUser($admin);
    if (ServerSoftware::canAccess() || Performance::canAccess()) {
        throw new RuntimeException('the Server software or Performance page still opens next to the sections');
    }
    $headings = array_map(fn ($section) => (string) $section->getHeading(), $sections->serverSettingsSections($server));
    if ($headings !== ($own ? ['Performance'] : ['Server software', 'Performance'])) {
        throw new RuntimeException('the sections are not as expected: '.json_encode($headings));
    }
    // On Toolkit's page, after its own sections: Server software once (Toolkit's or ours), the limits.
    $html = Livewire::actingAs($admin)->test(ServerSettings::class)->html();
    foreach (['Server software', 'Type smoke-settings to confirm', 'Performance', 'New limits apply after the next restart.'] as $text) {
        if (! str_contains($html, $text)) {
            throw new RuntimeException("Toolkit's server settings do not show: $text");
        }
    }
    if (substr_count($html, 'Type smoke-settings to confirm') !== 1) {
        throw new RuntimeException('Server software shows twice');
    }
    $state = $sections->serverSettingsFill($server);
    if ((string) $state['ram'] !== '4' || ($own && array_key_exists('type', $state))) {
        throw new RuntimeException('the sections do not start at the server: '.json_encode($state));
    }
    // New limits save.
    if (! $sections->serverSettingsSave($server, [...$state, 'ram' => 'custom', 'ram_custom' => 6]) || (int) $server->fresh()->memory !== 6144) {
        throw new RuntimeException('Save did not apply the new RAM: '.$server->fresh()->memory);
    }

    // Server Maker's own Server software, for an older Toolkit: it starts at the server and checks the name.
    $fill = SoftwareSection::fill($server->fresh());
    if ([$fill['type'], $fill['software'], $fill['version']] !== ['plugins', 'paper', '1.21.1']) {
        throw new RuntimeException('Server software does not start at the server: '.json_encode($fill));
    }
    try {
        SoftwareSection::install($server->fresh(), [...$fill, 'type' => 'vanilla', 'software' => null, 'confirm' => 'smoke']);
        throw new LogicException('a wrong name was accepted');
    } catch (ValidationException $exception) {
        if (! array_key_exists('data.confirm', $exception->errors())) {
            throw new RuntimeException('the error is not on the confirm field: '.json_encode($exception->errors()));
        }
    }
    // SM-B25: the name as people see it is accepted. The server has no recent backup, so nothing reinstalls.
    try {
        SoftwareSection::install($server->fresh(), [...$fill, 'type' => 'vanilla', 'software' => null, 'confirm' => 'Smoke-Settings ']);
    } catch (ValidationException $exception) {
        throw new RuntimeException('the name with other capitals and a space was refused: '.json_encode($exception->errors()));
    }
    // SM-B26: a modpack server starts at the pack and version it runs.
    $ftb = BundledEggs::import('egg-ftb-server.json', fn () => Egg::query()->where('name', 'FTB Server')->first());
    Startup::write($server, ['egg_id' => $ftb->id, 'image' => (string) $server->image, 'startup' => (string) $ftb->startup, 'environment' => ['FTB_MODPACK_ID' => '135', 'FTB_MODPACK_VERSION_ID' => '100577']]);
    $pack = SoftwareSection::fill($server->fresh());
    if ([$pack['type'], $pack['modpack'] ?? null, $pack['modpack_version'] ?? null] !== ['modpack', 'ftb:135', '100577']) {
        throw new RuntimeException('the modpack server does not start at its pack: '.json_encode($pack));
    }
    // SM-B27: an unchanged modpack server is no change. The version list sends the FTB version id back as a number
    // and the empty name field as null.
    if (SoftwareSection::changed($server->fresh(), [...$pack, 'modpack_version' => 100577, 'confirm' => null])) {
        throw new RuntimeException('Save on an unchanged modpack server asks for the name');
    }
    $server->delete();
});

step('CurseForge modpacks use Toolkit\'s CurseForge key, so the panel has one key', function () use ($admin) {
    Keys::save(Keys::CURSEFORGE, null, 'ci-toolkit-curseforge-key');
    auth()->setUser($admin);
    $key = (new ReflectionMethod(CurseForge::class, 'key'))->invoke(new CurseForge);
    Keys::forget(Keys::CURSEFORGE, null);
    if ($key !== 'ci-toolkit-curseforge-key') {
        throw new RuntimeException('the Server Maker does not use Toolkit\'s key');
    }
    // SM-B30: without a key an administrator is sent to where the field is: Toolkit's settings, not Server Maker's.
    // From add-on API 19 it names the page both add-ons share: Connections › CurseForge & Steam (V71).
    $line = CoreApi::atLeast(19) ? ['curseforge_off_page', CoreApi::menuPath('connections', 'game_sites')] : ['curseforge_off_toolkit', 'in the Toolkit settings'];
    if (CurseForge::missingKeyLine() !== $line[0] || $line[1] === '' || ! str_contains(__('simplify-servermaker::maker.modpack.'.$line[0], ['page' => CoreApi::menuPath('connections', 'game_sites')]), $line[1])) {
        throw new RuntimeException('the line about the CurseForge key names the wrong page: '.json_encode(CurseForge::missingKeyLine()));
    }
});

step("someone over their allowance can still save the other fields of a server's settings", function () use ($admin) {
    $owner = User::where('email', 'smoke-maker-over@example.com')->first() ?? User::factory()->create(['email' => 'smoke-maker-over@example.com']);
    $owner->syncRoles([]);
    $server = Server::factory()->create(['owner_id' => $owner->id, 'node_id' => Node::query()->firstOrFail()->id, 'name' => 'smoke-over', 'memory' => 4096, 'cpu' => 200, 'disk' => 20480]);
    Settings::put(['self_service' => true, 'role_ids' => [], 'node_ids' => [], 'max_ram' => 2, 'max_disk' => 5, 'max_cpu' => 100]);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server);
    try {
        $test = Livewire::actingAs($owner)->test(ServerSettings::class)->set('data.server.name', 'smoke-over-renamed')->call('save');
        if ($test->errors()->isNotEmpty() || $server->fresh()->name !== 'smoke-over-renamed') {
            throw new RuntimeException('SM-B29: the name does not save: '.json_encode($test->errors()->toArray()));
        }
        if ([(int) $server->fresh()->memory, (int) $server->fresh()->cpu, (int) $server->fresh()->disk] !== [4096, 200, 20480]) {
            throw new RuntimeException('SM-B29: the limits changed');
        }
    } finally {
        Settings::put(['self_service' => false, 'node_ids' => null, 'max_ram' => null, 'max_disk' => null, 'max_cpu' => null]);
        Filament::setTenant(null);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        auth()->setUser($admin);
        $server->delete();
    }
});

step("someone who is no administrator makes a CurseForge server only with a key of their own, never with the panel's", function () use ($admin) {
    $person = User::where('email', 'smoke-maker-user@example.com')->firstOrFail();
    $person->syncRoles([]);
    $key = new ReflectionMethod(CurseForge::class, 'key');
    $line = 'CurseForge packs need your own CurseForge key. Add it under Connections in your account menu.';
    $modpackStep = fn () => Livewire::actingAs($person)->test(AppServerMaker::class)->call('pickGame', 'minecraft', 'modpack');
    Settings::put(['self_service' => true, 'curseforge_key' => 'ci-maker-curseforge-key']);
    Keys::save(Keys::CURSEFORGE, null, 'ci-toolkit-curseforge-key');
    Remote::$transport = fn () => [];
    Filament::setCurrentPanel(Filament::getPanel('app'));
    try {
        auth()->setUser($person);
        if ($key->invoke(new CurseForge) !== '') {
            throw new RuntimeException("their server would get the panel's key as API_KEY, where they can read it");
        }
        // The line names Connections, so it shows only where that page is: with Simplify.
        CoreApi::atLeast(6) ? $modpackStep()->assertSee($line) : $modpackStep()->assertDontSee('CurseForge packs');
        Keys::save(Keys::CURSEFORGE, $person, 'ci-own-curseforge-key');
        if ($key->invoke(new CurseForge) !== 'ci-own-curseforge-key') {
            throw new RuntimeException('their own key is not used');
        }
        $modpackStep()->assertDontSee('CurseForge packs');
    } finally {
        Remote::$transport = null;
        Keys::forget(Keys::CURSEFORGE, $person);
        Keys::forget(Keys::CURSEFORGE, null);
        Settings::put(['self_service' => false, 'curseforge_key' => null]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        auth()->setUser($admin);
    }
});

if (! $failed) {
    echo "All steps passed\n";
}
exit($failed ? 1 : 0);
