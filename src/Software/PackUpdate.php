<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Software;

use App\Models\Backup;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Backups\InitiateBackupService;
use BackedEnum;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Simplify\ServerMaker\Modpacks\Sources;
use Simplify\ServerMaker\Problems\ProblemLog;
use Simplify\ServerMaker\ServerSettings\SoftwareSection;
use Throwable;

/**
 * Update pack: a modpack server gets another version of the pack it runs, in one go. The server stops, a backup is
 * made, the pack is reinstalled with the chosen version and, when asked, the server starts again. Each step waits
 * for Wings, so the steps run one at a time: right away when someone presses Update, then from Pelican's scheduler
 * every minute and when Wings reports a finished installation. No queue worker is needed. The person who started
 * it gets the outcome in the bell. If the backup fails, nothing changes.
 *
 * The state is kept in the cache per server: stage stopping → backup → installing → starting → done (or failed).
 */
final class PackUpdate
{
    private const LIST = 'simplify-servermaker.pack-updates';

    /** Seconds before a server that does not stop is killed, and before a stuck step gives up. */
    public const STOP_KILL = 180;

    public const STOP_GIVE_UP = 600;

    public const STEP_GIVE_UP = 3600;

    /** For the tests: replace the pack site (source), Wings' answers (state), its power actions, the backup and the reinstall. */
    public static ?Closure $source = null;

    public static ?Closure $install = null;

    public static ?Closure $state = null;

    public static ?Closure $power = null;

    public static ?Closure $backup = null;

    /** @return array<string, mixed>|null */
    public static function current(Server $server): ?array
    {
        $state = Cache::get(self::key((int) $server->id));

        return is_array($state) ? $state : null;
    }

    public static function running(Server $server): bool
    {
        $state = self::current($server);

        return $state !== null && ! in_array($state['stage'], ['done', 'failed'], true);
    }

    /**
     * The pack a modpack server runs, its versions (newest first) and the newest, or null when it runs no pack that
     * a pack site knows.
     *
     * @return array{key: string, title: string, installed: ?string, installed_label: ?string, versions: array<string, string>, newest: ?string}|null
     */
    public static function pack(Server $server): ?array
    {
        if (self::$source !== null) {
            return (self::$source)($server);
        }
        $current = CurrentSoftware::of((string) $server->egg?->name);
        if (($current['type'] ?? null) !== 'modpack') {
            return null;
        }
        $pack = CurrentSoftware::modpack((string) $server->egg->name, Startup::of($server)['environment']);
        if ($pack === null) {
            return null;
        }
        $versions = Sources::versions($pack['modpack']);
        $card = Sources::pack($pack['modpack']);
        if ($versions === [] || $card === null) {
            return null;
        }
        $installed = $pack['modpack_version'];

        return [
            'key' => $pack['modpack'],
            'title' => $card->title,
            'installed' => $installed,
            'installed_label' => $installed !== null ? ($versions[$installed] ?? $installed) : null,
            'versions' => $versions,
            'newest' => array_key_first($versions),
        ];
    }

    /** Whether a newer version than the installed one is out (the list is newest first). */
    public static function newer(array $pack): bool
    {
        return $pack['newest'] !== null && $pack['installed'] !== null && (string) $pack['newest'] !== (string) $pack['installed']
            && array_search((string) $pack['installed'], array_map('strval', array_keys($pack['versions'])), true) !== false;
    }

    /** Starts the update; errors are on data.version. */
    public static function begin(Server $server, User $user, string $version, bool $restart): void
    {
        abort_unless(SoftwareSection::canUse($server), 403);
        $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.pack_update.'.$key, $replace);
        if (self::running($server)) {
            throw ValidationException::withMessages(['version' => $t('busy')]);
        }
        if ($server->status !== null || ! $server->installed_at) {
            throw ValidationException::withMessages(['version' => __('simplify-servermaker::maker.software.blocked.installing')]);
        }
        $pack = self::pack($server);
        if ($pack === null || ! array_key_exists($version, $pack['versions'])) {
            throw ValidationException::withMessages(['version' => __('simplify-servermaker::maker.modpack.version_required')]);
        }
        if (! self::backupRoom($server)) {
            throw ValidationException::withMessages(['version' => $t('no_room')]);
        }
        Cache::put(self::key((int) $server->id), [
            'server_id' => (int) $server->id,
            'user_id' => (int) $user->id,
            'pack' => $pack['key'],
            'title' => $pack['title'],
            'version' => $version,
            'label' => $pack['versions'][$version],
            'restart' => $restart,
            'stage' => 'stopping',
            'since' => time(),
            'stop_sent' => null,
            'backup_id' => null,
        ], now()->addDay());
        $list = (array) Cache::get(self::LIST, []);
        $list[(int) $server->id] = true;
        Cache::put(self::LIST, $list, now()->addDay());
        self::advance($server);
    }

    /** Whether Pelican lets this server make one more backup (its limit, counting the ones running). */
    public static function backupRoom(Server $server): bool
    {
        return (int) $server->backup_limit > 0
            && $server->backups()->where(fn ($query) => $query->whereNull('completed_at')->orWhere('is_successful', true))->count() < (int) $server->backup_limit;
    }

    /** Every running update one step further; for the scheduler. */
    public static function advanceAll(): int
    {
        $moved = 0;
        foreach (array_keys((array) Cache::get(self::LIST, [])) as $id) {
            $server = Server::query()->find((int) $id);
            if ($server === null || ! self::running($server)) {
                self::forget((int) $id);

                continue;
            }
            self::advance($server);
            $moved++;
        }

        return $moved;
    }

