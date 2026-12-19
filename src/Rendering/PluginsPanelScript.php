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

/**
 * Progressive interactions for the capability table. Delegated listeners
 * survive section renders, and each event stays within its own panel.
 *
 * @internal
 */
final class PluginsPanelScript
{
    /** Filter only rows delivered by the server. Submit the form to query the full catalogue. */
    public static function filters(): string
    {
        return <<<'HTML'
            <script>
            (() => {
              if (window.__milpaAdminFilters) return;
              window.__milpaAdminFilters = true;
              document.addEventListener('input', event => {
                const form = event.target.closest('[data-marketplace] [data-filters]');
                if (!form) return;
                const panel = form.closest('[data-marketplace]');
                const {q, kind, unlocks, status} = form.elements;
                const query = q.value.trim().toLowerCase();
                let total = 0;
                for (const group of panel.querySelectorAll('tbody[data-state]')) {
                  let visible = 0;
                  for (const row of group.querySelectorAll('tr[data-capability]')) {
                    const data = row.dataset;
                    row.hidden = (kind.value !== '' && kind.value !== data.kind)
                      || (status.value !== '' && status.value !== data.status)
                      || (unlocks.value !== '' && !JSON.parse(data.unlocks).includes(unlocks.value))
                      || !data.search.toLowerCase().includes(query);
                    if (!row.hidden) visible++;
                  }
                  group.querySelector('.admin-capabilities__count').textContent = String(visible);
                  total += visible;
                }
                panel.querySelector('[data-empty]').hidden = total !== 0;
              });
            })();
            </script>
            HTML;
    }

    /**
     * The panel posts to its own governed route (decisions/0248). Only an
     * explicit challenge can open the dialog. The first POST and the single
     * confirmed retry have identical bodies. The one-use token stays in the
     * handler until submitted as a header or discarded on cancellation.
     */
    public static function enabler(): string
    {
        return self::CAPABILITY_ENABLER;
    }

    private const string CAPABILITY_ENABLER = <<<'HTML'
            <script>
            (() => {
              if (window.__milpaAdminEnable) return;
              window.__milpaAdminEnable = true;
              const pending = new WeakSet();
              const ask = (dialog, capability, command) => new Promise(resolve => {
                dialog.querySelector('[data-package]').textContent = capability;
                const code = dialog.querySelector('[data-command]');
                code.textContent = command;
                code.hidden = !command;
                dialog.returnValue = '';
                dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), {once: true});
                dialog.showModal();
              });
              document.addEventListener('click', async event => {
                const button = event.target.closest('[data-marketplace] button.admin-enable');
                if (!button || button.disabled) return;
                const dialog = button.closest('[data-marketplace]').querySelector('dialog');
                if (!dialog || pending.has(dialog)) return;
                const {capability, command = ''} = button.dataset;
                const labels = dialog.dataset;
                const said = button.nextElementSibling;
                const say = message => {
                  said.hidden = false;
                  said.textContent = message;
                };
                const body = JSON.stringify({capability});
                const post = token => fetch(labels.endpoint, {
                  method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error', cache: 'no-store',
                  headers: {
                    'Content-Type': 'application/json', 'Accept': 'application/json',
                    ...(token ? {'Confirm-Token': token} : {}),
                  },
                  body,
                });
                let installed = false;
                pending.add(dialog);
                button.disabled = true;
                try {
                  if (!dialog.showModal) return say(labels.missing);
                  const first = await post();
                  if (first.status === 404 || first.status === 501) return say(labels.missing);
                  if (first.status !== 428) return say(first.ok ? labels.failed : labels.refused);
                  const answer = await first.json();
                  if (answer.requires_confirmation !== true || answer.error
                      || typeof answer.confirm_token !== 'string' || !answer.confirm_token.trim()) {
                    return say(labels.refused);
                  }
                  if (!button.isConnected || !await ask(dialog, capability, command)) return say(labels.cancelled);
                  if (!button.isConnected) return;
                  say(labels.working);
                  const second = await post(answer.confirm_token);
                  if (second.status === 428) return say(labels.expired);
                  if (!second.ok) return say(labels.refused);
                  const result = await second.json();
                  installed = result.ok === true;
                  say(installed ? labels.success : labels.failed);
                } catch {
                  say(labels.failed);
                } finally {
                  pending.delete(dialog);
                  button.disabled = installed;
                  if (!installed && button.isConnected) button.focus();
                }
              });
            })();
            </script>
            HTML;
}
