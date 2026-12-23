<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Filament\Wizard;

use Closure;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Simplify\ServerMaker\Access;
use Simplify\ServerMaker\Creation\BackupSchedule;
use Simplify\ServerMaker\Creation\NodeRoom;
use Simplify\ServerMaker\Creation\Ports;
use Simplify\ServerMaker\Creation\Resources;
use Simplify\ServerMaker\Creation\StartingResources;
use Simplify\ServerMaker\Filament\Admin\Pages\ServerMaker;

/** Step 4: RAM, CPU and disk, as presets that start at what the chosen game needs, or an amount of your own. */
final class ResourcesStep
{
    public static function make(ServerMaker $page): Step
    {
        $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.'.$key, $replace);
        $start = fn (Get $get, string $resource): int => StartingResources::for($get('game') === 'minecraft' ? (string) $get('type') : null)[$resource];

        // The help sits above the fields: no box in the box (Simplify's style rules).
        $fields = [Text::make(fn (Get $get) => self::help($get, $t))->color('gray')];
        $fields = [...$fields, ...self::amountFields($start, fn (string $resource) => Access::resourceLimits()[$resource] ?? null, $t)];

        // An own automatic backup schedule, when Simplify Toolkit runs automatic backups.
        $schedule = fn (Get $get) => BackupSchedule::available() && $get('backup_schedule');
        $fields[] = Toggle::make('backup_schedule')
            ->label($t('resources.backup_schedule'))
            ->live()
            ->visible(fn () => BackupSchedule::available());
        $fields[] = Grid::make(['default' => 1, 'md' => 2])
            ->visible($schedule)
            ->schema([
                TextInput::make('backup_every')->label($t('resources.backup_every'))->integer()->minValue(30)->maxValue(10080)->required($schedule),
                TextInput::make('backup_keep')->label($t('resources.backup_keep'))->integer()->minValue(1)->maxValue(100)->required($schedule),
            ]);
        $fields[] = Toggle::make('backup_only_when_used')
            ->label($t('resources.backup_only_when_used'))
            ->helperText($t('resources.backup_only_when_used_help'))
            ->visible($schedule);

        return Step::make('resources')
            ->label($t('steps.resources'))
            ->schema($fields)
            ->afterValidation(function () use ($page): void {
                $resources = Resources::payload($page->data, Access::resourceLimits());
                // Said here, at the field that does not fit, not only at Create on the next step (SM-B16).
                if ($node = Ports::nodes()->find((int) ($page->data['node_id'] ?? 0))) {
                    NodeRoom::check($node, $resources, warn: true);
                }
                $page->stepDone(4);
            });
    }

    /**
     * RAM, CPU and disk as presets around a starting amount, or an amount of your own up to a limit (null: the plain
     * maximum); shared with the Performance page.
     *
     * @param  Closure(Get, string): int  $start
     * @param  Closure(string): ?int  $limit
     * @param  bool  $keep  the starting amount is what a server has now: it stays a choice, also over the limit
     * @return list<Component>
     */
    public static function amountFields(Closure $start, Closure $limit, Closure $t, bool $keep = false): array
    {
        $fields = [];
        foreach (['ram', 'cpu', 'disk'] as $resource) {
            $fields[] = Radio::make($resource)
                ->label($t('resources.'.$resource))
                ->view('simplify-servermaker::wizard.resources')
                ->viewData(['resource' => $resource])
                ->options(function (Get $get) use ($resource, $start, $limit, $t, $keep): array {
                    $options = [];
                    $amounts = $keep ? Resources::presetsFor(...) : Resources::presets(...);
                    foreach ($amounts($resource, $start($get, $resource), $limit($resource)) as $value) {
                        $options[(string) $value] = self::label($resource, $value, $t);
                    }

                    return $options + ['custom' => $t('resources.custom')];
                })
                ->required()
                ->live();
            $fields[] = TextInput::make($resource.'_custom')
                ->hiddenLabel()
                // SM-B11: a message about this field names it as the page does ("The RAM may not be greater than 8.").
                ->validationAttribute($t('resources.'.$resource))
                ->integer()
                ->minValue(1)
                ->maxValue(fn () => Resources::custom($resource, $limit($resource) ?? Resources::MAX[$resource]))
                ->suffix($t('resources.unit.'.$resource))
                ->helperText($t('resources.custom_help.'.$resource))
                ->visible(fn (Get $get) => $get($resource) === 'custom')
                ->required(fn (Get $get) => $get($resource) === 'custom');
        }

        return $fields;
    }

    /** What the step is about, plus what is left of the allowance for people who are not administrators. */
    private static function help(Get $get, callable $t): string
    {
        $help = $get('game') === 'minecraft' ? $t('resources.help_type') : $t('resources.help_game');

        return trim($help.' '.self::left(Access::resourceLimits(), $t));
    }

    /** What is left of the allowance, for people who are not administrators; '' for administrators (null). */
    public static function left(?array $limits, callable $t): string
    {
        if ($limits === null) {
            return '';
        }

        return $t('access.left', [
            'ram' => $limits['ram'],
            'disk' => Resources::gb($limits['disk']),
            'cpu' => rtrim(rtrim(number_format($limits['cpu'] / 100, 1, '.', ''), '0'), '.'),
        ]);
    }

    private static function label(string $resource, int $value, callable $t): string
    {
        return match ($resource) {
            'ram' => $t('resources.gb', ['amount' => $value]),
            'cpu' => $value === 100
                ? $t('resources.one_core')
                : $t('resources.cores', ['amount' => rtrim(rtrim(number_format($value / 100, 1, '.', ''), '0'), '.')]),
            default => $t('resources.gb', ['amount' => Resources::gb($value)]),
        };
    }
}
