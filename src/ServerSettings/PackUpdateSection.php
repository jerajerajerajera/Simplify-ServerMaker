<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\ServerSettings;

use App\Enums\SubuserPermission;
use App\Exceptions\Service\Backup\TooManyBackupsException;
use App\Models\Server;
use App\Services\Backups\InitiateBackupService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;
use Simplify\ServerMaker\Problems\ProblemLog;
use Simplify\ServerMaker\Software\PackUpdate;
use Throwable;

/**
 * The parts of Server software around the pack and the backup:
 * - Update pack: on a modpack server, the pack it runs with the newest version and one button. The update stops the
 *   server, makes its own backup and installs the version; no name to type.
 * - Create backup: where other software needs a recent backup first, the button to make one right there.
 */
final class PackUpdateSection
{
    /** @var array<int, array<string, mixed>|null> The pack per server, once per request (the pack sites are slow). */
    private static array $packs = [];

    /** @return list<Actions> */
    public static function components(Server $server): array
    {
        if (! SoftwareSection::canUse($server) || self::pack($server) === null) {
            return [];
        }

        return [Actions::make([self::updateAction($server)])];
    }

    /** @return list<Actions> */
    public static function backupNeeded(Server $server): array
    {
        $user = user();
        if ($user === null || ! $user->can(SubuserPermission::BackupCreate, $server)) {
            return [];
        }

        return [
            Actions::make([self::backupAction($server)])
                // Only while other software is chosen or the name is typed, and no recent backup is there.
                ->visible(function (Get $get) use ($server): bool {
                    $state = [];
                    foreach (['type', 'software', 'version', 'modpack', 'modpack_version', 'confirm'] as $key) {
                        $state[$key] = $get($key);
                    }

                    return SoftwareSection::changed($server, $state) && self::backupState($server) !== 'ok';
                }),
        ];
    }

    /** ok (a successful backup from the last 30 minutes), running (one is being made) or none. */
    public static function backupState(Server $server): string
    {
        $recent = $server->backups()->where('created_at', '>=', now()->subMinutes(30));
        if ((clone $recent)->where('is_successful', true)->whereNotNull('completed_at')->exists()) {
            return 'ok';
        }

        return (clone $recent)->whereNull('completed_at')->exists() ? 'running' : 'none';
    }

    /** @return array<string, mixed>|null */
    private static function pack(Server $server, bool $advance = false): ?array
    {
        if ($advance && PackUpdate::running($server)) {
            PackUpdate::advance($server);
        }
        $id = (int) $server->id;
        if (! array_key_exists($id, self::$packs)) {
            try {
                self::$packs[$id] = PackUpdate::pack($server);
            } catch (Throwable $exception) {
                report($exception);
                self::$packs[$id] = null;
            }
        }

        return self::$packs[$id];
    }

    private static function updateAction(Server $server): Action
    {
        $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.pack_update.'.$key, $replace);

        return Action::make('simplifyUpdatePack')
            ->view('simplify-servermaker::server-settings.pack-update')
            ->viewData(fn (): array => [
                // While the page is open, each refresh moves the update too (the scheduler does it otherwise).
                'pack' => self::pack($server, advance: true),
                'progress' => PackUpdate::current($server),
                'running' => PackUpdate::running($server),
            ])
            ->disabled(fn () => PackUpdate::running($server))
            ->modalHeading(fn () => $t('heading', ['pack' => self::pack($server)['title'] ?? '']))
            ->modalDescription($t('steps'))
            ->modalIcon('tabler-refresh')
            ->modalWidth('md')
            ->modalSubmitActionLabel($t('update_pack'))
            ->fillForm(fn () => ['version' => (string) (self::pack($server)['newest'] ?? ''), 'restart' => true])
            ->schema([
                Select::make('version')
                    ->label($t('version'))
                    ->options(function () use ($server, $t): array {
                        $pack = self::pack($server) ?? ['versions' => [], 'newest' => null, 'installed' => null];
                        $options = [];
                        foreach ($pack['versions'] as $id => $label) {
                            $options[(string) $id] = match ((string) $id) {
                                (string) $pack['newest'] => $t('newest', ['version' => $label]),
                                (string) $pack['installed'] => $t('installed_option', ['version' => $label]),
                                default => $label,
                            };
                        }

                        return $options;
                    })
                    ->selectablePlaceholder(false)
                    ->required(),
                Checkbox::make('restart')->label($t('restart')),
            ])
            ->action(function (array $data, Action $action) use ($server): void {
                try {
                    PackUpdate::begin($server, user(), (string) ($data['version'] ?? ''), (bool) ($data['restart'] ?? true));
                } catch (ValidationException $exception) {
                    Notification::make()->warning()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }
            });
    }

    private static function backupAction(Server $server): Action
    {
        $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.pack_update.'.$key, $replace);

        return Action::make('simplifyCreateBackup')
            ->view('simplify-servermaker::server-settings.backup-needed')
            ->viewData(fn (): array => [
                'message' => __('simplify-servermaker::maker.software.blocked.backup'),
                'running' => self::backupState($server) === 'running',
            ])
            ->disabled(fn () => self::backupState($server) === 'running')
            ->action(function () use ($server, $t): void {
                try {
                    app(InitiateBackupService::class)->handle($server, __('simplify-servermaker::maker.software.title'));
                } catch (TooManyBackupsException) {
                    Notification::make()->warning()->title($t('no_room'))->send();

                    return;
                } catch (Throwable $exception) {
                    report($exception);
                    $problem = ProblemLog::record('software', user(), $t('backup_failed_start'), $exception);
                    Notification::make()->danger()->title($t('backup_failed_start'))->actions(ProblemLog::explainActions($problem))->send();

                    return;
                }
                Notification::make()->success()->title($t('backup_started'))->send();
            });
    }
}
