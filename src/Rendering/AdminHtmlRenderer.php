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
use Milpa\Admin\HouseCli;
use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Contracts\Component\ComponentDefinitionInterface;
use Milpa\Live\Contracts\Rendering\ComponentRendererInterface;
use Milpa\Live\Contracts\Transport\StateTransferCodecInterface;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\RenderResult;
use Milpa\Live\ValueObjects\RenderTarget;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Mount the panel's components, select the request locale and wrap each section in its signed
 * state envelope. The landing page lives here and each other section has its own renderer.
 *
 * Every string a human reads comes from the {@see Catalog} — the one the request's component context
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
            IdentityComponent::NAME => (new IdentityPanelRenderer($painter->catalog))->render($state),
            PluginsComponent::NAME => (new PluginsPanelRenderer($painter->catalog, $painter->settings))->render($state),
            RoutesComponent::NAME => (new RoutesPanelRenderer($painter->catalog))->render($state),
            SettingsComponent::NAME => (new SettingsPanelRenderer($painter->catalog))->render($state),
            StackComponent::NAME => (new StackPanelRenderer($painter->catalog, $painter->settings))->render($state),
            DevToolsComponent::NAME => (new DevToolsPanelRenderer($painter->catalog, $painter->settings, $painter->lang))->render($state),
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
        $status = PanelHtml::detail($row['status'] ?? null);
        $key = 'house.' . $comparison . '.' . $status;
        $warning = $status === ($comparison === 'update' ? 'conflicted' : 'deleted');

        return '<tr><td><code class="admin-house__path">' . Html::escape(PanelHtml::detail($row['path'] ?? null)) . '</code></td>'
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
                : Html::escape($this->catalog->tr('house.can.unlocks')) . ' ' . PanelHtml::codes($this->catalog, $unlocks))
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
            return [HouseCli::reached($this->catalog->tr('house.next.refresh')), HouseCli::cli() . 'capabilities:refresh --sign'];
        }
        $ids = array_map(static fn (array $row): string => \is_string($row['id'] ?? null) ? $row['id'] : '', $installed);
        if (!\in_array('agent', $ids, true)) {
            return [HouseCli::reached($this->catalog->tr('house.next.agent')), HouseCli::cli() . 'capabilities:enable milpa/agent --sign'];
        }

        // AND NOTHING TO RUN. The equipped case carries no command on purpose: a screen that always
        // has one is a screen whose commands are noise.
        return [$this->catalog->tr('house.next.equipped'), ''];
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

    private function envelope(StateSnapshot $state): string
    {
        return '<script type="application/milpa+xhtml" data-milpa-state="' . Html::escape($state->componentId) . '">'
            . $this->codec->encodeState($state)
            . '</script>';
    }
}