    /** One step, as far as Wings allows now. Never throws: a problem ends the update with a message in the bell. */
    public static function advance(Server $server): void
    {
        // One at a time: the scheduler, Wings' report and the open page can all move it.
        $lock = Cache::lock('simplify-servermaker.pack-update-lock.'.(int) $server->id, 120);
        if (! $lock->get()) {
            return;
        }
        try {
            self::steps($server);
        } finally {
            $lock->release();
        }
    }

    private static function steps(Server $server): void
    {
        for ($steps = 0; $steps < 8; $steps++) {
            $state = self::current($server);
            if ($state === null || ! self::running($server)) {
                return;
            }
            try {
                $next = self::step($server->fresh() ?? $server, $state);
            } catch (Throwable $exception) {
                report($exception);
                self::fail($server, $state, 'error', $exception);

                return;
            }
            if ($next === null) {
                return;
            }
            self::save($next);
        }
    }

    /**
     * The next state, or null to wait for Wings.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>|null
     */
    private static function step(Server $server, array $state): ?array
    {
        $waited = time() - (int) $state['since'];
        switch ($state['stage']) {
            case 'stopping':
                if (self::status($server) === 'offline') {
                    return [...$state, 'stage' => 'backup', 'since' => time()];
                }
                if ($state['stop_sent'] === null) {
                    self::power($server, 'stop');

                    return [...$state, 'stop_sent' => time()];
                }
                if ($waited > self::STOP_GIVE_UP) {
                    self::fail($server, $state, 'stop');

                    return null;
                }
                if ($waited > self::STOP_KILL && empty($state['killed'])) {
                    self::power($server, 'kill');

                    return [...$state, 'killed' => true];
                }

                return null;
            case 'backup':
                if ($state['backup_id'] === null) {
                    $backup = self::$backup !== null
                        ? (self::$backup)($server, $state)
                        : app(InitiateBackupService::class)->handle($server, __('simplify-servermaker::maker.pack_update.backup_name', ['version' => $state['label']]));

                    return [...$state, 'backup_id' => (int) $backup->id];
                }
                $backup = Backup::query()->find((int) $state['backup_id']);
                if ($backup === null || ($backup->completed_at !== null && ! $backup->is_successful)) {
                    self::fail($server, $state, 'backup');

                    return null;
                }
                if ($backup->completed_at === null) {
                    if ($waited > self::STEP_GIVE_UP) {
                        self::fail($server, $state, 'backup');
                    }

                    return null;
                }

                return [...$state, 'stage' => 'installing', 'since' => time()];
            case 'installing':
                $apply = self::$install ?? fn (Server $server, array $startup) => ChangeSoftware::apply($server, $startup);
                $apply($server, SoftwareSection::startupFor($server, [
                    'type' => 'modpack',
                    'modpack' => $state['pack'],
                    'modpack_version' => $state['version'],
                ]));

                return [...$state, 'stage' => 'starting', 'since' => time()];
            case 'starting':
                $server = $server->fresh() ?? $server;
                $status = $server->status instanceof BackedEnum ? $server->status->value : $server->status;
                if ($status === 'install_failed' || $status === 'reinstall_failed') {
                    self::fail($server, $state, 'install');

                    return null;
                }
                if ($status !== null) {
                    if ($waited > self::STEP_GIVE_UP) {
                        self::fail($server, $state, 'install');
                    }

                    return null;
                }
                if ($state['restart']) {
                    self::power($server, 'start');
                }

                return [...$state, 'stage' => 'finish'];
            case 'finish':
                self::notify($state, Notification::make()->success()->title(__('simplify-servermaker::maker.pack_update.done', ['pack' => $state['title'], 'version' => $state['label']])));

                return [...$state, 'stage' => 'done', 'since' => time()];
        }

        return null;
    }

    private static function status(Server $server): string
    {
        if (self::$state !== null) {
            return (string) (self::$state)($server);
        }
        try {
            return (string) $server->retrieveStatus()->value;
        } catch (Throwable) {
            return 'unknown';
        }
    }

    private static function power(Server $server, string $action): void
    {
        if (self::$power !== null) {
            (self::$power)($server, $action);

            return;
        }
        app(DaemonServerRepository::class)->setServer($server)->power($action)->throw();
    }

    /** @param  array<string, mixed>  $state */
    private static function fail(Server $server, array $state, string $reason, ?Throwable $exception = null): void
    {
        $message = __('simplify-servermaker::maker.pack_update.failed.'.$reason, ['pack' => $state['title']]);
        $notification = Notification::make()->danger()->title($message);
        $user = User::query()->find((int) $state['user_id']);
        if ($user !== null) {
            $problem = ProblemLog::record('software', $user, $message, $exception);
            $notification->actions(ProblemLog::explainActions($problem));
        }
        self::notify($state, $notification);
        self::save([...$state, 'stage' => 'failed', 'reason' => $reason, 'since' => time()]);
    }

    /** @param  array<string, mixed>  $state */
    private static function notify(array $state, Notification $notification): void
    {
        $user = User::query()->find((int) $state['user_id']);
        if ($user !== null) {
            $notification->sendToDatabase($user);
        }
    }

    /** @param  array<string, mixed>  $state */
    private static function save(array $state): void
    {
        Cache::put(self::key((int) $state['server_id']), $state, now()->addDay());
        if (in_array($state['stage'], ['done', 'failed'], true)) {
            self::forget((int) $state['server_id'], keepState: true);
        }
    }

    private static function forget(int $serverId, bool $keepState = false): void
    {
        $list = (array) Cache::get(self::LIST, []);
        unset($list[$serverId]);
        Cache::put(self::LIST, $list, now()->addDay());
        if (! $keepState) {
            Cache::forget(self::key($serverId));
        }
    }

    private static function key(int $serverId): string
    {
        return 'simplify-servermaker.pack-update.'.$serverId;
    }
}
