/*
 * Runs before the shell is parsed: the stored theme lands on `<html>` so the first paint is already the
 * viewer's. `system` resolves through `prefers-color-scheme`, because the tokens require `<html>` to always
 * carry `dark` or `light`. Never `defer` it. Its own tag says which storage key to read.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 * @license Apache-2.0
 */
(function () {
  try {
    var prefs = JSON.parse(localStorage.getItem(document.currentScript.getAttribute('data-key')) || '{}');
    var theme = prefs && prefs.theme;
    if (theme === 'system') {
      theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
    }
    if (theme === 'dark' || theme === 'light') { document.documentElement.setAttribute('data-theme', theme); }
  } catch (e) { /* storage may be unavailable: the server stamped a theme already */ }
})();
