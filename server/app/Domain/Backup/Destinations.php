<?php

namespace App\Domain\Backup;

use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\DomainException;
use App\Models\BackupDestination;
use ZionEX\Platform\Backup\BackupArchive;
use ZionEX\Platform\Backup\BackupException;
use ZionEX\Platform\Backup\Destinations as Engine;

/**
 * The places a backup is copied to (owner decision 2026-10-29): a folder (USB drive, second disk, network share),
 * S3-compatible storage (Backblaze B2, Wasabi, AWS…), Google Drive, or another server by SFTP. The copying is the
 * ZionEX Platform's (0.8.0, taken from here); the Suite keeps which types are paid and turns the Platform's errors
 * into its own, so screens and runs show them as before.
 */
final class Destinations
{
    public const TYPES = Engine::TYPES;

    /** Settings each type needs: key => [label, secret?] */
    public const FIELDS = Engine::FIELDS;

    /**
     * Copies that leave the premises: cloud storage and another server. A paid add-on for clients licensed from
     * 2026-11-07; a folder (USB drive, second disk, network share) stays free, so every client can keep a copy.
     */
    public const PAID = ['s3', 'gdrive', 'sftp'];

    public const ADDON = 'offsite_backup';

    /** Whether this type may be used here: free, licensed, or a destination set up before it became paid. */
    public static function allowed(string $type, ?BackupDestination $existing = null): bool
    {
        return ! in_array($type, self::PAID, true) || app(LicenseManager::class)->hasAddon(self::ADDON)
            || ($existing && $existing->grandfathered && $existing->type === $type);
    }

    public static function put(string $type, array $c, string $local, string $name): void
    {
        self::run(fn () => Engine::put($type, $c, $local, $name));
    }

    /** @return list<string> backup file names held there, newest first */
    public static function list(string $type, array $c): array
    {
        return self::run(fn () => Engine::list($type, $c));
    }

    public static function get(string $type, array $c, string $name, string $local): void
    {
        self::run(fn () => Engine::get($type, $c, $name, $local));
    }

    public static function delete(string $type, array $c, string $name): void
    {
        self::run(fn () => Engine::delete($type, $c, $name));
    }

    /** Writes, lists and removes a small test file, so a wrong setting shows when it is saved. */
    public static function test(string $type, array $c): void
    {
        self::run(fn () => Engine::test($type, $c));
    }

    /** AWS Signature Version 4 headers (S3-compatible storage). */
    public static function s3Sign(string $method, string $host, string $path, array $query, string $body, string $region, string $key, string $secret, string $amzDate, array $extraHeaders = [], bool $payloadIsHash = false): array
    {
        return Engine::s3Sign($method, $host, $path, $query, $body, $region, $key, $secret, $amzDate, $extraHeaders, $payloadIsHash);
    }

    /** Newest first by the YYYYMMDD-HHMMSS stamp in a backup's name (the product-name prefix may have changed). */
    public static function newestFirst(string $a, string $b): int
    {
        return BackupArchive::newestFirst($a, $b);
    }

    /** @template T @param callable(): T $do @return T */
    private static function run(callable $do): mixed
    {
        try {
            return $do();
        } catch (BackupException $e) {
            throw new DomainException($e->getMessage());
        }
    }
}
