const ORIGIN = 'https://go-re.ru';
const PHOTO_PATH = new RegExp('^/[A-Za-z0-9_-]+/photo_[A-Za-z0-9]{6}\\.(png|jpe?g|gif|webp)$', 'i');
const IMAGE_FILE = new RegExp('\\.(svg|png|jpe?g|gif|webp|ico)$', 'i');
const STATIC_IMAGES = new Set(['/favicon.svg', '/favicon.ico', '/aeza.svg', '/og-image.jpg']);
const ARTICLE_PATH = new RegExp('^/[A-Za-z0-9_-]{3,64}$');
const DENY = new Set(['/admin', '/api', '/qr', '/delay', '/stats', '/s', '/go', '/index']);

function classify(pathname) {
  if (pathname.includes('..') || pathname.includes('/edit_') || pathname.endsWith('.php')) {
    return null;
  }
  if (STATIC_IMAGES.has(pathname) || PHOTO_PATH.test(pathname)) {
    return 'image';
  }
  if (IMAGE_FILE.test(pathname) && pathname.split('/').filter(Boolean).length === 1) {
    return 'image';
  }
  if (ARTICLE_PATH.test(pathname) && !DENY.has(pathname)) {
    return 'article';
  }
  return null;
}

function ttlFor(kind) {
  return kind === 'image' ? 2592000 : 120;
}

export default {
  async fetch(request, _env, ctx) {
    if (request.method !== 'GET' && request.method !== 'HEAD') {
      return new Response('Method Not Allowed', { status: 405, headers: { Allow: 'GET, HEAD' } });
    }

    const url = new URL(request.url);
    const kind = classify(url.pathname);
    if (!kind) {
      return new Response('Not Found', { status: 404 });
    }

    const cache = caches.default;
    const cacheKey = new Request(ORIGIN + url.pathname, { method: 'GET' });
    const hit = await cache.match(cacheKey);
    if (hit) {
      const headers = new Headers(hit.headers);
      headers.set('X-Relink-Cdn', 'HIT');
      if (request.method === 'HEAD') {
        return new Response(null, { status: hit.status, headers });
      }
      return new Response(hit.body, { status: hit.status, headers });
    }

    const originRes = await fetch(ORIGIN + url.pathname, {
      method: 'GET',
      redirect: 'manual',
      headers: {
        'User-Agent': 'RelinkCdn/1.0',
        'X-Relink-Origin': '1',
        Accept: request.headers.get('Accept') || '*/*',
      },
      cf: {
        cacheEverything: true,
        cacheTtl: ttlFor(kind),
        cacheTtlByStatus: {
          '200-299': ttlFor(kind),
          '404': 30,
          '500-599': 0,
        },
      },
    });

    if (originRes.status >= 300 && originRes.status < 400) {
      return new Response('Not Found', { status: 404 });
    }
    if (!originRes.ok) {
      return new Response(null, { status: originRes.status === 404 ? 404 : originRes.status });
    }

    const ct = (originRes.headers.get('Content-Type') || '').toLowerCase();
    if (kind === 'image' && !ct.startsWith('image/') && !ct.includes('svg')) {
      return new Response('Not Found', { status: 404 });
    }
    if (kind === 'article') {
      if (!ct.includes('text/html')) {
        return new Response('Not Found', { status: 404 });
      }
      if ((originRes.headers.get('X-Relink-Kind') || '') !== 'article') {
        return new Response('Not Found', { status: 404 });
      }
    }

    const headers = new Headers(originRes.headers);
    headers.delete('Set-Cookie');
    headers.set('X-Relink-Cdn', 'MISS');
    headers.set('Cache-Control', kind === 'image' ? 'public, max-age=2592000' : 'public, max-age=120');

    const out = new Response(originRes.body, { status: originRes.status, headers });
    ctx.waitUntil(cache.put(cacheKey, out.clone()));
    if (request.method === 'HEAD') {
      return new Response(null, { status: out.status, headers });
    }
    return out;
  },
};
