/* Super Star Chore Chart – service worker.
 * Served from the site root (?sscc_sw=1) so it can control the installed app at
 * /?sscc_view=app. It only handles the app page and the plugin's own files;
 * every other request on the site goes to the network untouched.
 * Placeholders are filled in by the plugin when it serves this file.
 */
const VERSION     = '__SSCC_VERSION__';
const PLUGIN_PATH = '__SSCC_PLUGIN_PATH__';   // e.g. /wp-content/plugins/super-star-chore-chart/
const SHELL       = __SSCC_SHELL__;           // plugin files to keep for offline use
const CACHE       = 'sscc-' + VERSION;
const APP_KEY     = 'sscc-app-page';

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(k => k.startsWith('sscc-') && k !== CACHE).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // The installed app page: network first, last good copy when offline.
  if (req.mode === 'navigate' && url.searchParams.get('sscc_view') === 'app') {
    event.respondWith(
      fetch(req).then(res => {
        if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(APP_KEY, copy)); }
        return res;
      }).catch(() => caches.open(CACHE).then(c => c.match(APP_KEY)).then(r => r || Response.error()))
    );
    return;
  }

  // The plugin's own CSS, JS and icons: cached copy first, refreshed in the background.
  if (url.pathname.startsWith(PLUGIN_PATH + 'assets/')) {
    event.respondWith(
      caches.open(CACHE).then(c => c.match(req, { ignoreSearch: true }).then(hit => {
        const net = fetch(req).then(res => { if (res.ok) c.put(req, res.clone()); return res; }).catch(() => hit);
        return hit || net;
      }))
    );
  }
});
