/*
 * One delegated `change` listener over `[data-pref]` controls: store, then apply. Theme and density apply in
 * place; the language override navigates with `?lang=` (the server renders the locale) and stays sticky —
 * every anchor under the shell root whose `href` starts with the panel's route carries it (section links, the
 * brand, the compose file), and a page that arrived without it is sent back with it. A brand anchor painted as
 * `#` (the `dashboard-sidebar` primitive's, should a subscriber compose with it — the panel's own sidebar links
 * the brand to the route) is pointed at the panel's root first, so it is a panel link like the others.
 *
 * Its own tag says the storage key (`data-key`) and the panel's route (`data-root`). `currentScript` is null when
 * something else on the page loads the file, so the tag is also found by its name; without one there is nothing to store by.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 * @license Apache-2.0
 */
(function () {
  var tag = document.currentScript || document.querySelector('script[data-admin-prefs="delegated"]');
  if (!tag) { return; }
  var KEY = tag.getAttribute('data-key');
  var ROOT = tag.getAttribute('data-root');

  function read() {
    try {
      var stored = JSON.parse(localStorage.getItem(KEY) || '{}');
      return stored && typeof stored === 'object' ? stored : {};
    } catch (e) { return {}; }
  }

  function write(prefs) {
    try { localStorage.setItem(KEY, JSON.stringify(prefs)); } catch (e) { /* storage may be unavailable */ }
  }

  function theme(name) {
    if (name === 'system') {
      name = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
    }
    document.documentElement.setAttribute('data-theme', name === 'light' ? 'light' : 'dark');
  }

  function density(name) {
    var shell = document.querySelector('.mui-shell');
    if (shell) { shell.setAttribute('data-density', name === 'compact' ? 'compact' : 'comfortable'); }
  }

  function withLang(href, code) {
    var url = new URL(href, location.href);
    if (code && code !== 'server') { url.searchParams.set('lang', code); } else { url.searchParams.delete('lang'); }
    return url.pathname + url.search + url.hash;
  }

  function inPanel(href) {
    return href === ROOT || href.indexOf(ROOT + '/') === 0 || href.indexOf(ROOT + '?') === 0;
  }

  function apply(prefs) {
    theme(prefs.theme || 'dark');
    density(prefs.density || 'comfortable');
    document.querySelectorAll('[data-pref]').forEach(function (control) {
      var name = control.getAttribute('data-pref');
      if (typeof prefs[name] === 'string') { control.value = prefs[name]; }
    });
  }

  function home() {
    var brand = document.querySelector('.mui-sidebar__brand');
    if (brand && brand.getAttribute('href') === '#') { brand.setAttribute('href', ROOT); }
  }

  function sticky(prefs) {
    var lang = prefs.lang;
    if (!lang || lang === 'server') { return; }
    (document.querySelector('.mui-shell') || document.body).querySelectorAll('a[href]').forEach(function (link) {
      var href = link.getAttribute('href');
      if (inPanel(href)) { link.setAttribute('href', withLang(href, lang)); }
    });
    if (document.documentElement.lang !== lang && !new URL(location.href).searchParams.has('lang')) {
      location.replace(withLang(location.href, lang));
    }
  }

  document.addEventListener('change', function (event) {
    var control = event.target;
    var name = control && control.getAttribute ? control.getAttribute('data-pref') : null;
    if (!name) { return; }
    var prefs = read();
    prefs[name] = control.value;
    write(prefs);
    if (name === 'theme') {
      theme(prefs.theme);
    } else if (name === 'density') {
      density(prefs.density);
    } else if (name === 'lang') {
      location.href = withLang(location.href, prefs.lang);
    }
  });

  document.addEventListener('submit', function (event) {
    if (event.target && event.target.hasAttribute && event.target.hasAttribute('data-prefs')) { event.preventDefault(); }
  });

  try {
    window.matchMedia('(prefers-color-scheme: light)').addEventListener('change', function () {
      if (read().theme === 'system') { theme('system'); }
    });
  } catch (e) { /* an old browser keeps the theme it painted */ }

  function boot() {
    var prefs = read();
    apply(prefs);
    home();
    sticky(prefs);
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
