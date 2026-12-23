<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\ServerSettings;

use App\Models\Server;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Simplify\ServerMaker\Access;
use Simplify\ServerMaker\Creation\ChangeResources;
use Simplify\ServerMaker\Creation\ExtraPorts;
use Simplify\ServerMaker\Creation\Resources;
use Simplify\ServerMaker\Creation\StartingResources;
use Simplify\ServerMaker\Filament\Wizard\ResourcesStep;

/**
 * Performance: the server's CPU, RAM and disk limits, and new ones with the same choices as the Server Maker, as in
 * Simplify 0.7.0, plus its extra ports. Administrators freely; owners with the Server Maker's self-service within
 * their allowance; everyone else sees the limits only. One section, on the Performance page or in Simplify Toolkit's
 * server settings.
 */
final class PerformanceSection
{
    private const FIELDS = ['ram', 'ram_custom', 'cpu', 'cpu_custom', 'disk', 'disk_custom', 'extra_ports'];

    /** The form's fields and the server's columns. */
    private const LIMITS = ['ram' => 'memory', 'cpu' => 'cpu', 'disk' => 'disk'];

    /** Administrators, and the owner when they may make servers themselves. */
    public static function canChange(Server $server): bool
    {
        return Access::admin() || ((int) $server->owner_id === (int) user()?->id && Access::selfService());
    }

    /** Extra ports this server may have: the setting for owners, the plain maximum for administrators. */
    public static function maxPorts(): int
    {
        return Access::admin() ? ExtraPorts::MAX : min(ExtraPorts::MAX, Access::limits()['max_ports']);
    }

    /** @return array{ram: int, cpu: int, disk: int} the current limits; unlimited (0) starts at the usual amount */
    private static function current(Server $server): array
    {
        return [
            'ram' => (int) $server->memory > 0 ? max(1, intdiv((int) $server->memory, 1024)) : StartingResources::OTHER['ram'],
            'cpu' => (int) $server->cpu > 0 ? (int) $server->cpu : StartingResources::OTHER['cpu'],
            'disk' => (int) $server->disk > 0 ? max(1024, (int) $server->disk) : StartingResources::OTHER['disk'],
        ];
    }

    public static function make(Server $server): Section
    {
        $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.'.$key, $replace);
        $limits = fn () => Access::resourceLimits($server);
        $canChange = fn () => self::canChange($server);

        // The head: when new limits apply, as the subtitle.
        return Section::make($t('performance.title'))
            ->description($t('performance.restart'))
            ->icon('tabler-cpu')
            ->schema([
                View::make('simplify-servermaker::wizard.styles'),
                Group::make([
                    View::make('simplify-servermaker::wizard.limits')->viewData(['server' => $server]),
                    Group::make(ResourcesStep::amountFields(
                        fn (Get $get, string $resource): int => self::current($server)[$resource],
                        fn (string $resource): ?int => $limits()[$resource] ?? null,
                        $t,
                        keep: true,
                    ))->visible($canChange),
                    Text::make(fn () => ResourcesStep::left($limits(), $t))
                        ->color('gray')
                        ->visible(fn () => $canChange() && ResourcesStep::left($limits(), $t) !== ''),
                    View::make('simplify-servermaker::wizard.ports')->viewData(['ports' => fn () => ExtraPorts::of($server)]),
                    TextInput::make('extra_ports')
                        ->label($t('performance.extra_ports'))
                        ->helperText(fn () => $t('performance.ports_help', ['count' => self::maxPorts()]))
                        ->integer()
                        ->minValue(0)
                        // SM-B29: the ports it has now may stay, also above the maximum.
                        ->maxValue(fn (Get $get) => (int) $get('extra_ports') === ExtraPorts::count($server) ? null : self::maxPorts())
                        ->required()
                        ->visible($canChange),
                    Text::make($t('performance.ask_admin'))->color('gray')->visible(fn () => ! $canChange()),
                ])->extraAttributes(['class' => 'smk']),
            ]);
    }

    /**
     * The amounts the server may keep over the limits: what it has now, never more than that (an amount below 1 GB
     * shows as 1 GB).
     *
     * @return array<string, int>
     */
    private static function keep(Server $server): array
    {
        $has = ['ram' => (int) $server->memory, 'cpu' => (int) $server->cpu, 'disk' => (int) $server->disk];

        return array_filter(
            self::current($server),
            fn (int $amount, string $resource) => $has[$resource] <= 0 || ($resource === 'ram' ? $amount * 1024 : $amount) <= $has[$resource],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return array<string, mixed> */
    public static function fill(Server $server): array
    {
        $state = [];
        foreach (self::current($server) as $resource => $amount) {
            $state[$resource] = (string) $amount;
            $state[$resource.'_custom'] = Resources::custom($resource, $amount);
        }

        return [...$state, 'extra_ports' => ExtraPorts::count($server)];
    }

    /** @param  array<string, mixed>  $state */
    public static function changed(Server $server, array $state): bool
    {
        $fill = self::fill($server);
        foreach (self::FIELDS as $key) {
            if (array_key_exists($key, $state) && (string) $state[$key] !== (string) $fill[$key]) {
                return true;
            }
        }

        return false;
    }

    /**
     * The changed limits (checked against the allowance again when they are applied) and extra ports. What the server has
     * now may stay when it is over the allowance; any other amount has to fit in it. Errors are on data.<field>.
     *
     * @param  array<string, mixed>  $state
     */
    public static function save(Server $server, array $state): void
    {
        abort_unless(self::canChange($server), 403);
        // SM-B31: only what someone changed. The form shows 1.5 GB as 1 GB and an unlimited server with the usual
        // amount, so saving what it shows would give the server other limits.
        $fill = self::fill($server);
        $changed = array_filter(self::LIMITS, fn (string $resource) => (string) ($state[$resource] ?? '') !== $fill[$resource], ARRAY_FILTER_USE_KEY);
        $same = array_diff_key(self::current($server), $changed);
        $check = fn (): array => Resources::payload([...$state, ...$same], Access::resourceLimits($server), [...self::keep($server), ...$same]);
        $recheck = function () use ($check): void {
            $check();
        };
        $resources = array_intersect_key($check(), array_flip($changed));
        if ($resources !== []) {
            ChangeResources::apply($server, $resources, Access::admin() ? null : $recheck);
        }
        $ports = (int) $state['extra_ports'];
        if ($ports !== ExtraPorts::count($server)) {
            abort_unless($ports >= 0 && $ports <= self::maxPorts(), 422);
            ExtraPorts::set($server, $ports);
        }
    }
}
