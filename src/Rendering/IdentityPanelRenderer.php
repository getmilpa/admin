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

use Milpa\Admin\HouseCli;
use Milpa\Admin\I18n\Catalog;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\StateSnapshot;

/**
 * Render the current principal, scope declarations and available ceremonies.
 *
 * @internal
 */
final readonly class IdentityPanelRenderer
{
    public function __construct(private Catalog $catalog)
    {
    }

    /** The current request's identity and declared scopes; every operation still has its own judge. */
    public function render(StateSnapshot $state): string
    {
        $principal = $state->data['principal'] ?? null;
        $links = $state->data['ceremonies'] ?? [];

        return '<h2 class="mui-h2">' . Html::escape($this->catalog->tr('identity.heading')) . '</h2>'
            . '<p>' . Html::escape($this->catalog->tr('identity.hint')) . '</p>'
            . (\is_string($principal) && $principal !== ''
                ? $this->identityScopes($principal, $state->data['scopes'] ?? null)
                : PanelHtml::notice($this->catalog->tr('identity.anonymous')))
            . '<p>' . Html::escape($this->catalog->tr('house.who.gate', (string) ($state->data['gate'] ?? ''))) . '</p>'
            . '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('identity.passkeys')) . '</h3>'
            . ($links === [] ? PanelHtml::notice($this->catalog->tr('identity.passkeys.unavailable'))
                : '<p>' . Html::escape(HouseCli::reached($this->catalog->tr('identity.registration'))) . '</p>'
                    . implode('', array_map(
                        fn (int|string $kind, mixed $url): string => '<p><a class="mui-btn mui-btn--ghost" href="' . Html::escape((string) $url) . '">'
                            . Html::escape($this->catalog->tr('identity.' . $kind)) . '</a></p>',
                        array_keys($links),
                        $links,
                    )));
    }

    /** @param array<mixed>|null $scopes */
    private function identityScopes(string $principal, ?array $scopes): string
    {
        return '<p><span class="mui-badge">' . Html::escape($this->catalog->tr('identity.authenticated')) . '</span></p>'
            . '<pre class="admin-snippet"><code>' . Html::escape($principal) . '</code></pre>'
            . '<h3 class="mui-h3">' . Html::escape($this->catalog->tr('identity.scopes')) . '</h3>'
            . ($scopes === null || $scopes === []
                ? PanelHtml::notice($this->catalog->tr($scopes === null ? 'identity.scopes.unknown' : 'identity.scopes.empty'))
                : PanelHtml::table($this->catalog, ['identity.scope'], array_map(
                    static fn (mixed $scope): string => '<tr><td><code>' . Html::escape((string) $scope) . '</code></td></tr>',
                    array_values($scopes),
                )))
            . '<p>' . Html::escape($this->catalog->tr('identity.authorization')) . '</p>';
    }
}
