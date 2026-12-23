<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Filament\Admin\Pages;

use App\Filament\Server\Pages\Console;
use App\Models\Allocation;
use App\Models\Egg;
use App\Services\Servers\RandomWordService;
use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Simplify\Core\Addons\Addon;
use Simplify\ServerMaker\Access;
use Simplify\ServerMaker\CoreApi;
use Simplify\ServerMaker\Creation\ApplyFirstSettings;
use Simplify\ServerMaker\Creation\ApplySteamArt;
use Simplify\ServerMaker\Creation\BackupSchedule;
use Simplify\ServerMaker\Creation\Creator;
use Simplify\ServerMaker\Creation\EggData;
use Simplify\ServerMaker\Creation\FirstSettings;
use Simplify\ServerMaker\Creation\Payload;
use Simplify\ServerMaker\Creation\PortRows;
use Simplify\ServerMaker\Creation\Ports;
use Simplify\ServerMaker\Creation\Resources;
use Simplify\ServerMaker\Creation\ServerColor;
use Simplify\ServerMaker\Creation\StartingResources;
use Simplify\ServerMaker\Creation\Subdomain;
use Simplify\ServerMaker\Filament\Wizard\GameStep;
use Simplify\ServerMaker\Filament\Wizard\GameVariables;
use Simplify\ServerMaker\Filament\Wizard\ResourcesStep;
use Simplify\ServerMaker\Filament\Wizard\ReviewStep;
use Simplify\ServerMaker\Filament\Wizard\ServerStep;
use Simplify\ServerMaker\Filament\Wizard\SetupStep;
use Simplify\ServerMaker\Games\BundledEggs;
use Simplify\ServerMaker\Games\EggIndex;
use Simplify\ServerMaker\Games\Java;
use Simplify\ServerMaker\Games\Minecraft;
use Simplify\ServerMaker\Games\MinecraftEggs;
use Simplify\ServerMaker\Games\MinecraftVersions;
use Simplify\ServerMaker\Games\OtherGames;
use Simplify\ServerMaker\Games\SteamArt;
use Simplify\ServerMaker\Models\Draft;
use Simplify\ServerMaker\Modpacks\Sources;
use Simplify\ServerMaker\Problems\ProblemLog;
use Simplify\ServerMaker\ServerSettings\PerformanceSection;
use Simplify\ServerMaker\Steam\SteamKeys;
use Throwable;

/**
 * The Server Maker: a wizard that creates a game server in a few steps.
 *
 * @property Schema $form
 */
