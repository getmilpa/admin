<?php

/**
 * This file is part of Milpa Admin — the administration panel of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/admin
 */

declare(strict_types=1);

namespace Milpa\Admin;

use Milpa\Live\Contracts\Security\NonceStoreInterface;
use Milpa\Live\Security\FileNonceStore;

/**
 * Custody of the panel's local key and consumed envelopes. A house supplies
 * its root before boot (0650). A standalone loopback host has process scope.
 * Credentials stay in ignored storage under a name recognized by SecretFiles.
 *
 * @internal
 */
final class AdminWire implements NonceStoreInterface
{
    public const SKEW = 30;

    private readonly ?string $directory;
    private ?string $local = null;

    public function __construct(private readonly ?string $root = null)
    {
        $this->directory = $root === null || $root === '' || !is_dir($root)
            ? null
            : self::directory($root . '/storage');
    }

    /** The lifetime of an undeclared key, safe to show in Settings. */
    public function source(): string
    {
        return $this->directory === null ? AdminSettings::SECRET_PROCESS : AdminSettings::SECRET_STORAGE;
    }

    /** A local key is minted once. A damaged or exposed key needs operator intervention. */
    public function localKey(): string
    {
        // Both purposes see one generation even if the house rotates the key mid-boot.
        return $this->local ??= $this->readKey();
    }

    private function readKey(): string
    {
        if ($this->directory === null) {
            static $keys = [];

            return $keys[getmypid() . ':' . $this->root] ??= random_bytes(32);
        }

        self::checkDirectory($this->directory);
        $path = $this->directory . '/.env.signing';
        if (!file_exists($path) && !is_link($path)) {
            self::publish($path);
        }
        self::privateFile($path);
        $bytes = @file_get_contents($path, false, null, 0, 33);
        if ($bytes === false || \strlen($bytes) !== 32) {
            throw self::unsafe();
        }

        return $bytes;
    }

    /** Retain the nonce through the signer's last accepted second, including clock skew. */
    public function consume(string $nonce, int $expiresAt): bool
    {
        $clock = static fn (): int => time() - self::SKEW - 1;
        if ($this->directory === null) {
            static $seen = [];
            $seen = array_filter($seen, static fn (int $until): bool => $until > $clock());
            if (isset($seen[$nonce])) {
                return false;
            }
            $seen[$nonce] = $expiresAt;

            return true;
        }

        self::checkDirectory($this->directory);
        $file = $this->directory . '/nonces.json';
        // FileNonceStore can replace the journal while lstat is reading its old inode.
        // Share the writer's directory lock so a valid file never appears unlinked.
        $lock = self::open($this->directory, 'rb');
        try {
            if (!flock($lock, LOCK_SH)) {
                throw self::unsafe();
            }
            self::checkLock($this->directory, $lock);
            if (file_exists($file) || is_link($file)) {
                self::privateFile($file);
            }
        } finally {
            // The store takes LOCK_EX on a separate descriptor. Holding both would deadlock.
            fclose($lock);
        }

        $mask = umask(0077);
        try {
            return (new FileNonceStore($file, $clock))->consume($nonce, $expiresAt);
        } finally {
            umask($mask);
        }
    }

    private static function directory(string $storage): ?string
    {
        $dir = $storage . '/admin-wire';
        if (is_link($storage) || is_link($dir)) {
            throw self::unsafe();
        }
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return null;
        }
        self::checkDirectory($dir);
        if (!is_writable($dir)) {
            return null;
        }

        // Custom houses need the same exclusion as the framework's storage root.
        $ignore = $dir . '/.gitignore';
        if (!is_file($ignore)) {
            self::publish($ignore, "*\n");
        }
        if (is_link($ignore) || @file_get_contents($ignore, false, null, 0, 3) !== "*\n") {
            throw self::unsafe();
        }

        return $dir;
    }

    /** @return array{dev: int, ino: int, mode: int, uid: int} */
    private static function checkDirectory(string $dir): array
    {
        clearstatcache(true);
        $stat = @lstat($dir);
        if (is_link(\dirname($dir)) || $stat === false || ($stat['mode'] & 0170077) !== 0040000
            || (\function_exists('posix_geteuid') && $stat['uid'] !== posix_geteuid())) {
            throw self::unsafe();
        }

        return $stat;
    }

    /**
     * Recheck the path after waiting. The descriptor must still match the private
     * directory. checkDirectory() also checks the effective user when available.
     *
     * @param resource $lock
     */
    private static function checkLock(string $dir, $lock): void
    {
        $named = self::checkDirectory($dir);
        $held = fstat($lock);
        if ($held === false || $held['dev'] !== $named['dev'] || $held['ino'] !== $named['ino']
            || $held['mode'] !== 0040700 || $named['mode'] !== $held['mode']
            || $held['uid'] !== $named['uid']) {
            throw self::unsafe();
        }
    }

    private static function privateFile(string $path): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0177777) !== 0100600 || $stat['nlink'] !== 1) {
            throw self::unsafe();
        }
    }

    /** Serialize first use, including a second boot arriving during the write. */
    private static function publish(string $path, ?string $contents = null): void
    {
        $guard = \dirname($path) . '/.init.lock';
        if (is_link($guard)) {
            throw self::unsafe();
        }
        $lock = self::open($guard, 'cb');
        try {
            if (!flock($lock, LOCK_EX)) {
                throw self::unsafe();
            }
            clearstatcache(true, $path);
            if (!file_exists($path) && !is_link($path)) {
                self::install($path, $contents ?? random_bytes(32));
            }
        } finally {
            fclose($lock);
        }
    }

    /** @return resource */
    private static function open(string $path, string $mode)
    {
        $mask = umask(0077);
        try {
            return @fopen($path, $mode) ?: throw self::unsafe();
        } finally {
            umask($mask);
        }
    }

    private static function install(string $path, #[\SensitiveParameter] string $bytes): void
    {
        $temporary = $path . '.' . bin2hex(random_bytes(12));
        $handle = self::open($temporary, 'xb');
        try {
            if (fwrite($handle, $bytes) !== \strlen($bytes) || !fflush($handle) || !fsync($handle)
                || !@rename($temporary, $path)) {
                throw self::unsafe();
            }
        } finally {
            fclose($handle);
            @unlink($temporary);
        }
    }

    private static function unsafe(): \RuntimeException
    {
        return new \RuntimeException('Check storage/admin-wire. Use a private directory (0700) and regular files (0600), or restore the original 32-byte key.');
    }
}
