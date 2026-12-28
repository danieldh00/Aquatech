// Cloudflare Worker in front of the live shop: a visitor never sees an error page of Cloudflare (502, 1033 and so on).
// Everything passes unchanged; only when the server or the tunnel does not answer does it try again and then show our own page.
// Placed by hand through the API (docs/vps-wordpress-shop.md); the route skips the static files.

// Made by Cloudflare or nginx because the shop did not answer. An answer of WordPress itself (500, 503) stays as it is.
const DOWN = new Set([502, 504, 520, 521, 522, 523, 524, 525, 526, 527, 530]);
// These fail at once, so trying again costs the visitor little; after the other ones the visitor has already waited long.
const RETRY = new Set([502, 521, 523, 530]);
const WAITS_MS = [1000, 3000];

export default {
  async fetch(request) {
    const reading = request.method === 'GET' || request.method === 'HEAD';
    for (let attempt = 0; ; attempt++) {
      let status = 502;
      try {
        const response = await fetch(request);
        if (!DOWN.has(response.status)) return response;
        status = response.status;
        await response.body?.cancel();
      } catch {
        // No connection at all: the same as 502.
      }
      // Never send an order or payment twice: the first one may have arrived.
      if (!reading || !RETRY.has(status) || attempt >= WAITS_MS.length) return waitingPage(request, reading);
      await new Promise((resolve) => setTimeout(resolve, WAITS_MS[attempt]));
    }
  },
};

function waitingPage(request, reading) {
  // 503 with Retry-After: search engines keep the page and payment providers send their message again.
  const headers = { 'Retry-After': '30', 'Cache-Control': 'no-store', 'Content-Type': 'text/plain; charset=utf-8' };
  if (!(request.headers.get('Accept') ?? '').includes('text/html')) {
    return new Response('De webshop is even niet bereikbaar. Probeer het zo opnieuw.', { status: 503, headers });
  }
  headers['Content-Type'] = 'text/html; charset=utf-8';
  const text = reading
    ? 'We zijn zo terug. Deze pagina ververst zichzelf; je hoeft niets te doen.'
    : 'We konden je laatste stap niet bevestigen. Was je aan het bestellen of betalen? Kijk dan eerst of je een bevestiging per e-mail hebt voordat je het opnieuw doet.';
  return new Response(`<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
${reading ? '<meta http-equiv="refresh" content="10">\n' : ''}<title>Even geduld | AquaTech</title>
<style>
body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f7fa; color: #1b3768; font: 18px/1.5 system-ui, sans-serif; }
main { max-width: 30rem; margin: 1rem; padding: 2rem; background: #fff; border-top: 6px solid #37bac8; border-radius: 8px; }
h1 { margin: 0 0 .5rem; font-size: 1.6rem; }
p { margin: 0 0 1rem; }
a { color: #1b3768; }
</style>
</head>
<body>
<main>
<h1>Even geduld</h1>
<p>${text}</p>
<p>Lukt het niet? Mail naar <a href="mailto:info@aquatechshop.nl">info@aquatechshop.nl</a>.</p>
${reading ? '' : '<p><a href="/">Naar de webshop</a></p>\n'}</main>
</body>
</html>
`, { status: 503, headers });
}
