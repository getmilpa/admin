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

namespace Milpa\Admin\Rendering;

use Milpa\Admin\AdminSettings;
use Milpa\Admin\Components\DevToolsComponent;
use Milpa\Admin\Controllers\AdminController;
use Milpa\Admin\Data\DevToolsSource;
use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Render the read-only ledger overview or session timeline in the request locale.
 *
 * @internal
 */
final readonly class DevToolsPanelRenderer
{
    public function __construct(private Catalog $catalog, private AdminSettings $settings, private ?string $lang = null)
    {
    }

    /**
     * The Dev tools section (greenhouse decisions/0205): the overview — the agent's sessions with their state
     * and real token cost, each id a link into its timeline; the debt signals by kind, the four real kinds
     * listed even at zero, each with its one-line gloss; the evidence ledger; the declared log's tail — or,
     * when the state carries a session, the drill-down: its header, the way back, and the timeline. Every
     * block paints its own empty and error states, so one ledger failing leaves the others readable, and
     * the page says which store or file the ledger was read from. Not one form, not one button: the
     * section reads and never acts.
     */
    public function render(StateSnapshot $state): string
    {
        $data = $state->data;

        return ($data['view'] ?? '') === DevToolsComponent::VIEW_SESSION
            ? $this->devtoolsSession($data)
            : $this->devtoolsOverview($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function devtoolsOverview(array $data): string
    {
        $out = ['<h2 class="mui-h2">' . Html::escape($this->catalog->tr('devtools.heading'))
            . ' <span class="mui-badge">' . Html::escape($this->catalog->tr('devtools.readonly')) . '</span></h2>'];
        $out[] = '<p class="admin-devtools__hint">' . Html::escape($this->catalog->tr('devtools.hint')) . '</p>';

        $unavailable = $this->devtoolsUnavailable($data);
        if ($unavailable !== null) {
            $out[] = $unavailable;
        } else {
            $out[] = $this->devtoolsSessions(\is_array($data['sessions'] ?? null) ? $data['sessions'] : [], $this->source($data));
            $out[] = $this->devtoolsDebt(\is_array($data['debt'] ?? null) ? $data['debt'] : []);
            $out[] = $this->devtoolsEvidence(\is_array($data['evidence'] ?? null) ? $data['evidence'] : []);
        }
        $out[] = $this->devtoolsLog(\is_array($data['log'] ?? null) ? $data['log'] : []);

        return implode("\n", $out);
    }

    /**
     * The notice when the agent ledger cannot be read — naming the package (and where the ledger would be
     * read from) when it is not installed, the missing store and kernel when the app registered neither —
     * or null when it can.
     *
     * @param array<string, mixed> $data
     */
    private function devtoolsUnavailable(array $data): ?string
    {
        if (($data['available'] ?? false) === true) {
            return null;
        }

        return PanelHtml::notice(($data['why'] ?? '') === DevToolsSource::WHY_KERNEL
            ? $this->catalog->tr('devtools.no_kernel')
            : $this->catalog->tr('devtools.no_agent', $this->source($data)));
    }

    /**
     * Where the ledger is read from — the registered store's class or the file's path — or the none glyph.
     *
     * @param array<string, mixed> $data
     */
    private function source(array $data): string
    {
        $source = $data['source'] ?? null;

        return \is_string($source) && $source !== '' ? $source : $this->catalog->tr('none');
    }

    /**
     * The sessions block: the table of the newest sessions, then the hint that says where the ledger was
     * read from and what the read left out — lines that could not be read, streams without a start, older
     * sessions past the cap.
     *
     * @param array<string, mixed> $block
     */
    private function devtoolsSessions(array $block, string $source): string
    {
        $rows = PanelHtml::rows($block['rows'] ?? null);

        return $this->devtoolsBlock('sessions', $block, $rows === [], fn (): string => PanelHtml::table(
            $this->catalog,
            ['col.session', 'col.state', 'col.goal', 'col.mode', 'col.tokens', 'col.pending'],
            array_map($this->sessionRow(...), $rows),
        )) . "\n" . $this->ledgerHint($source, $block);
    }

    /**
     * «Read from X · N line(s) could not be read · N stream(s) without a start · N older not listed» —
     * only the parts that are true.
     *
     * @param array<string, mixed> $block
     */
    private function ledgerHint(string $source, array $block): string
    {
        $parts = [$this->catalog->tr('devtools.source', $source)];
        foreach (['unreadable' => 'devtools.ledger.unreadable', 'unstarted' => 'devtools.sessions.unstarted', 'more' => 'devtools.sessions.more'] as $field => $key) {
            $count = $block[$field] ?? 0;
            if (\is_int($count) && $count > 0) {
                $parts[] = $this->catalog->tr($key, (string) $count);
            }
        }

        return '<p class="admin-devtools__hint">' . Html::escape(implode(' · ', $parts)) . '</p>';
    }

    /**
     * One session row: the id linking into its timeline, the state badge, the goal cut short, the mode,
     * the provider's tokens in/out (or «not reported» — absent is not zero), and what it waits on — the
     * reason as a badge, the question itself inline beside it.
     *
     * @param array<mixed> $row
     */
    private function sessionRow(array $row): string
    {
        $id = (string) ($row['id'] ?? '');
        $pending = \is_array($row['pending'] ?? null) ? $row['pending'] : null;
        $pendingHtml = Html::escape($this->catalog->tr('none'));
        if ($pending !== null) {
            $reason = (string) ($pending['reason'] ?? '');
            $question = (string) ($pending['question'] ?? '');
            $pendingHtml = '<span class="mui-badge mui-badge--accent">'
                . Html::escape($reason !== '' ? $reason : $this->catalog->tr('devtools.pending')) . '</span>'
                . ($question !== '' ? ' <small>' . Html::escape(self::cut($question, 120)) . '</small>' : '');
        }

        return '<tr>'
            . '<td><a href="' . Html::escape($this->sessionUrl($id)) . '"><code>' . Html::escape($id) . '</code></a></td>'
            . '<td>' . $this->stateBadge((string) ($row['state'] ?? '')) . '</td>'
            . '<td>' . Html::escape(self::cut((string) ($row['goal'] ?? ''), 72)) . '</td>'
            . '<td><code>' . Html::escape((string) ($row['mode'] ?? '')) . '</code></td>'
            . '<td><code>' . Html::escape($this->tokens($row)) . '</code></td>'
            . '<td>' . $pendingHtml . '</td>'
            . '</tr>';
    }

    /**
     * @param array<string, mixed> $block
     */
    private function devtoolsDebt(array $block): string
    {
        $rows = PanelHtml::rows($block['kinds'] ?? null);

        return $this->devtoolsBlock('debt', $block, ($block['total'] ?? 0) === 0, fn (): string => PanelHtml::table(
            $this->catalog,
            ['col.kind', 'col.count', 'col.sessions'],
            array_map($this->debtRow(...), $rows),
        ));
    }

    /** @param array<string, mixed> $kind */
    private function debtRow(array $kind): string
    {
        $name = (string) ($kind['kind'] ?? '');
        $gloss = $this->catalog->has('devtools.debt.kind.' . $name)
            ? '<br><small>' . Html::escape($this->catalog->tr('devtools.debt.kind.' . $name)) . '</small>' : '';
        $links = array_map($this->sessionLink(...), PanelHtml::strings($kind['sessions'] ?? null));

        return '<tr><td><code>' . Html::escape($name) . '</code>' . $gloss . '</td>'
            . '<td>' . (int) ($kind['count'] ?? 0) . '</td>'
            . '<td>' . ($links === [] ? Html::escape($this->catalog->tr('none')) : implode(' ', $links)) . '</td></tr>';
    }

    /** @param array<string, mixed> $block */
    private function devtoolsEvidence(array $block): string
    {
        $items = PanelHtml::rows($block['items'] ?? null);

        return $this->devtoolsBlock('evidence', $block, $items === [], fn (): string => PanelHtml::table(
            $this->catalog,
            ['col.time', 'col.session', 'col.kind', 'col.reference'],
            array_map($this->evidenceRow(...), $items),
        ));
    }

    /** @param array<string, mixed> $item */
    private function evidenceRow(array $item): string
    {
        $todo = PanelHtml::detail($item['todo'] ?? null);
        $detail = PanelHtml::detail($item['detail'] ?? null);

        return '<tr><td>' . DevToolsTable::time($this->catalog, $item['when'] ?? null) . '</td>'
            . '<td>' . $this->sessionLink((string) ($item['session'] ?? '')) . '</td>'
            . '<td><code>' . Html::escape((string) ($item['kind'] ?? '')) . '</code></td>'
            . '<td><code>' . Html::escape((string) ($item['reference'] ?? '')) . '</code>'
            . ($todo === '' ? '' : ' <small>' . Html::escape($this->catalog->tr('devtools.evidence.todo', $todo)) . '</small>')
            . ($detail === '' ? '' : ' <small>' . Html::escape($detail) . '</small>') . '</td></tr>';
    }

    private function sessionLink(string $id): string
    {
        return '<a href="' . Html::escape($this->sessionUrl($id)) . '"><code>' . Html::escape($id) . '</code></a>';
    }

    /**
     * A read failure has its own notice, never the empty state. Even at zero debt
     * the table remains visible so the categories and session counts have a home.
     *
     * @param array<string, mixed> $block
     * @param callable(): string   $table
     */
    private function devtoolsBlock(string $section, array $block, bool $empty, callable $table): string
    {
        $key = 'devtools.' . $section;
        $error = $block['error'] ?? null;

        return implode("\n", array_filter([
            '<h3 class="mui-h3">' . Html::escape($this->catalog->tr($key)) . '</h3>',
            $section === 'sessions' ? '' : '<p class="admin-devtools__hint">' . Html::escape($this->catalog->tr($key . '.hint')) . '</p>',
            match (true) {
                \is_string($error) => PanelHtml::notice($this->catalog->tr($key . '.error', $error), 'danger'),
                $empty => PanelHtml::notice($this->catalog->tr($key . '.empty')) . ($section === 'debt' ? "\n" . $table() : ''),
                default => $table(),
            },
        ]));
    }

    /**
     * The log block: what `admin.log` declared, or that it declared nothing; a path outside the app root,
     * a missing or an unreadable file as a notice that names the path — and, when no root is known, the
     * notice that says so; an empty file said so; else the tail in a `<pre>`.
     *
     * @param array<string, mixed> $log
     */
    private function devtoolsLog(array $log): string
    {
        $out = ['<h3 class="mui-h3">' . Html::escape($this->catalog->tr('devtools.log')) . '</h3>'];
        if (($log['declared'] ?? false) !== true) {
            $out[] = PanelHtml::notice($this->catalog->tr('devtools.log.undeclared'));

            return implode("\n", $out);
        }
        $path = (string) ($log['path'] ?? '');
        $error = $log['error'] ?? null;
        if (\is_string($error)) {
            $key = match ($error) {
                'missing' => 'devtools.log.missing',
                DevToolsSource::LOG_OUTSIDE => 'devtools.log.outside',
                default => 'devtools.log.unreadable',
            };
            $out[] = PanelHtml::notice($this->catalog->tr($key, $path), 'danger');
            if (!\is_string($log['root'] ?? null)) {
                $out[] = PanelHtml::notice($this->catalog->tr('devtools.log.no_root'), 'warning');
            }

            return implode("\n", $out);
        }
        $lines = PanelHtml::strings($log['lines'] ?? null);
        if ($lines === []) {
            $out[] = PanelHtml::notice($this->catalog->tr('devtools.log.empty', $path));

            return implode("\n", $out);
        }

        $out[] = '<p class="admin-devtools__hint">' . Html::escape($this->catalog->tr('devtools.log.tail', (string) \count($lines), $path))
            . (($log['truncated'] ?? false) === true ? ' · ' . Html::escape($this->catalog->tr('devtools.log.truncated')) : '') . '</p>';
        $out[] = '<pre class="admin-log"><code>' . Html::escape(implode("\n", $lines)) . '</code></pre>';

        return implode("\n", $out);
    }

    /**
     * The drill-down of one session: the header with its state, goal, mode, tokens, debt count and
     * instants; the way back to the ledgers; the timeline — time, event, detail — as the projector paints
     * it, under one line saying where the stream was read from. A session nobody recorded is a notice,
     * not a blank page.
     *
     * @param array<string, mixed> $data
     */
    private function devtoolsSession(array $data): string
    {
        $session = \is_array($data['row'] ?? null) ? $data['row'] : null;
        $id = (string) ($data['id'] ?? ($session['id'] ?? ''));

        $out = ['<h2 class="mui-h2">' . Html::escape($this->catalog->tr('devtools.session', $id))
            . ($session !== null ? ' ' . $this->stateBadge((string) ($session['state'] ?? '')) : '') . '</h2>'];
        $out[] = '<p class="admin-devtools__actions"><a class="mui-btn mui-btn--ghost" href="' . Html::escape($this->withLang($this->settings->sectionUrl(DevToolsComponent::SECTION))) . '">'
            . Html::escape($this->catalog->tr('devtools.back')) . '</a></p>';

        $unavailable = $this->devtoolsUnavailable($data);
        $error = $data['error'] ?? null;
        if ($unavailable !== null) {
            $out[] = $unavailable;

            return implode("\n", $out);
        }
        if (\is_string($error)) {
            $out[] = PanelHtml::notice($this->catalog->tr('devtools.sessions.error', $error), 'danger');

            return implode("\n", $out);
        }
        if (($data['found'] ?? false) !== true || $session === null) {
            $out[] = PanelHtml::notice($this->catalog->tr('devtools.session.unknown', $id));
            $out[] = $this->ledgerHint($this->source($data), $data);

            return implode("\n", $out);
        }

        $out[] = $this->sessionFacts($session);
        $out[] = '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('devtools.timeline')) . '</h3>';
        $unreadable = $data['unreadable'] ?? 0;
        $out[] = '<p class="admin-devtools__hint">' . Html::escape($this->catalog->tr('devtools.timeline.hint', $this->source($data))
            . (\is_int($unreadable) && $unreadable > 0 ? ' · ' . $this->catalog->tr('devtools.ledger.unreadable', (string) $unreadable) : '')) . '</p>';
        $out[] = (new DevToolsTable($this->catalog))->timeline($data);

        return implode("\n", $out);
    }

    /**
     * The drill-down header as a fact list: goal, mode, tokens in and out, debt signals, events, the first
     * and last instants, why it ended when it did, and the closure verdict when the house derived one.
     *
     * @param array<mixed> $session
     */
    private function sessionFacts(array $session): string
    {
        $fact = static fn (string $label, string $valueHtml): string => '<dt>' . Html::escape($label) . '</dt><dd>' . $valueHtml . '</dd>';
        $tokens = fn (mixed $count): string => \is_int($count) ? number_format($count) : $this->catalog->tr('devtools.tokens.unreported');

        $facts = $fact($this->catalog->tr('col.goal'), Html::escape((string) ($session['goal'] ?? '')))
            . $fact($this->catalog->tr('col.mode'), '<code>' . Html::escape((string) ($session['mode'] ?? '')) . '</code>')
            . $fact($this->catalog->tr('devtools.tokens.in'), Html::escape($tokens($session['tokensIn'] ?? null)))
            . $fact($this->catalog->tr('devtools.tokens.out'), Html::escape($tokens($session['tokensOut'] ?? null)))
            . $fact($this->catalog->tr('devtools.debt'), (string) (int) ($session['debt'] ?? 0))
            . $fact($this->catalog->tr('devtools.events'), (string) (int) ($session['events'] ?? 0))
            . $fact($this->catalog->tr('devtools.started'), DevToolsTable::time($this->catalog, $session['startedAt'] ?? null))
            . $fact($this->catalog->tr('devtools.last'), DevToolsTable::time($this->catalog, $session['lastAt'] ?? null));
        if (\is_string($session['endedBecause'] ?? null)) {
            $facts .= $fact($this->catalog->tr('devtools.ended_because'), Html::escape($session['endedBecause']));
        }
        $closure = \is_array($session['closure'] ?? null) ? $session['closure'] : null;
        if ($closure !== null) {
            $verified = ($closure['verified'] ?? false) === true;
            $facts .= $fact(
                $this->catalog->tr('devtools.closure'),
                '<span class="mui-badge ' . ($verified ? 'mui-badge--success' : 'mui-badge--danger') . '">' . Html::escape($this->catalog->tr($verified ? 'devtools.flag.verified' : 'devtools.flag.unverified')) . '</span>'
                . ($verified ? '' : ' ' . Html::escape($this->catalog->tr('devtools.closure.reasons', (string) (int) ($closure['reasons'] ?? 0)))),
            );
        }

        return '<dl class="admin-devtools__facts">' . $facts . '</dl>';
    }

    /** The state badge of a session: `running` green, `waiting` accent, `interrupted` amber, `done` plain. */
    private function stateBadge(string $state): string
    {
        $class = match ($state) {
            DevToolsSource::STATE_RUNNING => 'mui-badge mui-badge--success',
            DevToolsSource::STATE_WAITING => 'mui-badge mui-badge--accent',
            DevToolsSource::STATE_INTERRUPTED => 'mui-badge mui-badge--warning',
            default => 'mui-badge',
        };
        $label = $this->catalog->has('devtools.state.' . $state) ? $this->catalog->tr('devtools.state.' . $state) : $state;

        return '<span class="' . $class . '" data-state="' . Html::escape($state) . '">' . Html::escape($label) . '</span>';
    }

    /**
     * «in / out» from the provider's own numbers, or «not reported» when no call carried usage.
     *
     * @param array<mixed> $row
     */
    private function tokens(array $row): string
    {
        $in = $row['tokensIn'] ?? null;
        $out = $row['tokensOut'] ?? null;
        if (!\is_int($in) || !\is_int($out)) {
            return $this->catalog->tr('devtools.tokens.unreported');
        }

        return number_format($in) . ' / ' . number_format($out);
    }

    /** The URL of one session's timeline inside the Dev tools section, carrying the request's `?lang=` when it had one. */
    private function sessionUrl(string $id): string
    {
        return $this->withLang($this->settings->sectionUrl(DevToolsComponent::SECTION), [DevToolsComponent::SESSION_PARAM => $id]);
    }

    /**
     * A panel URL with its query — plus `lang` when the request overrode the locale, so the page it opens
     * answers in the same language as the one it was opened from.
     *
     * @param array<string, string> $query
     */
    private function withLang(string $url, array $query = []): string
    {
        if ($this->lang !== null) {
            $query[AdminController::LANG_PARAM] = $this->lang;
        }

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    /** The text cut to `$max` code points with an ellipsis — whole characters, no mbstring. */
    private static function cut(string $text, int $max): string
    {
        return preg_match('/^(.{' . ($max - 1) . '}).+/us', $text, $head) === 1 ? $head[1] . '…' : $text;
    }
}
