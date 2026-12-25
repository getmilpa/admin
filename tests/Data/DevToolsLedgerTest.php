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

namespace Milpa\Admin\Tests\Data;

use Milpa\Admin\Data\DevToolsLedger;
use Milpa\Admin\Tests\Fixtures\LedgerReadProbe;
use Milpa\Agent\SessionFile;
use Milpa\Agent\SessionStore;
use Milpa\EventStore\Event;
use Milpa\EventStore\FileEventStore;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class DevToolsLedgerTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'devtools-ledger-');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testProjectionVerifiesEachCallAndKeepsItsPositionEvenAcrossStreams(): void
    {
        $id = SessionStore::PREFIX . 'focused';
        $other = SessionStore::PREFIX . 'other';
        $store = SessionFile::open($this->path, writeV2: true);
        $payload = ['messages' => [str_repeat('ñ', 640)], 'window' => ['🌱']];
        $store->append(new Event($id, 'session.started', ['goal' => 'Look'], 1, null));
        $store->append(new Event($id, 'session.model_called', $payload, 2, null));
        $store->append(new Event($other, 'session.model_called', $payload, 3));
        $instant = new \DateTimeImmutable('2026-04-03T04:05:06.123456Z');
        $store->append(new Event($id, 'session.model_called', $payload, 4, $instant));
        $bytes = file_get_contents($this->path);
        self::assertStringContainsString('"mode":"delta"', $bytes);

        $result = DevToolsLedger::read($this->path, $id);
        self::assertSame(0, $result['unreadable']);
        self::assertSame([$id], array_keys($result['streams']));
        $events = $result['streams'][$id];
        self::assertSame([1, 2, 4], array_column($events, 'seq'));
        self::assertSame([['goal' => 'Look'], [], []], array_column($events, 'payload'));
        self::assertNull($events[1]->recordedAt);
        self::assertEquals($instant, $events[2]->recordedAt);
        self::assertSame($bytes, file_get_contents($this->path));
    }

    public function testErrorsAreCountedBeforeFilteringAndOnlyALiteralRestartsTheChain(): void
    {
        $id = SessionStore::PREFIX . 'one';
        $store = SessionFile::open($this->path, writeV2: true);
        $payload = ['messages' => [str_repeat('x', 1024)], 'window' => ['✓']];
        $store->append(new Event($id, 'session.model_called', $payload, 1));
        $store->append(new Event($id, 'session.model_called', $payload, 2));
        [$base, $delta] = file($this->path);
        $bad = json_decode($delta, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('delta', $bad['codec']['messages']['mode']);
        $bad['codec']['messages']['result_sha256'] = str_repeat('0', 64);
        $partial = json_decode($base, true, flags: \JSON_THROW_ON_ERROR);
        $partial['payload']['window'] = null;
        unset($partial['codec']['window']);
        $other = (new Event('unrelated', 'notice', ['tag' => 'skip'], 3))->toArray();

        foreach ([$bad, $partial, $other + ['v' => null], $other + ['codec' => false], $other + ['v' => 99]] as $invalid) {
            $bytes = $base . " \t\r\n" . json_encode($invalid, \JSON_THROW_ON_ERROR) . "\n" . $delta . $base . $delta;
            file_put_contents($this->path, $bytes);
            foreach ([null, $id, 'missing'] as $only) {
                $view = DevToolsLedger::read($this->path, $only);
                self::assertSame(2, $view['unreadable']);
                self::assertSame($only === 'missing' ? [] : [1, 1, 2], array_column($view['streams'][$id] ?? [], 'seq'));
            }
            self::assertSame($bytes, file_get_contents($this->path));
        }
    }

    public function testLegacyRowsKeepFileOrderAtTiesAndCountDamageBeforeFiltering(): void
    {
        $lines = [
            new Event('A', 'after', ['n' => 3], 3, null),
            new Event('B', 'other', [], 1, null),
            new Event('A', 'session.model_called', ['private' => 'input'], 1, null),
            new Event('A', 'turn', ['n' => 1], 1, null),
        ];
        $raw = array_map(static fn (Event $event): string => json_encode($event->toArray(), \JSON_THROW_ON_ERROR), $lines);
        $bytes = implode("\r\n \t\nnull\n", $raw) . "\n{\"stream_id\":\"B\"}\n{";
        file_put_contents($this->path, $bytes);

        foreach ([null, 'A'] as $only) {
            $view = DevToolsLedger::read($this->path, $only);
            self::assertSame(5, $view['unreadable']);
            self::assertSame($only === null ? ['A', 'B'] : ['A'], array_keys($view['streams']));
            self::assertSame(['session.model_called', 'turn', 'after'], array_column($view['streams']['A'], 'type'));
            self::assertSame([[], ['n' => 1], ['n' => 3]], array_column($view['streams']['A'], 'payload'));
        }
        self::assertSame($bytes, file_get_contents($this->path));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAWriterCanCommitWhileThePanelFoldsTheOriginalRange(): void
    {
        require __DIR__ . '/../Fixtures/LedgerReadProbe.php';
        $store = new FileEventStore($this->path);
        $store->append(new Event('s', 'opened', [], 1));
        $store->append(new Event('s', 'continued', [], 2));
        LedgerReadProbe::$afterLine = function () use ($store): void {
            $writer = fopen($this->path, 'ab');
            try {
                $start = hrtime(true);
                self::assertTrue(flock($writer, LOCK_EX | LOCK_NB));
                self::assertLessThan(10_000_000, hrtime(true) - $start);
            } finally {
                fclose($writer);
            }
            $store->append(new Event('s', 'later', [], 3));
        };

        $first = DevToolsLedger::read($this->path);
        self::assertNull(LedgerReadProbe::$afterLine);
        self::assertSame([1, 2], array_column($first['streams']['s'], 'seq'));
        self::assertSame(0, $first['unreadable']);
        self::assertSame([1, 2, 3], array_column(DevToolsLedger::read($this->path)['streams']['s'], 'seq'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAChangedPrefixIsNotReportedAsAnOrdinaryUnreadableRow(): void
    {
        require __DIR__ . '/../Fixtures/LedgerReadProbe.php';
        $row = json_encode((new Event('s', 'before', [], 1))->toArray(), \JSON_THROW_ON_ERROR) . "\n";
        foreach (['overwrite', 'replace', 'truncate'] as $fault) {
            file_put_contents($this->path, $row . $row);
            LedgerReadProbe::$afterLine = function () use ($row, $fault): void {
                $new = str_replace('before', 'edited', $row) . $row;
                if ($fault === 'replace') {
                    file_put_contents($this->path . '.new', $new);
                    rename($this->path . '.new', $this->path);
                } else {
                    file_put_contents($this->path, $fault === 'truncate' ? '' : $new);
                }
            };
            try {
                DevToolsLedger::read($this->path);
                self::fail('Published a partial or inconsistent ledger.');
            } catch (\RuntimeException) {
                self::assertNull(LedgerReadProbe::$afterLine);
            }
            $next = DevToolsLedger::read($this->path);
            self::assertSame($fault === 'truncate' ? [] : ['edited', 'before'], array_column($next['streams']['s'] ?? [], 'type'));
        }
    }

    public function testAnOrdinaryEventKeepsItsRestoredPayloadAndEqualSequenceOrder(): void
    {
        $store = new FileEventStore($this->path, deltaLists: ['note' => ['lines']], writeV2: true);
        $original = ['lines' => [str_repeat('界', 500)]];
        $changed = ['lines' => [...$original['lines'], 'new']];
        $store->append(new Event('a', 'note', $original, 1));
        $store->append(new Event('a', 'note', $changed, 2));
        $store->append(new Event('a', 'other', ['seen' => true], 2));
        self::assertStringContainsString('"mode":"delta"', file_get_contents($this->path));
        $view = DevToolsLedger::read($this->path);
        self::assertSame(0, $view['unreadable']);
        self::assertSame([$original, $changed, ['seen' => true]], array_column($view['streams']['a'], 'payload'));
    }

    public function testPayloadKeysAreCheckedBeforeDroppingModelInputAndNestedListsSurvive(): void
    {
        $events = [
            ['type' => 'note', 'payload' => ['nested' => ['one', 'two']], 'seq' => 1],
            ['type' => 'session.model_called', 'payload' => ['messages' => ['private']], 'seq' => 2],
            ['type' => 'session.model_called', 'payload' => ['unnamed'], 'seq' => 3],
            ['type' => 'note', 'payload' => ['ok' => true, 4 => 'unnamed'], 'seq' => 4],
            ['type' => 'note', 'payload' => [], 'seq' => 5, 'recorded_at' => null],
        ];
        foreach ($events as $event) {
            file_put_contents($this->path, json_encode(['stream_id' => 'one'] + $event, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND);
        }

        $result = DevToolsLedger::read($this->path);
        self::assertSame(2, $result['unreadable']);
        self::assertSame([1, 2, 5], array_column($result['streams']['one'], 'seq'));
        self::assertSame([['nested' => ['one', 'two']], [], []], array_column($result['streams']['one'], 'payload'));
        self::assertSame([null, null, null], array_column($result['streams']['one'], 'recordedAt'));
    }
}
