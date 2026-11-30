<?php

declare(strict_types=1);

namespace Simplify\ServerMaker\Games;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Simplify\ServerMaker\Modpacks\Sources;
use Throwable;

/**
 * Minecraft releases and the Java each one needs, from Mojang's public version list. Answers are cached for six
 * hours; a failed lookup for ten minutes, so an unreachable Mojang never slows the Server Maker down twice.
 */
final class MinecraftVersions
{
    private const MANIFEST = 'https://piston-meta.mojang.com/mc/game/version_manifest_v2.json';

    private const FALLBACK = ['1.21.10', '1.21.8', '1.21.4', '1.21.1', '1.20.6', '1.20.4', '1.20.1', '1.19.4', '1.18.2', '1.16.5', '1.12.2'];

    /** @return array<string, string> newest first, version => version */
    public static function releases(): array
    {
        $releases = self::remember('releases', function (): ?array {
            $versions = self::manifest()['versions'] ?? [];
            $ids = [];
            foreach ($versions as $version) {
                if (($version['type'] ?? '') === 'release' && is_string($version['id'] ?? null)) {
                    $ids[] = $version['id'];
                }
            }

            return $ids === [] ? null : array_slice($ids, 0, 80);
        });

        $list = $releases ?: self::FALLBACK;

        return array_combine($list, $list);
    }

    /**
     * True when releases() answers from memory. The Server Maker then shows the list at once; else it shows the step
     * first and asks Mojang after it (ServerMaker::loadVersions), so a click never waits for Mojang.
     */
    public static function known(): bool
    {
        return Cache::get('simplify-servermaker.mojang.releases') !== null;
    }

    /**
     * The versions the Server Maker knows without asking: offered while Mojang's list is on its way.
     *
     * @return array<string, string> newest first, version => version
     */
    public static function builtIn(): array
    {
        return array_combine(self::FALLBACK, self::FALLBACK);
    }

    public static function newest(): string
    {
        return array_key_first(self::releases());
    }

    /** The Java major version a release needs: Mojang's own answer, else the known table. */
    public static function java(string $minecraft, string $type): int
    {
        // Paper publishes its own (newer) Java requirements.
        if ($type === 'plugins' || ! Minecraft::validVersion($minecraft)) {
            return Java::forMinecraft($minecraft, $type);
        }
        $major = self::remember('java.'.$minecraft, function () use ($minecraft): ?int {
            foreach (self::manifest()['versions'] ?? [] as $version) {
                if (($version['id'] ?? '') !== $minecraft) {
                    continue;
                }
                $url = (string) ($version['url'] ?? '');
                if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'piston-meta.mojang.com') {
                    return null;
                }

                return self::major(Http::timeout(4)->connectTimeout(2)->get($url)->json('javaVersion.majorVersion'));
            }

            return null;
        });

        // Checked again after the cache: Redis (the usual cache on a panel that came from Pterodactyl) gives a number
        // back as a string, and a cache can hold anything an older version wrote there.
        return self::major($major) ?? Java::forMinecraft($minecraft, $type);
    }

    /** A Java major version from Mojang or the cache, as a whole number, else null. */
    private static function major(mixed $value): ?int
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return null;
        }
        $major = (int) $value;

        return $major >= 8 && $major <= 99 ? $major : null;
    }

    private static function manifest(): array
    {
        return self::remember('manifest', function (): ?array {
            $response = Http::timeout(4)->connectTimeout(2)->get(self::MANIFEST);

            return $response->successful() ? $response->json() : null;
        }) ?? [];
    }

    private static function remember(string $key, callable $resolve): mixed
    {
        $key = 'simplify-servermaker.mojang.'.$key;
        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached === false ? null : $cached;
        }
        try {
            $value = $resolve();
        } catch (Throwable) {
            $value = null;
        }
        Cache::put($key, $value ?? false, $value === null ? 600 : 21600);

        return $value;
    }

    /**
     * The Java major version for a chosen Minecraft Java type, version or modpack (form state), else null.
     *
     * @param  array<string, mixed>  $data
     */
    public static function javaFor(array $data): ?int
    {
        $type = (string) ($data['type'] ?? '');
        if (! Minecraft::isJava($type)) {
            return null;
        }
        if ($type === 'proxy') {
            return 21;
        }
        if ($type === 'modpack') {
            $runtime = Sources::runtime($data['modpack'] ?? null, $data['modpack_version'] ?? null);
            if (in_array($runtime['java'] ?? null, Java::MAJORS, true)) {
                return $runtime['java'];
            }

            return isset($runtime['minecraft']) ? self::java($runtime['minecraft'], $type) : null;
        }
        $version = (string) ($data['version'] ?? '');

        return Minecraft::validVersion($version) ? self::java($version, $type) : null;
    }
}
