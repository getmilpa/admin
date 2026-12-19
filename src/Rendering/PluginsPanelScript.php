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

use Milpa\Live\Support\Html;

/**
 * Browser interaction with the panel's own governed endpoint.
 *
 * @internal
 */
final class PluginsPanelScript
{
    /**
     * The client half of the panel's first MUTATING act, and it is small on purpose.
     *
     * It does not run the capability install — `capabilities:enable` does, over its own governed surface. What
     * this does is present the ceremony that operation already demands: the first POST answers `428` with a
     * confirmation token, and only a second POST carrying that token proceeds. A human sees what they are about
     * to authorise and says yes; the panel never decides on their behalf.
     *
     * Delegated from the document, so it survives a section re-render without rebinding. Inline and dependency-
     * free: this package ships no JavaScript bundle, and one button is not a reason to start.
     *
     * The endpoint is the PANEL'S, mounted beside the panel's page and carrying the panel's middleware. It used
     * to be the app's global operations surface, which a fresh app does not expose — so the button answered 404
     * in precisely the house it exists for (greenhouse decisions/0248). A 404 now means this app has no
     * `capabilities:enable` at all, and the honest thing to say is the command already printed beside the
     * button — not a retry.
     */
    public static function enabler(string $route): string
    {
        // THE PANEL'S OWN ROUTE, not the app's global operations surface. Reaching
        // `capabilities:enable` there requires the app to name it in `config/http.php`, and a fresh
        // app names nothing — so this button answered 404 in exactly the house it was built for
        // (greenhouse decisions/0248). The panel mounts what its button needs, behind its own gate.
        return str_replace('{ENDPOINT}', Html::escape($route . '/capabilities/enable'), self::CAPABILITY_ENABLER);
    }

    private const string CAPABILITY_ENABLER = <<<'HTML'
        <script>
        (() => {
          if (window.__milpaAdminEnable) { return; }
          window.__milpaAdminEnable = true;
          // THE TOKEN TRAVELS AS A HEADER, which is where the operation's ceremony reads it. It was
          // sent in the body here, so the second POST looked like a first one and answered 428 with a
          // fresh token — forever. Nobody could see it: the endpoint 404'd before this step was ever
          // reached (greenhouse decisions/0248).
          const post = (body, token) => fetch('{ENDPOINT}', {
            method: 'POST',
            headers: Object.assign(
              { 'Content-Type': 'application/json', 'Accept': 'application/json' },
              token ? { 'Confirm-Token': token } : {},
            ),
            credentials: 'same-origin',
            body: JSON.stringify(body),
          });
          document.addEventListener('click', async (event) => {
            const button = event.target.closest('.admin-enable');
            if (!button) { return; }
            const capability = button.dataset.capability;
            const said = button.nextElementSibling;
            const say = (text) => { if (said) { said.textContent = ' ' + text; said.hidden = false; } };
            button.disabled = true;
            try {
              const asked = await post({ capability });
              if (asked.status === 404) { say('this app has no installer — use the command shown'); button.disabled = false; return; }
              const answer = await asked.json();
              if (answer.requires_confirmation && answer.confirm_token) {
                if (!window.confirm('Install ' + capability + '? It downloads code that will run inside this app.')) {
                  say('cancelled'); button.disabled = false; return;
                }
                const done = await post({ capability }, answer.confirm_token);
                const result = await done.json();
                say(done.ok && (result.ok ?? true) ? 'installed — reload to see it' : (result.error || 'refused'));
                return;
              }
              say(asked.ok ? 'installed — reload to see it' : (answer.error || 'refused'));
            } catch (failure) {
              say('could not reach the operation');
              button.disabled = false;
            }
          });
        })();
        </script>
        HTML;
}
