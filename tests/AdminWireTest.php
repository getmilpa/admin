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

namespace Milpa\Admin\Tests;

use Milpa\Admin\AdminPlugin;
use Milpa\Admin\AdminSettings;
use Milpa\Admin\AdminWire;
use Milpa\Admin\Controllers\LiveController;
use Milpa\Admin\Http\LoopbackOnlyMiddleware;
use Milpa\Admin\Tests\Fixtures\AdminWireLockProbe;
use Milpa\Admin\Tests\Fixtures\AllowAllMiddleware;
use Milpa\Container\DIContainer;
use Milpa\Runtime\Config;
use Milpa\Runtime\Support\AppRoot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class AdminWireTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/admin-wire-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
    }

    protected function tearDown(): void
    {
        $tree = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($tree as $entry) {
            $entry->isLink() || $entry->isFile() ? unlink($entry->getPathname()) : rmdir($entry->getPathname());
        }
        rmdir($this->root);
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function unsafeDeclarations(): iterable
    {
        yield 'open' => [[], ''];
        yield 'custom' => [[AllowAllMiddleware::class], ''];
        yield 'passkey with a short key' => [[AdminSettings::PASSKEY_GATE], 'too-short'];
        yield 'padding' => [[], str_repeat(' ', 64)];
        yield 'one repeated character' => [[], str_repeat('x', 64)];
        yield 'periodic' => [[], str_repeat('0123456789abcdef', 4)];
    }

    /** @param list<string> $middleware */
    #[DataProvider('unsafeDeclarations')]
    public function testExternalPanelRefusesBeforeRegisteringAController(array $middleware, string $secret): void
    {
        $container = new DIContainer();
        $container->registerService(Config::class, new Config(['admin' => ['middleware' => $middleware, 'secret' => $secret]]));
        $container->registerService(AppRoot::class, new AppRoot($this->root));
        try {
            (new AdminPlugin($container))->boot();
            self::fail('An exposed panel needs a strong declared key.');
        } catch (\LogicException $error) {
            self::assertStringContainsString('admin.secret or live.secret', $error->getMessage());
            self::assertStringContainsString('32 random bytes', $error->getMessage());
            if ($secret !== '') {
                self::assertStringNotContainsString($secret, $error->getMessage());
            }
        }
        self::assertFalse($container->getContainer()->has(LiveController::class));
        self::assertFileDoesNotExist($this->root . '/storage/admin-wire/.env.signing');
    }

    public function testDeclaredHouseKeyIsSharedForStateAndCannotBeUsedAsThePanelCsrfKey(): void
    {
        $key = random_bytes(32);
        $settings = AdminSettings::fromConfig(new Config([
            'admin' => ['middleware' => []],
            'live' => ['secret' => $key],
        ]), new AdminWire($this->root));
        self::assertTrue(hash_equals($key, $settings->signingSecret()));
        self::assertFalse(hash_equals($key, $settings->csrfSecret()));
        self::assertSame('declared:live.secret', $settings->secretSource());
        self::assertFileDoesNotExist($this->root . '/storage/admin-wire/.env.signing');
    }

    public function testTwoBootsOfOneHouseUseTheSamePrivateKeyAndAnotherHouseDoesNot(): void
    {
        $mask = umask(0000);
        try {
            $settings = new AdminSettings(
                middleware: [AllowAllMiddleware::class, LoopbackOnlyMiddleware::class],
                wire: new AdminWire($this->root),
            );
            $first = $settings->signingSecret();
            self::assertSame(0000, umask());
        } finally {
            umask($mask);
        }
        $dir = $this->root . '/storage/admin-wire';
        self::assertSame(0700, fileperms($dir) & 0777);
        self::assertSame(0600, fileperms($dir . '/.env.signing') & 0777);
        self::assertSame(32, filesize($dir . '/.env.signing'));
        self::assertSame("*\n", file_get_contents($dir . '/.gitignore'));
        self::assertSame('local:storage', $settings->secretSource());
        self::assertFalse(hash_equals($first, $settings->csrfSecret()));
        self::assertSame('', $settings->secret);
        $again = AdminSettings::fromConfig(null, new AdminWire($this->root));
        self::assertTrue(hash_equals($first, $again->signingSecret()));
        self::assertTrue(hash_equals($settings->csrfSecret(), $again->csrfSecret()));
        mkdir($this->root . '/other', 0700);
        $other = AdminSettings::fromConfig(null, new AdminWire($this->root . '/other'));
        self::assertFalse(hash_equals($first, $other->signingSecret()));
        self::assertSame([], glob($dir . '/.env.signing.*'));
    }

    public function testTheHigherPriorityKeyMustBeSafeEvenWhenTheHouseKeyIsGood(): void
    {
        $settings = AdminSettings::fromConfig(new Config([
            'admin' => ['middleware' => [], 'secret' => 'short'],
            'live' => ['secret' => bin2hex(random_bytes(32))],
        ]));
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('32 random bytes');
        $settings->signingSecret();
    }

    public function testAnUnwritableHouseAllowsOnlyAnEphemeralFallback(): void
    {
        mkdir($this->root . '/storage', 0500);
        try {
            if (is_writable($this->root . '/storage')) {
                self::markTestSkipped('This user can write through a read-only directory.');
            }
            $wire = new AdminWire($this->root);
            $settings = AdminSettings::fromConfig(null, $wire);
            self::assertSame('ephemeral:process', $settings->secretSource());
            self::assertSame(32, \strlen($settings->signingSecret()));
            self::assertDirectoryDoesNotExist($this->root . '/storage/admin-wire');

            $container = new DIContainer();
            $container->registerService(Config::class, new Config(['live' => ['secret' => random_bytes(32)]]));
            $container->registerService(AppRoot::class, new AppRoot($this->root));
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('persistent replay protection');
            (new AdminPlugin($container))->boot();
        } finally {
            chmod($this->root . '/storage', 0700);
        }
    }

    public function testStandaloneFallbackHasProcessScopeAndRetainsNoncesThroughClockSkew(): void
    {
        $local = new AdminSettings();
        self::assertSame('ephemeral:process', $local->secretSource());
        self::assertSame(32, \strlen($local->signingSecret()));
        self::assertTrue(hash_equals($local->signingSecret(), (new AdminSettings())->signingSecret()));
        self::assertFalse(hash_equals($local->signingSecret(), $local->csrfSecret()));
        foreach ([null, $this->root] as $root) {
            $nonce = bin2hex(random_bytes(16));
            $expired = time() - 10;
            self::assertTrue((new AdminWire($root))->consume($nonce, $expired));
            self::assertFalse((new AdminWire($root))->consume($nonce, $expired));
        }
    }

    public function testPersistentReplayProtectionSurvivesASecondBootWithoutPosixGeteuid(): void
    {
        $program = <<<'PHP'
            require $argv[1];
            if (function_exists('posix_geteuid')) {
                exit(2);
            }
            $wire = new \Milpa\Admin\AdminWire($argv[2]);
            echo $wire->consume('shared', time() + 60) ? 'accepted' : 'replay';
            PHP;
        foreach (['accepted', 'replay'] as $expected) {
            $process = proc_open(
                [PHP_BINARY, '-d', 'disable_functions=posix_geteuid', '-r', $program, \dirname(__DIR__) . '/vendor/autoload.php', $this->root],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), (string) $errors . $output);
            self::assertSame('', $errors);
            self::assertSame($expected, $output);
        }
        self::assertFileExists($this->root . '/storage/admin-wire/nonces.json');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testJournalInspectionHoldsASharedDirectoryLockOnlyDuringPreflight(): void
    {
        require __DIR__ . '/Fixtures/AdminWireLockProbe.php';
        $wire = new AdminWire($this->root);
        $dir = $this->root . '/storage/admin-wire';
        file_put_contents($dir . '/nonces.json', '{}');
        chmod($dir . '/nonces.json', 0600);
        $probe = fopen($dir, 'rb');
        self::assertIsResource($probe);
        try {
            $inspections = 0;
            AdminWireLockProbe::$atJournal = static function () use ($probe, &$inspections): void {
                ++$inspections;
                self::assertFalse(flock($probe, LOCK_EX | LOCK_NB, $busy));
                self::assertSame(1, $busy);
                self::assertTrue(flock($probe, LOCK_SH | LOCK_NB));
                self::assertTrue(flock($probe, LOCK_UN));
            };
            self::assertTrue($wire->consume('shared', time() + 60));
            self::assertFalse($wire->consume('shared', time() + 60));
            self::assertSame(2, $inspections);
            self::assertSame(2, AdminWireLockProbe::$attempts);
            self::assertTrue(flock($probe, LOCK_EX | LOCK_NB));
        } finally {
            fclose($probe);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLockFailureAndDirectoryReplacementAreRefusedBeforeOpeningTheJournal(): void
    {
        require __DIR__ . '/Fixtures/AdminWireLockProbe.php';
        $wire = new AdminWire($this->root);
        $dir = $this->root . '/storage/admin-wire';
        $probe = fopen($dir, 'rb');
        self::assertIsResource($probe);
        try {
            AdminWireLockProbe::$deny = true;
            $this->assertJournalRefused($wire);
            self::assertFileDoesNotExist($dir . '/nonces.json');

            AdminWireLockProbe::$deny = false;
            AdminWireLockProbe::$afterLock = static function () use ($dir): void {
                rename($dir, $dir . '-original');
                mkdir($dir, 0700);
            };
            $this->assertJournalRefused($wire);
            self::assertSame(2, AdminWireLockProbe::$attempts);
            self::assertSame(['.', '..'], scandir($dir));
            self::assertFileDoesNotExist($dir . '-original/nonces.json');
            self::assertTrue(flock($probe, LOCK_EX | LOCK_NB));
        } finally {
            fclose($probe);
        }
    }

    private function assertJournalRefused(AdminWire $wire): void
    {
        $mask = umask();
        try {
            $wire->consume('refused', time() + 60);
            self::fail('An unsafe nonce journal must be rejected.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('storage/admin-wire', $error->getMessage());
            self::assertSame($mask, umask());
        }
    }

    public function testPreflightKeepsTheOriginalJournalPrivateAfterBoot(): void
    {
        $wire = new AdminWire($this->root);
        $dir = $this->root . '/storage/admin-wire';
        $file = $dir . '/nonces.json';
        $bytes = '{"used":' . (time() + 60) . '}';
        file_put_contents($file, $bytes);
        chmod($file, 0600);
        $inode = fileinode($file);
        link($file, $this->root . '/alias');
        $this->assertJournalRefused($wire);
        unlink($this->root . '/alias');
        chmod($file, 0644);
        $this->assertJournalRefused($wire);
        chmod($file, 0600);
        try {
            foreach ([0755, 0500] as $mode) {
                chmod($dir, $mode);
                $this->assertJournalRefused($wire);
            }
        } finally {
            chmod($dir, 0700);
        }
        rename($dir, $dir . '-original');
        symlink($dir . '-original', $dir);
        $this->assertJournalRefused($wire);
        unlink($dir);
        rename($dir . '-original', $dir);
        self::assertSame($inode, fileinode($file));
        self::assertSame($bytes, file_get_contents($file));
        self::assertFalse($wire->consume('used', time() + 60));
    }

    /** @return iterable<string, array{string}> */
    public static function hazards(): iterable
    {
        foreach (['storage link', 'directory link', 'open directory', 'key link', 'hard link', 'open key', 'damaged key', 'nonce link', 'ignore link'] as $hazard) {
            yield $hazard => [$hazard];
        }
    }

    #[DataProvider('hazards')]
    public function testRefusalNeverChangesExistingBytes(string $hazard): void
    {
        $dir = $this->root . '/storage/admin-wire';
        $key = $dir . '/.env.signing';
        $target = $this->root . '/outside';
        $bytes = random_bytes(32);
        file_put_contents($target, $bytes);
        chmod($target, 0600);
        if ($hazard === 'storage link') {
            symlink($this->root, $this->root . '/storage');
        } elseif ($hazard === 'directory link') {
            mkdir($this->root . '/storage');
            symlink($this->root, $dir);
        } else {
            mkdir($dir, 0700, true);
            match ($hazard) {
                'key link' => symlink($target, $key),
                'hard link' => link($target, $key),
                'open directory' => chmod($dir, 0755),
                'nonce link' => symlink($target, $dir . '/nonces.json'),
                'ignore link' => symlink($target, $dir . '/.gitignore'),
                'damaged key' => file_put_contents($key, 'damaged'),
                default => copy($target, $key) && chmod($key, 0644),
            };
        }
        try {
            $wire = new AdminWire($this->root);
            $hazard === 'nonce link' ? $wire->consume('one', time() + 1) : $wire->localKey();
            self::fail('The storage boundary must reject ' . $hazard);
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('storage/admin-wire', $error->getMessage());
            self::assertStringNotContainsString($this->root, $error->getMessage());
        }
        self::assertTrue(hash_equals($bytes, (string) file_get_contents($target)));
        if ($hazard === 'damaged key') {
            self::assertSame('damaged', file_get_contents($key));
        }
    }
}
