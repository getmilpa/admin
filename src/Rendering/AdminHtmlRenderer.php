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
use Milpa\Admin\Components\HouseComponent;
use Milpa\Admin\Components\IdentityComponent;
use Milpa\Admin\Components\PluginsComponent;
use Milpa\Admin\Components\RoutesComponent;
use Milpa\Admin\Components\SettingsComponent;
use Milpa\Admin\Components\StackComponent;
use Milpa\Admin\Controllers\AdminController;
use Milpa\Admin\Data\DevToolsSource;
use Milpa\Admin\HouseCli;
use Milpa\Runtime\Stack\StackReader;
use Milpa\Admin\I18n\Catalog;
use Milpa\Runtime\Stack\ResolvedEnv;
use Milpa\Live\Contracts\Component\ComponentDefinitionInterface;
use Milpa\Live\Contracts\Rendering\ComponentRendererInterface;
use Milpa\Live\Contracts\Transport\StateTransferCodecInterface;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\RenderResult;
use Milpa\Live\ValueObjects\RenderTarget;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Paints the panel's own components — `admin-plugins`, `admin-routes`, `admin-settings`, `admin-stack` and
 * `admin-devtools` — as HTML on the `mui-*` design classes, and closes each with its signed state envelope
 * like every Milpa component.
 *
 * Every string a human reads comes from the {@see Catalog} — the one the request's {@see ComponentContext}
 * names by locale, else the one the renderer booted with; every value from the state is escaped; the
 * links it emits (the compose file, a session's timeline, the way back) are built from the declared
 * {@see AdminSettings}, and carry `?lang=` when the request overrode the locale, so a drill-down keeps
 * answering in the language it was opened in.
 *
 * The Dev tools envelope is the exception to «the state as mounted»: what travels is
 * {@see DevToolsComponent::envelope()} — `{view, session}` — and a request that carries that envelope
 * re-mounts through {@see DevToolsComponent::propsOf()} instead of painting an envelope that holds no
 * ledger.
 */
final class AdminHtmlRenderer implements ComponentRendererInterface
{
    /** The locale the request overrode the panel's with — carried as `?lang=` on every link this renderer emits; null when it did not. */
    private ?string $lang = null;

    public function __construct(
        private readonly StateTransferCodecInterface $codec,
        private Catalog $catalog,
        private readonly AdminSettings $settings,
    ) {
    }

    /** HTML only — the TUI projection is a later slice. */
    public function supportsTarget(RenderTarget $target): bool
    {
        return $target === RenderTarget::HTML;
    }

    /**
     * Mounts (unless the request carries state) and paints the component the contract names. A Dev tools
     * request that carries state carries the travelling `{view, session}` and is re-mounted from it.
     */
    public function render(ComponentDefinitionInterface $component, RenderRequest $request): RenderResult
    {
        $state = match (true) {
            $component instanceof IdentityComponent => $component->mount($request->props, $request->context),
            $request->state === null => $component->mount($request->props, $request->context),
            $component instanceof DevToolsComponent && DevToolsComponent::travels($request->state) => $component->mount(DevToolsComponent::propsOf($request->state), $request->context),
            default => $request->state,
        };
        $name = $component::contract()->name;
        $painter = $this->forLocale($request->context->locale);

        $body = match ($name) {
            HouseComponent::NAME => $painter->house($state),
            IdentityComponent::NAME => $painter->identity($state),
            PluginsComponent::NAME => (new PluginsPanelRenderer($painter->catalog, $painter->settings))->render($state),
            RoutesComponent::NAME => $painter->routes($state),
            SettingsComponent::NAME => $painter->settings($state),
            StackComponent::NAME => $painter->stack($state),
            DevToolsComponent::NAME => $painter->devtools($state),
            default => throw new \InvalidArgumentException(\sprintf(
                '%s renders %s, %s, %s, %s, %s, %s and %s, not «%s».',
                self::class,
                HouseComponent::NAME,
                IdentityComponent::NAME,
                PluginsComponent::NAME,
                RoutesComponent::NAME,
                SettingsComponent::NAME,
                StackComponent::NAME,
                DevToolsComponent::NAME,
                $name,
            )),
        };

        $travels = $component instanceof DevToolsComponent ? DevToolsComponent::envelope($state) : $state;
        $html = \sprintf(
            '<section %s>%s</section>%s',
            Html::attrs([
                'class' => 'admin-section admin-section--' . $name,
                'id' => $state->componentId,
                'data-milpa-component-id' => $state->componentId,
            ]),
            $body,
            $this->envelope($travels),
        );

        return new RenderResult(output: $html, state: $travels, format: RenderTarget::HTML);
    }

    /**
     * This renderer answering in the context's locale when the catalog carries it — itself otherwise. A
     * locale that differs from the one the renderer booted with is the request's `?lang=` override, and
     * the clone remembers it so every link it emits carries it on.
     */
    private function forLocale(?string $locale): self
    {
        if ($locale === null || $locale === $this->catalog->locale() || !\in_array($locale, Catalog::locales(), true)) {
            return $this;
        }
        $painter = clone $this;
        $painter->catalog = new Catalog($locale);
        $painter->lang = $locale;

        return $painter;
    }

    /**
     * THE SCREEN THE PANEL OPENS ON — what this house is, what it can be asked for, what it cannot
     * do yet, and one next move derived from a measured absence.
     *
     * Every absence is reported as the fact it is, WITH ITS COST: an empty foundation is not «—», it
     * is a house with no subject to judge a request against. And when nothing is missing the screen
     * says so and stops — advice that is always available is advice worth nothing
     * (greenhouse decisions/0264).
     */
    private function house(StateSnapshot $state): string
    {
        $data = $state->data;
        $foundation = \is_array($data['foundation'] ?? null) ? $data['foundation'] : [];
        $installed = PanelHtml::rows($data['capabilities']['installed'] ?? null);
        $available = PanelHtml::rows($data['capabilities']['available'] ?? null);
        $source = (string) ($data['capabilities']['source'] ?? '');
        $principal = (string) ($state->meta['principal'] ?? '');
        $gate = (string) ($data['gate'] ?? '');
        $divergence = \is_array($data['divergence'] ?? null) ? $data['divergence'] : null;
        $heading = fn (string $key): string => '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('house.' . $key)) . '</h3>';
        [$says, $command] = $this->houseNextMove($foundation, $installed, $source);

        return implode("\n", array_filter([
            '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('house.heading')) . '</h2>',
            '<p class="admin-house__doctrine">' . Html::escape($this->catalog->tr('house.doctrine')) . '</p>',
            $heading('who'),
            $principal === ''
                ? PanelHtml::notice($this->catalog->tr('house.who.nobody', $gate), 'warning')
                : '<p class="admin-house__line">' . Html::escape($this->catalog->tr('house.who.signed', $principal))
                    . ' — ' . Html::escape($this->catalog->tr('house.who.gate', $gate)) . '</p>',
            $heading('founded'),
            $this->houseFoundation($foundation),
            $heading('divergence'),
            $this->houseDivergence($divergence, PanelHtml::rows($data['divergenceRows'] ?? null)),
            $heading('update'),
            $this->houseUpdate(\is_array($data['reconciliation'] ?? null) ? $data['reconciliation'] : null, $divergence !== null),
            $heading('can'),
            $this->houseCapabilities($installed, true),
            $heading('cannot'),
            $this->houseCapabilities($available, false),
            $source === '' ? '' : '<p class="admin-house__aside">' . Html::escape($this->catalog->tr('house.cannot.index', $source)) . '</p>',
            $heading('next'),
            PanelHtml::notice($says),
            $command === '' ? '' : '<p><code class="admin-house__command">' . Html::escape($command) . '</code></p>',
            $heading('standing'),
            $this->houseStanding($data),
        ]));
    }

    /** @param list<array<string, mixed>> $items */
    private function houseCapabilities(array $items, bool $installed): string
    {
        if ($installed && $items === []) {
            return PanelHtml::notice($this->catalog->tr('house.can.none'), 'danger');
        }
        $hint = $installed ? $this->catalog->tr('house.can.count', (string) \count($items))
            : $this->catalog->tr($items === [] ? 'house.cannot.none' : 'house.cannot.hint');

        return '<p class="admin-house__hint">' . Html::escape($hint) . '</p>'
            . ($items === [] ? '' : "\n" . '<ul class="admin-house__caps">'
                . implode('', array_map($installed ? $this->houseCapability(...) : $this->houseOffer(...), $items)) . '</ul>');
    }

    /**
     * Keep the installed versions beside the package count for reproducible reports (0269).
     *
     * @param array<string, mixed> $data
     */
    private function houseStanding(array $data): string
    {
        $root = (string) ($data['root'] ?? '');
        $standing = [
            $this->catalog->tr('house.standing.route', (string) ($data['route'] ?? '')),
            $this->catalog->tr('house.standing.surface', (string) ($data['routes'] ?? 0), (string) ($data['plugins'] ?? 0)),
            $this->catalog->tr('house.standing.packages', (string) ($data['packages']['count'] ?? 0)),
            $root === '' ? $this->catalog->tr('house.standing.rootless') : $this->catalog->tr('house.standing.root', $root),
        ];
        $rows = PanelHtml::rows($data['packages']['rows'] ?? null);

        return '<ul class="admin-house__standing"><li>' . implode('</li><li>', array_map(Html::escape(...), $standing)) . '</li></ul>'
            . ($rows === [] ? '' : "\n" . '<ul class="admin-house__packages">' . implode('', array_map(
                self::housePackage(...),
                $rows,
            )) . '</ul>');
    }

    /** @param array<string, mixed> $package */
    private static function housePackage(array $package): string
    {
        return '<li><code>' . Html::escape((string) ($package['name'] ?? '')) . '</code>'
            . '<span class="admin-house__version">' . Html::escape((string) ($package['version'] ?? '')) . '</span></li>';
    }

    /**
     * The update: the verb when nobody has pressed it, the answer when somebody has.
     *
     * 🚨 «NOBODY HAS ASKED» IS NOT «YOU ARE UP TO DATE». An empty reconciliation rendered for a house
     * that never checked would print the second while meaning the first — the reassuring one, again.
     * So the button stands alone until a check has run, and the table only exists afterwards.
     *
     * A house with no birth record gets no button at all: there is nothing to compare against, and the
     * divergence notice above already says why (greenhouse decisions/0294).
     *
     * @param array<string, mixed>|null $result A reconciliation snapshot with a release, summary and file rows
     */
    private function houseUpdate(?array $result, bool $comparable): string
    {
        if (!$comparable) {
            return PanelHtml::notice($this->catalog->tr('house.update.incomparable'));
        }

        $button = '<p><button type="button" class="mui-btn mui-btn--sm admin-fwcheck">'
            . Html::escape($this->catalog->tr('house.update.check')) . '</button>'
            . '<span class="admin-fwcheck-said" hidden></span></p>' . $this->frameworkScript('check');

        if (!\is_string($result['latest'] ?? null) || !\is_array($result['rows'] ?? null) || !\is_array($result['summary'] ?? null)) {
            return '<p class="admin-house__hint">' . Html::escape($this->catalog->tr('house.update.unasked')) . '</p>' . $button;
        }

        $summary = $result['summary'];
        $out = '<p class="admin-house__hint">' . Html::escape($this->catalog->tr(
            'house.update.found',
            $result['latest'],
            (string) ($summary['actionable'] ?? 0),
        )) . '</p>' . $button;

        // Settled and kept are counted, never listed: a person is looking for what needs a decision,
        // and rows that need none are the padding this panel keeps removing.
        $changes = array_filter(PanelHtml::rows($result['rows']), static fn (array $row): bool => !\in_array($row['status'] ?? null, ['settled', 'kept'], true));
        $rows = array_map(fn (array $row): string => $this->fileRow($row, 'update'), array_values($changes));
        if ($rows === []) {
            return $out . '<p class="admin-house__hint">' . Html::escape($this->catalog->tr('house.update.nothing')) . '</p>';
        }

        // THE APPLY BUTTON IS OFFERED ONLY WHERE THERE IS SOMETHING SAFE TO TAKE. `offered` and `added`
        // are the only two the operation will write; with none of them the act would refuse, and a
        // button whose only outcome is a refusal is the shape this panel keeps removing
        // (greenhouse decisions/0289, 0297).
        $takeable = \count(array_filter($changes, static fn (array $row): bool => \in_array($row['status'] ?? null, ['offered', 'added'], true)));
        $apply = $takeable === 0
            ? '<p class="admin-house__hint">' . Html::escape($this->catalog->tr('house.update.nothing_safe')) . '</p>'
            : '<p>' . Html::escape($this->catalog->tr('house.update.take', (string) $takeable)) . '</p>'
                . '<p><button type="button" class="mui-btn mui-btn--sm mui-btn--primary admin-fwapply">'
                . Html::escape($this->catalog->tr('house.update.apply')) . '</button>'
                . '<span class="admin-fwapply-said" hidden></span></p>'
                . $this->frameworkScript('apply');

        return $out . PanelHtml::table($this->catalog, ['col.file', 'col.state', 'col.what'], $rows) . $apply;
    }

    /**
     * The divergence: the counts first, then only the files that are not untouched.
     *
     * Untouched files are COUNTED and not listed. Fifteen rows saying «untouched» is the padding this
     * panel keeps removing; the two or three that diverged are what a person is looking for, and
     * burying them in identical rows is how a screen stops being read (greenhouse decisions/0250).
     *
     * @param array<string, mixed>|null  $summary A snapshot of the files relative to the founding release
     * @param list<array<string, mixed>> $rows
     */
    private function houseDivergence(?array $summary, array $rows): string
    {
        if (!\is_string($summary['born'] ?? null) || !isset($summary['customized'], $summary['deleted'], $summary['untouched'])) {
            return PanelHtml::notice($this->catalog->tr('house.divergence.unknown'));
        }

        $out = '<p class="admin-house__hint">' . Html::escape($this->catalog->tr(
            'house.divergence.count',
            $summary['born'],
            (string) $summary['customized'],
            (string) $summary['deleted'],
            (string) $summary['untouched'],
        )) . '</p>';

        $diverged = array_values(array_filter(
            $rows,
            static fn (array $row): bool => ($row['status'] ?? '') !== 'untouched',
        ));
        if ($diverged === []) {
            return $out . '<p class="admin-house__hint">' . Html::escape($this->catalog->tr('house.divergence.none')) . '</p>';
        }

        // `table()` takes RENDERED rows, not cells — one `<tr>` per entry. Building an array of cells
        // here type-checked as a list of arrays and would have silently `implode`d «Array» into the
        // markup; phpstan named it at the argument.
        return $out . PanelHtml::table($this->catalog, ['col.file', 'col.state'], array_map(
            fn (array $row): string => $this->fileRow($row, 'divergence'),
            $diverged,
        ));
    }

    /** @param array<string, mixed> $row */
    private function fileRow(array $row, string $comparison): string
    {
        $status = self::detail($row['status'] ?? null);
        $key = 'house.' . $comparison . '.' . $status;
        $warning = $status === ($comparison === 'update' ? 'conflicted' : 'deleted');

        return '<tr><td><code class="admin-house__path">' . Html::escape(self::detail($row['path'] ?? null)) . '</code></td>'
            . '<td><span class="mui-badge' . ($warning ? ' mui-badge--warning' : '') . '">'
            . Html::escape($this->catalog->tr($key)) . '</span></td>'
            . ($comparison === 'update' ? '<td class="admin-house__what">' . Html::escape($this->catalog->tr($key . '.what')) . '</td>' : '')
            . '</tr>';
    }

    /**
     * What this house was founded to do — or which of the two absences it is in.
     *
     * A missing file and a file of nulls are different facts and get different sentences: one says
     * nobody founded this app, the other says nobody told it what it is for. Rendering «—» for both
     * teaches nothing about which one you are looking at.
     *
     * @param array<string, mixed> $foundation
     */
    private function houseFoundation(array $foundation): string
    {
        if (($foundation['declared'] ?? false) !== true) {
            return PanelHtml::notice($this->catalog->tr('house.founded.absent'), 'warning');
        }
        $domain = \is_string($foundation['domain'] ?? null) ? (string) $foundation['domain'] : '';
        if ($domain === '') {
            return PanelHtml::notice($this->catalog->tr('house.founded.blank'), 'warning');
        }

        $lines = ['<p class="admin-house__domain">' . Html::escape($domain) . '</p>'];
        if (\is_string($foundation['objective'] ?? null)) {
            $lines[] = '<p class="admin-house__line">' . Html::escape($this->catalog->tr('house.founded.objective', (string) $foundation['objective'])) . '</p>';
        }
        $asides = [];
        $boundaries = (int) ($foundation['boundaries'] ?? 0);
        $asides[] = $boundaries === 0
            ? $this->catalog->tr('house.founded.no_boundaries')
            : $this->catalog->tr('house.founded.boundaries', (string) $boundaries);
        if (\is_string($foundation['founded_at'] ?? null)) {
            $asides[] = $this->catalog->tr('house.founded.since', (string) $foundation['founded_at']);
        }
        foreach (\is_array($foundation['authorities'] ?? null) ? $foundation['authorities'] : [] as $what => $who) {
            if (\is_string($what) && \is_string($who)) {
                $asides[] = $this->catalog->tr('house.founded.authority', str_replace('_', ' ', $what), $who);
            }
        }
        $lines[] = '<p class="admin-house__aside">' . implode(' · ', array_map(Html::escape(...), $asides)) . '</p>';

        return implode("\n", $lines);
    }

    /** One installed capability, led by what it lets somebody ASK FOR rather than by its vendor name. */
    private function houseCapability(mixed $capability): string
    {
        $row = \is_array($capability) ? $capability : [];
        $unlocks = PanelHtml::strings($row['unlocks'] ?? null);

        return '<li class="admin-house__cap"><div class="admin-house__cap-title">'
            . Html::escape((string) ($row['title'] ?? ($row['id'] ?? '')))
            . '</div><div class="admin-house__aside">'
            . ($unlocks === []
                ? Html::escape($this->catalog->tr('house.can.silent'))
                : Html::escape($this->catalog->tr('house.can.unlocks')) . ' ' . $this->codes($unlocks))
            . '</div></li>';
    }

    /** One capability on offer, with the exact signed command that installs it — never a button. */
    private function houseOffer(mixed $capability): string
    {
        $row = \is_array($capability) ? $capability : [];
        $command = \is_string($row['command'] ?? null) ? (string) $row['command'] : '';

        return '<li class="admin-house__cap"><div class="admin-house__cap-title">'
            . Html::escape((string) ($row['title'] ?? ($row['id'] ?? '')))
            . '</div>'
            . ($command === '' ? '' : '<div><code class="admin-house__command">' . Html::escape($command) . '</code></div>')
            . '</li>';
    }

    /**
     * ONE next move, derived from a measured absence in the order the absences bite.
     *
     * Founding first: everything that judges a request reads the domain, so a house without one
     * cannot hold an agent to anything. Then the index, because an offline floor makes the offer
     * list a guess. Then the agent, which is what the panel exists to prepare for. And when none of
     * those is missing the screen says it has nothing to tell you — because it does not.
     *
     * @param array<string, mixed>       $foundation
     * @param list<array<string, mixed>> $installed
     *
     * @return array{0: string, 1: string} what it says, and the command that does it — '' when there is none
     */
    private function houseNextMove(array $foundation, array $installed, string $source): array
    {
        if (($foundation['declared'] ?? false) !== true || !\is_string($foundation['domain'] ?? null)) {
            return [$this->catalog->tr('house.next.found'), HouseCli::reached($this->catalog->tr('house.next.found.command'))];
        }
        if (str_contains($source, 'offline floor')) {
            return [$this->catalog->tr('house.next.refresh'), HouseCli::cli() . 'capabilities:refresh'];
        }
        $ids = array_map(static fn (array $row): string => \is_string($row['id'] ?? null) ? $row['id'] : '', $installed);
        if (!\in_array('agent', $ids, true)) {
            return [$this->catalog->tr('house.next.agent'), HouseCli::cli() . 'capabilities:enable milpa/agent --sign'];
        }

        // AND NOTHING TO RUN. The equipped case carries no command on purpose: a screen that always
        // has one is a screen whose commands are noise.
        return [$this->catalog->tr('house.next.equipped'), ''];
    }

    /** The current request's identity and declared scopes; every operation still has its own judge. */
    private function identity(StateSnapshot $state): string
    {
        $principal = $state->data['principal'] ?? null;
        $scopes = $state->data['scopes'] ?? null;
        $out = '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('identity.heading')) . '</h2>';
        $out .= '<p>' . Html::escape($this->catalog->tr('identity.hint')) . '</p>';
        if (\is_string($principal) && $principal !== '') {
            $out .= '<p><span class="mui-badge">' . Html::escape($this->catalog->tr('identity.authenticated')) . '</span></p>';
            $out .= '<pre class="admin-snippet"><code>' . Html::escape($principal) . '</code></pre>';
            $out .= '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('identity.scopes')) . '</h3>';
            if ($scopes === null || $scopes === []) {
                $out .= PanelHtml::notice($this->catalog->tr($scopes === null ? 'identity.scopes.unknown' : 'identity.scopes.empty'));
            } else {
                $rows = [];
                foreach ($scopes as $scope) {
                    $rows[] = '<tr><td><code>' . Html::escape((string) $scope) . '</code></td></tr>';
                }
                $out .= PanelHtml::table($this->catalog, ['identity.scope'], $rows);
            }
            $out .= '<p>' . Html::escape($this->catalog->tr('identity.authorization')) . '</p>';
        } else {
            $out .= PanelHtml::notice($this->catalog->tr('identity.anonymous'));
        }

        $out .= '<p>' . Html::escape($this->catalog->tr('house.who.gate', (string) ($state->data['gate'] ?? ''))) . '</p>';
        $links = $state->data['ceremonies'] ?? [];
        $out .= '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('identity.passkeys')) . '</h3>';
        if ($links === []) {
            $out .= PanelHtml::notice($this->catalog->tr('identity.passkeys.unavailable'));
        } else {
            $out .= '<p>' . Html::escape(HouseCli::reached($this->catalog->tr('identity.registration'))) . '</p>';
            foreach ($links as $kind => $url) {
                $out .= '<p><a class="mui-btn mui-btn--ghost" href="' . Html::escape((string) $url) . '">'
                    . Html::escape($this->catalog->tr('identity.' . $kind)) . '</a></p>';
            }
        }

        return $out;
    }

    /**
     * The Settings section: the viewer's panel preferences (browser-local, `[data-pref]` controls the page's
     * delegated script stores and applies), then the read-only configuration table — key, value, source —
     * with the empty state's snippet when the app declared nothing (worded «entirely on defaults» only when
     * every source IS a default; under the default line, the instruction and the same key whole with the
     * passkey gate as the alternative), the
     * notice that names the passkey gate when that is the gate in effect, and the danger notice when the
     * declared gate cannot be carried: one that names each defective entry, or one that names what was
     * received when it was not a list at all.
     */
    private function settings(StateSnapshot $state): string
    {
        $data = $state->data;
        $declared = ($data['declared'] ?? false) === true;
        $malformed = ($data['malformed'] ?? false) === true;
        $gate = (string) ($data['gate'] ?? '');
        $unresolved = PanelHtml::strings($data['unresolved'] ?? null);
        $rows = PanelHtml::rows($data['rows'] ?? null);

        $out = ['<h2 class="mui-h2">' . Html::escape($this->catalog->tr('settings.heading')) . '</h2>'];
        $out[] = $this->preferences((string) ($data['locale'] ?? AdminSettings::DEFAULT_LOCALE));

        $out[] = '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('settings.config')) . '</h3>';
        $out[] = '<p class="admin-settings__hint">' . Html::escape($this->catalog->tr('settings.config.hint')) . '</p>';
        if (!$declared) {
            $out[] = PanelHtml::notice($this->catalog->tr(self::allDefault($rows) ? 'settings.empty' : 'settings.empty.partial'));
            $out[] = '<pre class="admin-snippet"><code>' . Html::escape((string) ($data['snippet'] ?? '')) . $this->passkeySnippet($data) . '</code></pre>';
        }
        if ($gate === AdminSettings::GATE_PASSKEY) {
            $out[] = PanelHtml::notice($this->catalog->tr('gate.passkey'));
        }
        if ($unresolved !== []) {
            $out[] = PanelHtml::notice(
                $malformed
                    ? $this->catalog->tr('settings.malformed', $this->catalog->join($unresolved))
                    : $this->catalog->tr('settings.unresolved', $this->catalog->join(array_map(static fn (string $name): string => '«' . $name . '»', $unresolved))),
                'danger',
            );
        }

        $cells = [];
        foreach ($rows as $row) {
            $cells[] = $this->settingRow($row, $unresolved, $gate);
        }
        $out[] = PanelHtml::table($this->catalog, ['col.key', 'col.value', 'col.source'], $cells);

        return implode("\n", $out);
    }

    /**
     * The snippet's alternative — the instruction, a comment in the catalog's language («replace the
     * middleware entry with»), then the code the source gives on its own line: the whole `admin` key with
     * the passkey gate, pasteable as-is, never a fragment inside a comment — or nothing when the state
     * carries no such line.
     *
     * @param array<string, mixed> $data
     */
    private function passkeySnippet(array $data): string
    {
        $line = $data['passkeySnippet'] ?? null;
        if (!\is_string($line) || $line === '') {
            return '';
        }

        return "\n// " . Html::escape($this->catalog->tr('settings.snippet.passkey')) . "\n" . Html::escape($line);
    }

    /**
     * True when every row's source is `default` — the wording «entirely on defaults» is earned, not assumed.
     *
     * @param list<array<mixed>> $rows
     */
    private static function allDefault(array $rows): bool
    {
        foreach ($rows as $row) {
            if (($row['source'] ?? AdminSettings::SOURCE_DEFAULT) !== AdminSettings::SOURCE_DEFAULT) {
                return false;
            }
        }

        return true;
    }

    /**
     * One configuration row. The secret's value is only where it came from, behind the mask glyph. A
     * declared middleware list with a defective entry wears the danger badge on the value; the one that
     * is app-runtime's passkey gate wears the `passkey` badge — the panel names it, that is all; a key the
     * panel rejected shows the EFFECTIVE value, what the app declared next to it, and the danger badge
     * on the source — never `default` for something the app did write.
     *
     * @param array<mixed> $row
     * @param list<string> $unresolved
     * @param string       $gate       the gate as the panel names it — `passkey` badges the middleware row
     */
    private function settingRow(array $row, array $unresolved, string $gate): string
    {
        $key = (string) ($row['key'] ?? '');
        $value = (string) ($row['value'] ?? '');
        $source = match ($row['source'] ?? '') {
            AdminSettings::SOURCE_CONFIG => AdminSettings::SOURCE_CONFIG,
            AdminSettings::SOURCE_REJECTED => AdminSettings::SOURCE_REJECTED,
            default => AdminSettings::SOURCE_DEFAULT,
        };
        $rejected = $source === AdminSettings::SOURCE_REJECTED;
        $declaredAs = \is_string($row['declared'] ?? null) ? $row['declared'] : null;
        $broken = $key === 'middleware' && $unresolved !== [] && !$rejected;
        $passkey = $key === 'middleware' && $gate === AdminSettings::GATE_PASSKEY && !$broken && !$rejected;

        $valueHtml = match ($key) {
            'secret' => '<span class="admin-settings__secret" aria-hidden="true">' . Html::escape($this->catalog->tr('settings.secret.mask')) . '</span>'
                . Html::escape($this->catalog->tr(self::secretKey($value))),
            default => '<code>' . Html::escape($value) . '</code>'
                . ($broken ? ' <span class="mui-badge mui-badge--danger">' . Html::escape($this->catalog->tr('settings.unresolved.badge')) . '</span>' : '')
                . ($passkey ? ' <span class="mui-badge mui-badge--success">' . Html::escape($this->catalog->tr('gate.kind.passkey')) . '</span>' : '')
                . ($rejected && $declaredAs !== null ? ' <span class="admin-settings__declared">' . Html::escape($this->catalog->tr('settings.declared_as', $declaredAs)) . '</span>' : ''),
        };
        $badge = match ($source) {
            AdminSettings::SOURCE_CONFIG => ' mui-badge--accent',
            AdminSettings::SOURCE_REJECTED => ' mui-badge--danger',
            default => '',
        };
        $sourceHtml = '<span class="mui-badge' . $badge . '">' . Html::escape($this->catalog->tr('settings.source.' . $source)) . '</span>';
        $rowClass = match (true) {
            $broken => ' class="admin-settings__row--unresolved"',
            $rejected => ' class="admin-settings__row--rejected"',
            default => '',
        };

        return '<tr' . $rowClass . '>'
            . '<td><code>' . Html::escape($key) . '</code></td>'
            . '<td>' . $valueHtml . '</td>'
            . '<td>' . $sourceHtml . '</td>'
            . '</tr>';
    }

    /** The catalog key for a secret's provenance token — never the secret, which never reaches this renderer. */
    private static function secretKey(string $source): string
    {
        return match ($source) {
            AdminSettings::SECRET_ADMIN => 'settings.secret.admin',
            AdminSettings::SECRET_LIVE => 'settings.secret.live',
            default => 'settings.secret.derived',
        };
    }

    /**
     * The «Panel preferences» panel (a `mui-card` with its header and body, {@see self::panelHeader()}):
     * theme and density (this browser only, applied in place) and the language override (sent as `?lang=`
     * with each request, stored only in this browser) — plain controls tagged `data-pref`, no state of
     * their own; the page's delegated script owns them.
     */
    private function preferences(string $serverLocale): string
    {
        $languages = ['server' => $this->catalog->tr('settings.lang.server', $serverLocale)];
        foreach (Catalog::locales() as $code) {
            $languages[$code] = $code;
        }

        return '<article class="mui-card admin-panel admin-settings__prefs">'
            . self::panelHeader(Html::escape($this->catalog->tr('settings.prefs')))
            . '<div class="mui-card__body admin-panel__body">'
            . '<p class="admin-settings__hint">' . Html::escape($this->catalog->tr('settings.prefs.hint')) . '</p>'
            . '<form class="admin-prefs" data-prefs="">'
            . $this->select('theme', 'settings.pref.theme', [
                'dark' => $this->catalog->tr('settings.theme.dark'),
                'light' => $this->catalog->tr('settings.theme.light'),
                'system' => $this->catalog->tr('settings.theme.system'),
            ])
            . $this->select('density', 'settings.pref.density', [
                'comfortable' => $this->catalog->tr('settings.density.comfortable'),
                'compact' => $this->catalog->tr('settings.density.compact'),
            ])
            . $this->select('lang', 'settings.pref.lang', $languages, $this->catalog->tr('settings.pref.lang.hint'))
            . '</form>'
            . '</div>'
            . '</article>';
    }

    /**
     * One preference: a `mui-field` — label, the select, the hint when there is one.
     *
     * @param array<string, string> $options value → label
     */
    private function select(string $pref, string $labelKey, array $options, string $hint = ''): string
    {
        $html = '<label class="mui-field admin-prefs__field" for="admin-pref-' . $pref . '"><span class="mui-field__label">' . Html::escape($this->catalog->tr($labelKey)) . '</span>'
            . '<select class="mui-input mui-input--sm" data-pref="' . $pref . '" id="admin-pref-' . $pref . '">';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . Html::escape($value) . '">' . Html::escape($label) . '</option>';
        }
        $html .= '</select>';
        if ($hint !== '') {
            $html .= '<small class="mui-field__hint">' . Html::escape($hint) . '</small>';
        }

        return $html . '</label>';
    }

    /**
     * The header of a panel — a `mui-card__header` carrying the title as the card's own `mui-card__title`
     * (`admin-panel__title` lets a badge or a probe sit beside it); the page's stylesheet separates it from
     * the `mui-card__body` that follows.
     *
     * @param string $titleHtml the title, already escaped — text, or text with its badge and note
     */
    private static function panelHeader(string $titleHtml): string
    {
        return '<header class="mui-card__header admin-panel__header"><h3 class="mui-card__title admin-panel__title">' . $titleHtml . '</h3></header>';
    }

    /**
     * Bind a framework script to this panel's endpoint and localized status messages.
     * Both scripts are emitted only beside a button the house can actually serve.
     *
     * @param 'check'|'apply' $action
     */
    private function frameworkScript(string $action): string
    {
        [$script, $labels] = match ($action) {
            'check' => [self::FRAMEWORK_CHECKER, ['{WORKING}' => 'working', '{FAILED}' => 'failed', '{UNREACHABLE}' => 'unreachable']],
            'apply' => [self::FRAMEWORK_APPLIER, ['{WORKING}' => 'applying', '{REFUSED}' => 'refused', '{DONE}' => 'applied']],
            default => throw new \InvalidArgumentException('Unknown framework action.'),
        };

        return strtr($script, ['{ENDPOINT}' => Html::escape($this->settings->route . '/framework/' . $action)]
            + array_map(fn (string $key): string => Html::escape($this->catalog->tr('house.update.' . $key)), $labels));
    }

    /**
     * The apply button's script — emitted only where the button is.
     *
     * It runs the framework's two-step confirm, the same ceremony the capability enabler runs: the first
     * POST answers `428` with a token and the second carries it in a header. The token travels as a
     * HEADER because that is where the operation's ceremony reads it — sent in the body it looks like a
     * first call and answers 428 forever (greenhouse decisions/0289).
     */
    private const string FRAMEWORK_APPLIER = <<<'HTML'
        <script>
        (() => {
          if (window.__milpaFrameworkApply) { return; }
          window.__milpaFrameworkApply = true;
          document.addEventListener('click', async (event) => {
            const button = event.target.closest('.admin-fwapply');
            if (!button) { return; }
            const said = button.parentElement.querySelector('.admin-fwapply-said');
            const say = (text) => { if (said) { said.textContent = ' ' + text; said.hidden = false; } };
            button.disabled = true;
            say('{WORKING}');
            const post = (token) => fetch('{ENDPOINT}', {
              method: 'POST',
              headers: token
                ? { 'Content-Type': 'application/json', 'Accept': 'application/json', 'Confirm-Token': token }
                : { 'Content-Type': 'application/json', 'Accept': 'application/json' },
              body: '{}',
            });
            try {
              let response = await post(null);
              let answer = await response.json();
              if (answer && answer.confirm_token) {
                response = await post(answer.confirm_token);
                answer = await response.json();
              }
              if (answer && answer.applied && answer.applied.length) { say('{DONE}'); setTimeout(() => location.reload(), 900); return; }
              say((answer && (answer.refused || answer.error)) || '{REFUSED}');
            } catch (failure) {
              say('{REFUSED}');
            }
            button.disabled = false;
          });
        })();
        </script>
        HTML;

    /**
     * Asks, then reloads — because the ANSWER is server-rendered.
     *
     * It could paint the table itself from the JSON, and that would be a second renderer for one fact:
     * the reconciliation is computed in PHP from two caches, and a reload shows exactly what any later
     * visit would show. The only thing this script owns is «I am asking» and «I could not».
     */
    private const string FRAMEWORK_CHECKER = <<<'HTML'
        <script>
        (() => {
          if (window.__milpaFrameworkCheck) { return; }
          window.__milpaFrameworkCheck = true;
          document.addEventListener('click', async (event) => {
            const button = event.target.closest('.admin-fwcheck');
            if (!button) { return; }
            const said = button.parentElement.querySelector('.admin-fwcheck-said');
            const say = (text) => { if (said) { said.textContent = ' ' + text; said.hidden = false; } };
            button.disabled = true;
            say('{WORKING}');
            try {
              const response = await fetch('{ENDPOINT}', { method: 'POST', headers: { 'Accept': 'application/json' } });
              const answer = await response.json();
              if (answer && answer.ok) { location.reload(); return; }
              say(answer && answer.error === 'registry_unreachable' ? '{UNREACHABLE}' : '{FAILED}');
            } catch (failure) {
              say('{UNREACHABLE}');
            }
            button.disabled = false;
          });
        })();
        </script>
        HTML;

    private function routes(StateSnapshot $state): string
    {
        $data = $state->data;
        $rows = \is_array($data['routes'] ?? null) ? $data['routes'] : [];
        $out = ['<h2 class="mui-h2">' . Html::escape($this->catalog->tr('routes.heading')) . '</h2>'];

        if (($data['kernel'] ?? false) !== true) {
            $out[] = PanelHtml::notice($this->catalog->tr('routes.no_kernel'));
        }

        if ($rows === []) {
            $out[] = PanelHtml::notice($this->catalog->tr('routes.empty'));

            return implode("\n", $out);
        }

        $cells = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $middleware = \is_array($row['middleware'] ?? null) ? array_map('strval', $row['middleware']) : [];
            $cells[] = '<tr>'
                . '<td><code>' . Html::escape((string) ($row['method'] ?? '')) . '</code></td>'
                . '<td><code>' . Html::escape((string) ($row['path'] ?? '')) . '</code></td>'
                . '<td>' . Html::escape((string) ($row['name'] ?? '')) . '</td>'
                . '<td><code>' . Html::escape((string) ($row['handler'] ?? '')) . '</code></td>'
                . '<td>' . ($middleware === [] ? Html::escape($this->catalog->tr('none')) : '<code>' . Html::escape(implode(', ', $middleware)) . '</code>') . '</td>'
                . '<td>' . Html::escape((string) ($row['plugin'] ?? '')) . '</td>'
                . '</tr>';
        }
        $out[] = PanelHtml::table($this->catalog, ['col.method', 'col.path', 'col.route', 'col.handler', 'col.middleware', 'col.plugin'], $cells);

        return implode("\n", $out);
    }

    private function stack(StateSnapshot $state): string
    {
        $data = $state->data;
        $rows = \is_array($data['services'] ?? null) ? $data['services'] : [];
        $out = ['<h2 class="mui-h2">' . Html::escape($this->catalog->tr('stack.heading')) . '</h2>'];
        $out[] = '<p class="admin-stack__actions"><a class="mui-btn mui-btn--ghost" href="' . Html::escape($this->settings->composeUrl()) . '">'
            . Html::escape($this->catalog->tr('stack.download')) . '</a></p>';

        if (($data['kernel'] ?? false) !== true) {
            $out[] = PanelHtml::notice($this->catalog->tr('stack.no_kernel'));
        }

        if ($rows === []) {
            $out[] = PanelHtml::notice($this->catalog->tr('stack.empty'));

            return implode("\n", $out);
        }

        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $out[] = $this->service($row);
        }

        return implode("\n", $out);
    }

    /**
     * One service panel: the header with the name, the state badge and the probe; the body with the
     * declaration, the env table, the compose fragment — and, when another plugin declared the same name,
     * a danger badge and a notice naming the others.
     *
     * @param array<mixed> $row
     */
    private function service(array $row): string
    {
        $state = (string) ($row['state'] ?? 'unknown');
        $badge = match ($state) {
            'up' => 'mui-badge mui-badge--success',
            'down' => 'mui-badge mui-badge--warning',
            StackReader::CONFLICT, StackReader::OCCUPIED => 'mui-badge mui-badge--danger',
            default => 'mui-badge',
        };
        $stateKey = $badge === 'mui-badge' ? 'stack.state.unknown' : 'stack.state.' . $state;
        $probe = \is_int($row['probePort'] ?? null)
            ? $this->catalog->tr('stack.probe', (string) ($row['probeHost'] ?? ''), (string) $row['probePort'])
            : $this->catalog->tr('stack.no_probe');
        $summary = (string) ($row['summary'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $env = PanelHtml::rows($row['env'] ?? null);

        return implode("\n", array_filter([
            '<article class="mui-card admin-panel admin-stack__service">',
            self::panelHeader(Html::escape($name)
                . ' <span class="' . $badge . '">' . Html::escape($this->catalog->tr($stateKey)) . '</span>'
                . ' <small class="admin-stack__probe">' . Html::escape($probe) . '</small>'),
            '<div class="mui-card__body admin-panel__body">',
            $this->serviceNotice($state, $name, $row),
            $summary === '' ? '' : '<p class="admin-stack__summary">' . Html::escape($summary) . '</p>',
            $state !== 'down' ? '' : '<p class="admin-stack__bring-up">' . Html::escape($this->catalog->tr('stack.bring_up'))
                . ' <kbd class="mui-kbd">' . Html::escape('docker compose up -d ' . $name) . '</kbd></p>',
            '<dl class="admin-stack__facts">'
                . '<dt>' . Html::escape($this->catalog->tr('col.image')) . '</dt><dd><code>' . Html::escape((string) ($row['image'] ?? '')) . '</code></dd>'
                . implode('', array_map(fn (string $key): string => '<dt>' . Html::escape($this->catalog->tr('col.' . $key))
                    . '</dt><dd>' . $this->codes($row[$key] ?? null) . '</dd>', ['ports', 'volumes', 'command']))
                . '</dl>',
            '<h4 class="mui-h4">' . Html::escape($this->catalog->tr('col.env')) . '</h4>',
            $env === [] ? PanelHtml::notice($this->catalog->tr('none'))
                : PanelHtml::table($this->catalog, ['col.name', 'col.source', 'col.value'], array_map($this->envRow(...), $env)),
            '<p class="admin-stack__declared">' . Html::escape($this->catalog->tr('stack.declared_by', (string) ($row['plugin'] ?? ''))) . '</p>',
            '<h4 class="mui-h4">' . Html::escape($this->catalog->tr('stack.compose')) . '</h4>',
            '<pre class="admin-compose"><code>' . Html::escape((string) ($row['compose'] ?? '')) . '</code></pre>',
            '</div></article>',
        ]));
    }

    /** @param array<mixed> $row */
    private function serviceNotice(string $state, string $name, array $row): string
    {
        return match ($state) {
            StackReader::CONFLICT => PanelHtml::notice($this->catalog->tr(
                'stack.conflict',
                $name,
                $this->catalog->join(PanelHtml::strings($row['conflictsWith'] ?? null)),
            ), 'danger'),
            StackReader::OCCUPIED => PanelHtml::notice($this->catalog->tr(
                'stack.occupied',
                (string) ($row['probePort'] ?? ''),
                $name,
                \is_int($row['answered'] ?? null) ? 'HTTP ' . $row['answered'] : $this->catalog->tr('stack.no_http'),
            ), 'danger'),
            default => '',
        };
    }

    /**
     * @param array<mixed> $var
     */
    private function envRow(array $var): string
    {
        $source = (string) ($var['source'] ?? ResolvedEnv::UNSET);
        $configKey = $var['configKey'] ?? null;
        $sourceKey = \in_array($source, [ResolvedEnv::LITERAL, ResolvedEnv::CONFIG, ResolvedEnv::SECRET], true)
            ? 'stack.source.' . $source
            : 'stack.source.unset';
        $sourceHtml = Html::escape($this->catalog->tr($sourceKey))
            . (\is_string($configKey) && $configKey !== '' ? ' <code>' . Html::escape($configKey) . '</code>' : '');
        $valueHtml = match ($source) {
            ResolvedEnv::SECRET => '<span class="admin-stack__secret">' . Html::escape($this->catalog->tr('stack.secret')) . '</span>',
            ResolvedEnv::UNSET => '<em>' . Html::escape($this->catalog->tr('stack.unset')) . '</em>',
            default => '<code>' . Html::escape((string) ($var['display'] ?? '')) . '</code>',
        };

        return '<tr>'
            . '<td><code>' . Html::escape((string) ($var['name'] ?? '')) . '</code></td>'
            . '<td>' . $sourceHtml . '</td>'
            . '<td>' . $valueHtml . '</td>'
            . '</tr>';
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
    private function devtools(StateSnapshot $state): string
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
        $todo = self::detail($item['todo'] ?? null);
        $detail = self::detail($item['detail'] ?? null);

        return '<tr><td>' . $this->time($item['when'] ?? null) . '</td>'
            . '<td>' . $this->sessionLink((string) ($item['session'] ?? '')) . '</td>'
            . '<td><code>' . Html::escape((string) ($item['kind'] ?? '')) . '</code></td>'
            . '<td><code>' . Html::escape((string) ($item['reference'] ?? '')) . '</code>'
            . ($todo === '' ? '' : ' <small>' . Html::escape($this->catalog->tr('devtools.evidence.todo', $todo)) . '</small>')
            . ($detail === '' ? '' : ' <small>' . Html::escape($detail) . '</small>') . '</td></tr>';
    }

    private static function detail(mixed $value): string
    {
        return \is_string($value) ? $value : '';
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
        $events = PanelHtml::rows($data['events'] ?? null);
        if ($events === []) {
            $out[] = PanelHtml::notice($this->catalog->tr('devtools.timeline.empty'));

            return implode("\n", $out);
        }

        $cells = [];
        foreach ($events as $event) {
            $cells[] = '<tr>'
                . '<td>' . $this->time($event['when'] ?? null) . '</td>'
                . '<td>' . $this->eventLabel((string) ($event['kind'] ?? '')) . $this->flags($event['flags'] ?? null) . '</td>'
                . '<td>' . Html::escape((string) ($event['detail'] ?? '')) . '</td>'
                . '</tr>';
        }
        $out[] = PanelHtml::table($this->catalog, ['col.time', 'col.event', 'col.detail'], $cells);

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
            . $fact($this->catalog->tr('devtools.started'), $this->time($session['startedAt'] ?? null))
            . $fact($this->catalog->tr('devtools.last'), $this->time($session['lastAt'] ?? null));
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

    /** A timeline event's label — the catalog's when it knows the kind, the kind itself otherwise. */
    private function eventLabel(string $kind): string
    {
        $key = 'devtools.event.' . $kind;

        return Html::escape($this->catalog->has($key) ? $this->catalog->tr($key) : $kind);
    }

    /** The flags of a timeline event as badges: `failed` and `unverified` red, `mutating` amber, `verified` green, anything else plain. */
    private function flags(mixed $flags): string
    {
        $html = '';
        foreach (\is_array($flags) ? array_filter($flags, 'is_string') : [] as $flag) {
            $class = match ($flag) {
                'failed', 'unverified' => ' mui-badge--danger',
                'mutating' => ' mui-badge--warning',
                'verified' => ' mui-badge--success',
                default => '',
            };
            $key = 'devtools.flag.' . $flag;
            $html .= ' <span class="mui-badge' . $class . '">' . Html::escape($this->catalog->has($key) ? $this->catalog->tr($key) : $flag) . '</span>';
        }

        return $html;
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

    /** An instant as `<time>`, or the none glyph for a record that predates the field. */
    private function time(mixed $when): string
    {
        if (!\is_string($when) || $when === '') {
            return Html::escape($this->catalog->tr('none'));
        }

        return '<time datetime="' . Html::escape($when) . '">' . Html::escape($when) . '</time>';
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

    /** A list of strings as `<code>` chips, or the none glyph. */
    private function codes(mixed $items): string
    {
        $items = PanelHtml::strings($items);
        if ($items === []) {
            return Html::escape($this->catalog->tr('none'));
        }

        return implode(' ', array_map(static fn (string $item): string => '<code>' . Html::escape($item) . '</code>', $items));
    }

    private function envelope(StateSnapshot $state): string
    {
        return '<script type="application/milpa+xhtml" data-milpa-state="' . Html::escape($state->componentId) . '">'
            . $this->codec->encodeState($state)
            . '</script>';
    }
}
