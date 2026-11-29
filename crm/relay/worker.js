// Relé de Gemini para Mokka Café (Cloudflare Workers, plan gratuito).
// El servidor PHP (gemini.php) le envía las peticiones; el Worker añade la clave y habla con Google.
// Así la clave de Gemini NO tiene que estar en el hosting y el hosting solo necesita llegar a este Worker.
//
// Variables secretas del Worker (Settings → Variables and Secrets):
//   GEMINI_API_KEY : tu clave de Gemini
//   RELAY_SECRET   : una contraseña larga inventada por ti (la misma va en credenciales.php)

export default {
  async fetch(request, env) {
    if (!env.RELAY_SECRET || request.headers.get('x-relay-secret') !== env.RELAY_SECRET) {
      return new Response(JSON.stringify({ error: { message: 'Forbidden' } }), {
        status: 403, headers: { 'content-type': 'application/json' },
      });
    }
    const url = new URL(request.url);
    // Solo se permite la API de modelos (generateContent y listado)
    if (!url.pathname.startsWith('/v1beta/models')) {
      return new Response('Not found', { status: 404 });
    }
    if (request.method !== 'GET' && request.method !== 'POST') {
      return new Response('Method not allowed', { status: 405 });
    }
    url.searchParams.delete('key');
    const destino = 'https://generativelanguage.googleapis.com' + url.pathname + url.search;

    const init = {
      method: request.method,
      headers: { 'content-type': 'application/json', 'x-goog-api-key': env.GEMINI_API_KEY },
    };
    if (request.method === 'POST') init.body = await request.text();

    const r = await fetch(destino, init);
    return new Response(r.body, { status: r.status, headers: { 'content-type': 'application/json' } });
  },
};
