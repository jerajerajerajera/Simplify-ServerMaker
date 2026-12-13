<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Filament\Wizard;

use App\Models\Allocation;
use App\Models\Node;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Validation\ValidationException;
use Simplify\ServerMaker\Access;
use Simplify\ServerMaker\Creation\NewPorts;
use Simplify\ServerMaker\Creation\NodeRoom;
use Simplify\ServerMaker\Creation\Ports;
use Simplify\ServerMaker\Creation\ServerColor;
use Simplify\ServerMaker\Creation\Subdomain;
use Simplify\ServerMaker\Filament\Admin\Pages\ServerMaker;
use Simplify\ServerMaker\Problems\ServerMakerProblems;
use Simplify\ServerMaker\ServerSettings\PerformanceSection;
use Throwable;

/** Step 3: the name, the node and port when there is something to choose, extra ports, and new ports for admins. */
final class ServerStep
{
    public static function make(ServerMaker $page): Step
    {
        $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.'.$key, $replace);
        $several = fn () => Ports::nodes()->count() > 1;

        return Step::make('server')
            ->label($t('steps.server'))
            ->schema([
                TextInput::make('name')
                    ->label($t('server.name'))
                    ->helperText($t('server.name_help'))
                    ->placeholder(fn () => $page->randomName())
                    ->required()
                    ->maxLength(191)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, ?string $old, Get $get, Set $set) => self::suggest($state, $old, $get, $set))
                    ->suffixAction(
                        Action::make('random_name')
                            ->icon('tabler-dice-5')
                            ->tooltip($t('server.random'))
                            ->action(function (Get $get, Set $set) use ($page): void {
                                $old = $get('name');
                                $set('name', $name = $page->randomName());
                                self::suggest($name, $old, $get, $set);
                            }),
                    ),
                Radio::make('server_color')
                    ->label($t('server.color'))
                    ->helperText($t('server.color_help'))
                    ->view('simplify-servermaker::wizard.colors')
                    ->options(fn () => ServerColor::choices())
                    ->in(fn () => array_keys(ServerColor::choices()))
                    ->nullable()
                    ->visible(fn () => ServerColor::choices() !== []),
                Toggle::make('steam_art')
                    ->label($t('server.steam_art'))
                    ->helperText(fn () => $t('server.steam_art_found', ['name' => $page->steamArt()['name'] ?? '']))
                    ->live()
                    ->visible(fn () => $page->steamArt() !== null),
                View::make('simplify-servermaker::wizard.steam-art')
                    ->viewData(fn () => ['art' => $page->steamArt()])
                    ->visible(fn (Get $get) => $get('steam_art') && $page->steamArt() !== null),
                TextInput::make('subdomain')
                    ->label($t('server.subdomain'))
                    ->helperText($t('server.subdomain_help'))
                    ->suffix(fn () => '.'.Subdomain::domain())
                    ->maxLength(63)
                    ->visible(fn () => Subdomain::available()),
                Select::make('node_id')
                    ->label($t('server.node'))
                    ->options(fn () => Ports::nodes()->orderBy('name')->get()->mapWithKeys(fn (Node $node) => [$node->id => $node->name.' · '.NodeRoom::free($node)])->all())
                    ->visible($several)
                    ->dehydratedWhenHidden()
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(fn ($state, Set $set) => $set('allocation_id', Ports::preferred((int) $state))),
                Select::make('allocation_id')
                    ->label($t('server.port'))
                    ->helperText($t('server.port_help'))
                    ->options(fn (Get $get) => Ports::options((int) $get('node_id')))
                    ->visible(fn (Get $get) => Ports::first((int) $get('node_id')) !== null)
                    ->dehydratedWhenHidden()
                    ->searchable()
                    ->native(false),
                View::make('simplify-servermaker::wizard.no-port')
                    ->viewData(fn (Get $get) => self::noPort((int) $get('node_id')))
                    ->visible(fn (Get $get) => Ports::first((int) $get('node_id')) === null),
                Actions::make([self::addPorts($t)])->visible(fn () => self::canAddPorts()),
                TextInput::make('extra_ports')
                    ->label($t('performance.extra_ports'))
                    ->helperText(fn () => $t('server.extra_ports_help', ['count' => PerformanceSection::maxPorts()]))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(fn () => PerformanceSection::maxPorts())
                    ->default(0)
                    ->visible(fn (Get $get) => PerformanceSection::maxPorts() > 0 && Ports::first((int) $get('node_id')) !== null),
            ])
            ->afterValidation(function () use ($page, $t): void {
                $nodeId = (int) ($page->data['node_id'] ?? 0);
                if (! Ports::nodes()->whereKey($nodeId)->exists()) {
                    throw ValidationException::withMessages(['data.node_id' => $t('server.node_denied')]);
                }
                $allocation = (int) ($page->data['allocation_id'] ?? 0);
                if (! Ports::free($nodeId)->whereKey($allocation)->exists()) {
                    $page->data['allocation_id'] = Ports::preferred($nodeId);
                }
                $subdomain = strtolower(trim((string) ($page->data['subdomain'] ?? '')));
                $page->data['subdomain'] = $subdomain;
                if ($subdomain !== '' && ($reason = Subdomain::check($subdomain))) {
                    throw ValidationException::withMessages(['data.subdomain' => $reason]);
                }
                if ($page->data['allocation_id'] === null) {
                    throw ValidationException::withMessages(['data.allocation_id' => $t('server.no_port_short')]);
                }
                $extra = min(max(0, (int) ($page->data['extra_ports'] ?? 0)), PerformanceSection::maxPorts());
                $page->data['extra_ports'] = $extra;
                $main = Ports::free($nodeId)->whereKey((int) $page->data['allocation_id'])->first();
                if ($extra > 0 && $main && Ports::free($nodeId)->where('ip', $main->ip)->whereKeyNot($main->id)->count() < $extra) {
                    throw ValidationException::withMessages(['data.extra_ports' => $t('server.extra_ports_none')]);
                }
                $page->stepDone(3);
            });
    }

    /** Administrators who may add ports to a node, as on Pelican's own Create server page. */
    private static function canAddPorts(): bool
    {
        return Access::admin() && (bool) user()?->can('create', Allocation::class);
    }

    /** New ports on the chosen node, without leaving for Nodes › Allocations (tester, rc.1). */
    private static function addPorts(callable $t): Action
    {
        return Action::make('add_ports')
            ->label($t('server.add_ports'))
            ->icon('tabler-plus')
            ->color('gray')
            // With its words, also with Pelican's icon-button style: a loose + between Port and Extra ports said
            // nothing (stable check 13-12, SM-B23). A link, not a Filament button: the frame has no bare .fi-btn.
            // (Action::LINK_VIEW is what Filament's own link style sets.)
            ->view(Action::LINK_VIEW)
            ->authorize(fn () => self::canAddPorts())
            ->modalHeading(fn (Get $get) => $t('server.add_ports_to', ['node' => (string) Ports::nodes()->find((int) $get('node_id'))?->name]))
            ->modalSubmitActionLabel($t('server.add'))
            ->schema(fn (Get $get) => [
                // Only a choice when the node has ports on more than one address; else the new ports simply go next
                // to the others.
                Select::make('ip')
                    ->label($t('server.ip'))
                    ->options(fn () => self::portIps((int) $get('node_id')))
                    ->default(fn () => array_key_first(self::portIps((int) $get('node_id'))))
                    ->visible(fn () => count(self::portIps((int) $get('node_id'))) > 1)
                    ->required()
                    ->native(false),
                TextInput::make('ports')
                    ->label($t('server.ports'))
                    ->helperText($t('server.ports_help'))
                    ->placeholder('27015-27020, 8211')
                    ->required()
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t): void {
                        if (NewPorts::parse((string) $value) === null) {
                            $fail($t('server.ports_invalid'));
                        }
                    }),
            ])
            ->action(function (array $data, Get $get, Set $set) use ($t): void {
                $nodeId = (int) $get('node_id');
                $node = Ports::nodes()->find($nodeId);
                $ports = NewPorts::parse((string) ($data['ports'] ?? ''));
                $ips = $node ? NewPorts::ips($node) : [];
                $ip = (string) (($data['ip'] ?? null) ?: array_key_first($ips));
                if (! $node || $ports === null || ! array_key_exists($ip, $ips)) {
                    Notification::make()->title($t('server.ports_invalid'))->danger()->send();

                    return;
                }
                try {
                    $added = NewPorts::add($node, $ip, $ports);
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title($t('server.ports_failed'))->body($exception->getMessage())->danger()->send();

                    return;
                }
                if ($added === 0) {
                    Notification::make()->title($t('server.ports_none'))->warning()->send();

                    return;
                }
                if (! Ports::free($nodeId)->whereKey((int) $get('allocation_id'))->exists()) {
                    $set('allocation_id', Ports::preferred($nodeId));
                }
                Notification::make()->title($t('server.ports_added', ['count' => $added]))->success()->send();
            });
    }

    /** @return array<string, string> the addresses new ports on this node can get, the preselected one first */
    private static function portIps(int $nodeId): array
    {
        $node = Ports::nodes()->find($nodeId);

        return $node ? NewPorts::ips($node) : [];
    }

    /** Fills in a subdomain from the name, unless someone typed their own. */
    private static function suggest(?string $name, ?string $old, Get $get, Set $set): void
    {
        $current = (string) $get('subdomain');
        if (Subdomain::available() && ($current === '' || $current === Subdomain::suggest((string) $old))) {
            $set('subdomain', Subdomain::suggest((string) $name));
        }
    }

    /** @return array{node: string, url: ?string} */
    private static function noPort(int $nodeId): array
    {
        $node = Ports::nodes()->find($nodeId);
        $url = $node && user()?->can('update', $node)
            ? rescue(fn () => route('filament.admin.resources.nodes.edit', ['record' => $node, 'tab' => 'allocations::data::tab']), null, false)
            : null;

        return ['node' => (string) ($node->name ?? ''), 'url' => $url, 'problem' => $node ? ServerMakerProblems::noPortId((int) $node->id) : null];
    }
}
