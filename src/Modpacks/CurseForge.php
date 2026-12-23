<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Modpacks;

use Simplify\ServerMaker\Access;
use Simplify\ServerMaker\CoreApi;
use Simplify\ServerMaker\Settings;
use Simplify\ServerMaker\Toolkit;

/**
 * CurseForge (api.curseforge.com): only with an API key. The key goes into the server as its variable API_KEY, where
 * the server's owner can read it: an administrator gets the panel's key, anyone else only a key of their own.
 */
final class CurseForge implements Source
{
    private const TOOLKIT_KEYS = Toolkit::KEYS;

    private const API = 'https://api.curseforge.com/v1';

    private const MINECRAFT = 432;

    private const MODPACKS = 4471;

    public function name(): string
    {
        return 'CurseForge';
    }

    public function available(): bool
    {
        return $this->key() !== '';
    }

    /**
     * The line (maker.modpack.<line>) that says why there are no CurseForge packs: an administrator adds the panel's
     * key, anyone else their own on Simplify's Connections page (add-on API 6). Null with a key, and when the person
     * has no place to add one.
     */
    public static function missingKeyLine(): ?string
    {
        if ((new self)->available()) {
            return null;
        }
        if (Access::admin()) {
            // With Simplify's menu by subject the key is on one page, whichever add-on has the field (V71).
            if (CoreApi::atLeast(19)) {
                return 'curseforge_off_page';
            }

            // Toolkit's settings hold the key while Toolkit runs, and Server Maker's field is hidden then (SM-B30).
            return Toolkit::has(Toolkit::KEYS) ? 'curseforge_off_toolkit' : 'curseforge_off';
        }

        return self::hasOwnKeys() && CoreApi::atLeast(6) ? 'curseforge_own' : null;
    }

    public function search(string $query): array
    {
        $data = $this->get('/mods/search', [
            'gameId' => self::MINECRAFT,
            'classId' => self::MODPACKS,
            'searchFilter' => $query,
            'sortField' => 2,
            'sortOrder' => 'desc',
            'pageSize' => 8,
        ]);
        $packs = [];
        foreach ($data['data'] ?? [] as $item) {
            if (is_array($item) && ! empty($item['id'])) {
                $packs[] = $this->card((string) $item['id'], $item);
            }
        }

        return $packs;
    }

    public function pack(string $id): ?Pack
    {
        $data = $this->get('/mods/'.$id)['data'] ?? [];

        return (int) ($data['classId'] ?? 0) === self::MODPACKS ? $this->card($id, $data) : null;
    }

    public function versions(string $id): array
    {
        $items = $this->get('/mods/'.$id.'/files', ['pageSize' => 50])['data'] ?? [];
        usort($items, fn ($a, $b) => strtotime((string) ($b['fileDate'] ?? '')) <=> strtotime((string) ($a['fileDate'] ?? '')));
        $versions = [];
        foreach ($items as $item) {
            // Only files with a server pack can run as a server.
            if (! empty($item['id']) && (! empty($item['isServerPack']) || ! empty($item['serverPackFileId']))) {
                $versions[(string) $item['id']] = Pack::text($item['displayName'] ?? $item['fileName'] ?? $item['id'], 100);
            }
        }

        return $versions;
    }

    public function runtime(string $id, string $version): array
    {
        $item = $this->get('/mods/'.$id.'/files/'.rawurlencode($version))['data'] ?? [];
        if ((string) ($item['modId'] ?? '') !== $id) {
            return [];
        }
        $minecraft = Sources::newestRelease($item['gameVersions'] ?? []);

        return $minecraft === null ? [] : ['minecraft' => $minecraft];
    }

    public function eggFile(string $id): string
    {
        return 'egg-curseforge-generic.json';
    }

    public function environment(string $id, string $version, array $environment): array
    {
        return Sources::require($environment, ['PROJECT_ID' => $id, 'VERSION_ID' => $version, 'API_KEY' => $this->key()]);
    }

    private function card(string $id, array $data): Pack
    {
        return new Pack(
            'curseforge',
            $id,
            Pack::text($data['name'] ?? $id, 100),
            Pack::text($data['summary'] ?? '', 220),
            Remote::safeUrl($data['logo']['thumbnailUrl'] ?? null),
            Remote::safeUrl($data['links']['websiteUrl'] ?? null)
                ?? 'https://www.curseforge.com/minecraft/modpacks/'.rawurlencode((string) ($data['slug'] ?? $id)),
        );
    }

    /**
     * An administrator: with Simplify Toolkit its key (their own, else the panel's; Toolkit's README, "For other
     * Simplify add-ons"), so there is one CurseForge key on the panel; the Server Maker's own key from before stays as
     * a fallback. Anyone else: only their own key, never the panel's, because their server can read it.
     */
    private function key(): string
    {
        $user = user();
        $toolkit = self::TOOLKIT_KEYS;
        if (! Access::admin($user)) {
            return $user !== null && self::hasOwnKeys() ? (string) $toolkit::get($toolkit::CURSEFORGE, $user) : '';
        }
        $key = Toolkit::has($toolkit) ? (string) $toolkit::curseForge($user) : '';

        return $key !== '' ? $key : (string) Settings::get('curseforge_key', '');
    }

    /** Whether people can save a CurseForge key of their own: only with Simplify Toolkit. */
    private static function hasOwnKeys(): bool
    {
        return Toolkit::has(self::TOOLKIT_KEYS) && method_exists(self::TOOLKIT_KEYS, 'get');
    }

    private function get(string $path, array $query = []): array
    {
        return $this->available() ? Remote::json(self::API.$path, $query, ['x-api-key' => $this->key()]) : [];
    }
}
