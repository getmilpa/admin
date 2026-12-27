/*
 * The panel's buttons: check and apply a framework update, filter the capability table, install a capability.
 *
 * Every page loads it once. The listeners are delegated on the document, so they survive a section that is
 * rendered again, and every endpoint and word comes from a `data-*` attribute the server wrote, localized.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 * @license Apache-2.0
 */
(() => {
  // A framework button carries its endpoint and its words; its neighbour is where they are said.
  const act = (selector, run) => document.addEventListener('click', async event => {
    const button = event.target.closest(selector);
    if (!button) return;
    const words = button.dataset;
    const said = button.nextElementSibling;
    const say = message => {
      said.textContent = ' ' + message;
      said.hidden = false;
    };
    button.disabled = true;
    say(words.working);
    if (!await run(words, say)) button.disabled = false;
  });

  // Asks, then reloads — because the ANSWER is server-rendered. Painting the table here from the JSON would be
  // a second renderer for one fact: the reconciliation is computed in PHP from two caches, and a reload shows
  // exactly what any later visit would show. This only owns «I am asking» and «I could not».
  act('.admin-fwcheck', async (words, say) => {
    try {
      const response = await fetch(words.endpoint, {method: 'POST', headers: {'Accept': 'application/json'}});
      const answer = await response.json();
      if (answer && answer.ok) {
        location.reload();
        return true;
      }
      say(answer && answer.error === 'registry_unreachable' ? words.unreachable : words.failed);
    } catch {
      say(words.unreachable);
    }
    return false;
  });

  // The framework's two-step confirm, the same ceremony the capability enabler runs: the first POST answers
  // `428` with a token and the second carries it in a header. The token travels as a HEADER because that is
  // where the operation's ceremony reads it — sent in the body it looks like a first call and answers 428
  // forever (greenhouse decisions/0289).
  act('.admin-fwapply', async (words, say) => {
    const post = async token => (await fetch(words.endpoint, {
      method: 'POST',
      headers: {'Content-Type': 'application/json', 'Accept': 'application/json', ...(token ? {'Confirm-Token': token} : {})},
      body: '{}',
    })).json();
    try {
      let answer = await post();
      if (answer && answer.confirm_token) answer = await post(answer.confirm_token);
      if (answer && answer.applied && answer.applied.length) {
        say(words.done);
        setTimeout(() => location.reload(), 900);
        return true;
      }
      say((answer && (answer.refused || answer.error)) || words.refused);
    } catch {
      say(words.refused);
    }
    return false;
  });
})();

// Filter only rows delivered by the server. Submit the form to query the full catalogue.
(() => {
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

// The panel posts to its own governed route (decisions/0248). Only an explicit challenge can open the dialog.
// The first POST and the single confirmed retry have identical bodies. The one-use token stays in the handler
// until submitted as a header or discarded on cancellation.
(() => {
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