class ServerMaker extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'server-maker';

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-wand';

    protected static ?int $navigationSort = 80;

    protected string $view = 'simplify-servermaker::pages.server-maker';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The step to open on: 1, or where a saved draft left off. */
    #[Locked]
    public int $step = 1;

    #[Locked]
    public bool $restored = false;

    /** Review: the advanced settings are open (Edit settings), as in 0.7.0. */
    public bool $editingAdvanced = false;

    /** Whether there is a saved draft, shown in the bar at the bottom with Delete draft. */
    public bool $hasDraft = false;

    /** The step a saved draft opens on: the one after the last finished step. */
    #[Locked]
    public int $draftStep = 1;

    public static function getNavigationLabel(): string
    {
        return __('simplify-servermaker::maker.title');
    }

    /**
     * With Simplify 2.0+ (add-on API 8) not in the menu: Create server opens it everywhere, and the settings are in
     * Simplify settings › Add-ons. Without Simplify it is the Server Maker's own menu item.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return ! CoreApi::atLeast(8);
    }

    /** In the Simplify group of Pelican's menu, with the other Simplify add-ons (Simplify's ADDONS.md, "Admin menu"). */
    public static function getNavigationGroup(): ?string
    {
        return 'Simplify';
    }

    public function getTitle(): string
    {
        return __('simplify-servermaker::maker.title');
    }

    public static function canAccess(): bool
    {
        return Access::canUse();
    }

    /** Whether the person may change everything: the egg, the image, every variable. */
    public function isAdmin(): bool
    {
        return Access::admin();
    }

    public function mount(): void
    {
        $node = Ports::nodes()->orderBy('id')->value('id');
        $fresh = [
            'game' => null,
            'type' => null,
            'software' => null,
            'version' => null,
            'egg_id' => null,
            'game_index' => null,
            'variables' => [],
            'modpack' => null,
            'modpack_version' => null,
            ...FirstSettings::DEFAULTS,
            'server_icon' => null,
            'eula' => false,
            'steam_art' => true,
            'server_color' => null,
            'backup_schedule' => false,
            ...BackupSchedule::defaults(),
            'name' => '',
            'node_id' => $node,
            'allocation_id' => Ports::preferred($node),
            'subdomain' => '',
            'backups' => 2,
            'skip_scripts' => false,
            'java' => 'auto',
            'image' => '',
            'startup' => '',
            'environment' => [],
            ...$this->resourceDefaults('vanilla'),
        ];
        $draft = Draft::for((int) user()->id);
        if ($draft) {
            try {
                $fresh = array_replace($fresh, Resources::fromDraft($draft->data));
                $this->step = $this->draftStep = max(1, min(5, $draft->step));
                $this->restored = true;
                $this->hasDraft = true;
                Notification::make()->title(__('simplify-servermaker::maker.draft.restored'))->info()->send();
            } catch (Throwable $exception) {
                // A draft that cannot be read (for example after a new APP_KEY) is dropped.
                report($exception);
                $draft->delete();
            }
        }
        $this->form->fill($fresh);
        if (! $this->isAdmin() && Access::remaining(user())['servers'] < 1) {
            Notification::make()
                ->title(__('simplify-servermaker::maker.access.no_servers_left'))
                ->warning()
                ->persistent()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')
                ->label(__('simplify-servermaker::maker.settings.title'))
                ->icon('tabler-settings')
                ->color('gray')
                // With Simplify the settings open from Simplify, and this page always opens in its popup.
                ->visible(fn () => MakerSettings::canAccess() && ! class_exists(Addon::class))
                ->url(fn () => MakerSettings::getUrl(panel: 'admin')),
        ];
    }

    /** Leaving the game step: a game from the egg index gets its egg first (downloaded, checked, imported). */
    public function gameDone(): void
    {
        abort_unless(static::canAccess(), 403);
        if (($this->data['game'] ?? null) === 'other' && blank($this->data['egg_id'] ?? null) && filled($this->data['game_index'] ?? null)) {
            $egg = EggIndex::install((string) $this->data['game_index']);
            $this->data = array_replace($this->data, [
                'egg_id' => $egg->id,
                'game_index' => null,
                'variables' => GameVariables::defaults($egg, $this->isAdmin()),
            ]);
        }
        $this->stepDone(1);
    }

    /** A finished step: a draft saved from here opens on the next one. Nothing is saved by itself (P-38). */
    public function stepDone(int $step): void
    {
        abort_unless(static::canAccess(), 403);
        $this->draftStep = max($this->draftStep, min(5, $step + 1));
    }

    /**
     * Save for unsaved changes ("Changes made", and Save in the question when you close or leave): the answers so far
     * as a draft, which opens on the step after the last finished one. Before, every step saved a draft by itself
     * ("Draft saved"; stable check 13-12).
     */
    public function saveDraft(): void
    {
        abort_unless(static::canAccess(), 403);
        Draft::query()->updateOrCreate(
            ['user_id' => (int) user()->id],
            ['data' => [...Draft::clean($this->data ?? []), 'eula' => false, Resources::DRAFT_GB => true], 'step' => $this->draftStep],
        );
        $this->hasDraft = true;
        Notification::make()->title(__('simplify-servermaker::maker.draft.saved'))->success()->send();
    }

    public function toggleAdvanced(): void
    {
        abort_unless($this->isAdmin(), 403);
        $this->editingAdvanced = ! $this->editingAdvanced;
    }

    /** Discard in the bar at the bottom: the answers so far are removed and the Server Maker starts empty. */
    public function discardDraft(): void
    {
        abort_unless(static::canAccess(), 403);
        Draft::query()->where('user_id', user()->id)->delete();
        $this->redirect(static::getUrl());
    }

    /**
     * The step names for the bar at the bottom. The second step is Minecraft, or the game's settings.
     *
     * @return list<string>
     */
    public function stepLabels(): array
    {
        $t = fn (string $key) => __('simplify-servermaker::maker.steps.'.$key);

        return [
            $t('game'),
            ($this->data['game'] ?? null) === 'other' ? $t('settings') : $t('minecraft'),
            $t('server'),
            $t('resources'),
            $t('review'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Wizard::make([
                    GameStep::make($this),
                    SetupStep::make($this),
                    ServerStep::make($this),
                    ResourcesStep::make($this),
                    ReviewStep::make($this),
                ])
                    ->columnSpanFull()
                    ->startOnStep(fn () => $this->step)
                    ->nextAction(fn (Action $action) => $action->label(__('simplify-servermaker::maker.next'))
                        ->view(Action::LINK_VIEW)->extraAttributes(['class' => 'smk-btn smk-next']))
                    ->previousAction(fn (Action $action) => $action->label(__('simplify-servermaker::maker.back'))
                        ->view(Action::LINK_VIEW)->extraAttributes(['class' => 'smk-btn smk-back']))
                    ->submitAction(new HtmlString(view('simplify-servermaker::wizard.create-button')->render())),
            ]);
    }

    /** The Game step: Minecraft with a server type, or another game by its egg. */
    public function pickGame(string $game, string $choice): void
    {
        abort_unless(static::canAccess(), 403);
        if ($game === 'minecraft' && Minecraft::isType($choice) && Access::minecraft()) {
            $software = Minecraft::software($choice, $this->data['software'] ?? null);
            $this->data = array_replace($this->data, [
                'game' => 'minecraft',
                'type' => $choice,
                'software' => $software,
                // A list Mojang still has to give comes after this click (loadVersions), with the newest picked then.
                'version' => $this->data['version'] ?? (MinecraftVersions::known() ? MinecraftVersions::newest() : null),
                'egg_id' => null,
                'game_index' => null,
                'variables' => [],
                'modpack' => $choice === 'modpack' ? ($this->data['modpack'] ?? null) : null,
                'modpack_version' => $choice === 'modpack' ? ($this->data['modpack_version'] ?? null) : null,
                ...$this->resourceDefaults($choice),
            ]);

            return;
        }
        // A game that is not on the panel yet: its egg is installed when the game step is done.
        $index = $game === 'other' && str_starts_with($choice, 'index:') ? EggIndex::find(substr($choice, 6)) : null;
        if ($index && EggIndex::canInstall()) {
            $this->data = array_replace($this->data, [
                'game' => 'other',
                'type' => null,
                'software' => null,
                'egg_id' => null,
                'game_index' => (string) $index['id'],
                'variables' => [],
                ...$this->resourceDefaults(null),
            ]);

            return;
        }
        $egg = $game === 'other' ? OtherGames::find($choice) : null;
        if (! $egg) {
            throw ValidationException::withMessages(['data.game' => __('simplify-servermaker::maker.game.required')]);
        }
        $this->data = array_replace($this->data, [
            'game' => 'other',
            'type' => null,
            'software' => null,
            'egg_id' => $egg->id,
            'game_index' => null,
            'variables' => GameVariables::defaults($egg, $this->isAdmin()),
            ...$this->resourceDefaults(null),
        ]);
    }

    /**
     * True while the list of Minecraft versions still has to come from Mojang (kept six hours) for a type that picks
     * a version. The step shows at once and the page then calls loadVersions (pages/server-maker.blade.php).
     */
    public function awaitsVersions(): bool
    {
        return ($this->data['game'] ?? null) === 'minecraft'
            && Minecraft::usesVersion((string) ($this->data['type'] ?? ''))
            && ! MinecraftVersions::known();
    }

    /** Asks Mojang for the versions once the step shows, and picks the newest when none was picked yet. */
    public function loadVersions(): void
    {
        abort_unless(static::canAccess(), 403);
        $newest = MinecraftVersions::newest();
        if (($this->data['game'] ?? null) === 'minecraft' && blank($this->data['version'] ?? null)) {
            $this->data['version'] = $newest;
        }
    }

    /** @return array<string, int|string> the resource fields for a Minecraft type, or for other games */
    private function resourceDefaults(?string $type): array
    {
        $start = StartingResources::for($type);
        $limits = Access::resourceLimits();
        $values = [];
        foreach ($start as $resource => $amount) {
            if ($limits !== null) {
                $amount = max(1, min($amount, $limits[$resource]));
            }
            $values[$resource] = Resources::choice($amount, Resources::presets($resource, $amount, $limits[$resource] ?? null));
            $values[$resource.'_custom'] = Resources::custom($resource, $amount);
        }

        return $values;
    }

    /** Leaving the setup step: the egg for the chosen Minecraft type or modpack, added from the bundled eggs when missing. */
    public function prepareEgg(): void
    {
        if (($this->data['game'] ?? null) !== 'minecraft') {
            return;
        }
        try {
            $this->data['egg_id'] = MinecraftEggs::forChoice($this->data)->id;
        } catch (ValidationException $exception) {
            // The type is picked on the step before this one, so an error about it has no field here and Next would
            // seem to do nothing. The message says it; an error about a field of this step already shows there.
            if (isset($exception->errors()['data.type'])) {
                Notification::make()->title(implode(' ', $exception->errors()['data.type']))->danger()->send();
            }

            throw $exception;
        }
    }

    /** The chosen egg. For people who are not administrators only an egg they may use, whatever the browser sends. */
    public function egg(): ?Egg
    {
        $id = $this->data['egg_id'] ?? null;
        if (! is_numeric($id)) {
            return null;
        }
        if ($this->isAdmin()) {
            return Egg::query()->find((int) $id);
        }
        if (($this->data['game'] ?? null) !== 'minecraft') {
            return OtherGames::find($id);
        }
        $egg = Egg::query()->find((int) $id);
        $bundled = array_map(fn (array $entry) => mb_strtolower((string) $entry['name']), BundledEggs::manifest());

        return $egg && Access::minecraft() && (Minecraft::isMinecraftEgg($egg->name) || in_array(mb_strtolower($egg->name), $bundled, true))
            ? $egg
            : null;
    }

    /** The Steam art of the chosen other game, when the setting is on and the store knows it. */
    public function steamArt(): ?array
    {
        $egg = ($this->data['game'] ?? null) === 'other' ? $this->egg() : null;

        return $egg ? SteamArt::find((string) $egg->name) : null;
    }

    /** The Java major version for a Minecraft Java server, else null. */
    public function java(): ?int
    {
        if (($this->data['game'] ?? null) !== 'minecraft' || ! Minecraft::isJava((string) ($this->data['type'] ?? ''))) {
            return null;
        }
        // Review → Edit settings: an administrator may pick the Java version for packs with special needs.
        $chosen = (int) ($this->data['java'] ?? 0);
        if ($this->isAdmin() && in_array($chosen, Java::MAJORS, true)) {
            return $chosen;
        }

        return MinecraftVersions::javaFor($this->data);
    }

    public function randomName(): string
    {
        return (new RandomWordService)->word();
    }

    public function create(): void
    {
        try {
            $this->createServer();
        } catch (ValidationException $exception) {
            // The field with the error can stand on an earlier step (no room on the node, the allowance, a name): on
            // Review nothing would show. The message says it here; the error stays at its field.
            Notification::make()
                ->title(__('simplify-servermaker::maker.review.failed'))
                ->body(implode(' ', Arr::flatten($exception->errors())))
                ->danger()
                ->send();

            throw $exception;
        }
    }

    private function createServer(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $egg = $this->egg();
        if (! $egg) {
            throw ValidationException::withMessages(['data.game' => __('simplify-servermaker::maker.game.required')]);
        }

        $subdomain = strtolower(trim((string) ($state['subdomain'] ?? '')));
        if ($subdomain !== '' && ($reason = Subdomain::check($subdomain))) {
            throw ValidationException::withMessages(['data.subdomain' => $reason]);
        }
        $state['subdomain'] = $subdomain;

        $nodeId = (int) ($state['node_id'] ?? 0);
        $allocationId = (int) ($state['allocation_id'] ?? 0) ?: Ports::preferred($nodeId);
        if (! $allocationId) {
            throw ValidationException::withMessages(['data.allocation_id' => __('simplify-servermaker::maker.server.no_port_short')]);
        }

        $admin = $this->isAdmin();
        if (! $admin) {
            $state['backups'] = min(2, Access::limits()['max_backups']);
        }
        if (($state['game'] ?? null) === 'other') {
            $state['variables'] = SteamKeys::fillTokens(user(), $egg, (array) ($state['variables'] ?? []), (string) ($state['name'] ?? ''), $admin);
        }
        $first = FirstSettings::from([...$this->data, ...$state]);
        $payload = Payload::build(
            $state,
            EggData::from($egg),
            Resources::payload($state, Access::resourceLimits()),
            (int) user()->id,
            $nodeId,
            $allocationId,
            $this->java(),
            $admin,
            fn (array $environment) => Sources::environment(
                (string) ($state['modpack'] ?? ''),
                (string) ($state['modpack_version'] ?? ''),
                $environment,
            ),
        );

        try {
            // The Server step's own ports, each with an alias for administrators (tester Markus, 14-12).
            $mainPort = (int) Allocation::withoutGlobalScopes()->whereKey($allocationId)->value('port');
            $own = ServerStep::canAddPorts();
            $rows = PortRows::clean($state['ports'] ?? [], $mainPort, PerformanceSection::maxPorts(), $own);
            $primary = PortRows::primary($state['primary_port'] ?? null, $mainPort, $rows);
            $server = Creator::create($payload, $admin ? null : fn () => Access::check($payload, Access::remaining(user())), $rows,
                $primary !== $mainPort ? $primary : null, $own ? PortRows::alias($state['alias'] ?? null) : null, $own);
        } catch (ValidationException $exception) {
            // Pelican's own check of the egg's variables names no field of this form: show its message, not nothing.
            $variables = array_filter($exception->errors(), fn ($key) => str_starts_with((string) $key, 'environment.'), ARRAY_FILTER_USE_KEY);
            if ($variables === []) {
                throw $exception;
            }
            $message = implode(' ', array_merge(...array_values($variables)));
            Notification::make()
                ->title(__('simplify-servermaker::maker.review.failed'))
                ->body($message)
                ->actions(ProblemLog::explainActions(ProblemLog::record('create', user(), $message)))
                ->danger()
                ->send();

            return;
        } catch (Throwable $exception) {
            report($exception);
            $problem = ProblemLog::record('create', user(), $exception->getMessage(), $exception);
            Notification::make()
                ->title(__('simplify-servermaker::maker.review.failed'))
                ->body($exception->getMessage())
                ->actions(ProblemLog::explainActions($problem))
                ->danger()
                ->send();

            return;
        }

        Subdomain::request($server, $subdomain);
        ApplyFirstSettings::afterInstall($server, $first);
        try {
            ServerColor::apply($server, $state['server_color'] ?? null);
            BackupSchedule::apply($server, $state);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title(__('simplify-servermaker::maker.resources.backup_failed'))->warning()->send();
        }
        if (($state['steam_art'] ?? false) && ($art = $this->steamArt()) !== null) {
            ApplySteamArt::afterResponse($server, $art);
        }
        Draft::query()->where('user_id', user()->id)->delete();
        Notification::make()
            ->title(__('simplify-servermaker::maker.review.created'))
            ->body(__('simplify-servermaker::maker.review.created_body'))
            ->success()
            ->send();
        // Opened from Simplify, the Server Maker runs in its frame: the new server opens as the whole page, not inside it.
        // The answers are used, so leaving asks nothing (done()); an older Simplify without done() forgets the form.
        $this->js('(u => { const unsaved = window.SimplifyUnsaved; if (unsaved?.done) unsaved.done(); else if (unsaved) document.querySelectorAll("[data-simplify-unsaved]").forEach((el) => el.remove()); window.dispatchEvent(new Event("simplify-unsaved-done")); const top = window.frameElement?.dataset.psFrame !== undefined ? window.top : window; top.location.href = u; })('
            .json_encode(Console::getUrl(panel: 'server', tenant: $server), JSON_UNESCAPED_SLASHES).')');
    }
}
