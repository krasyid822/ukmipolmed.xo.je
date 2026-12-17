export default {
  async fetch(request, env) {
    const corsHeaders = {
      'Access-Control-Allow-Origin': '*',
      'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
      'Access-Control-Allow-Headers': 'Content-Type',
    };

    if (request.method === 'OPTIONS') {
      return new Response(null, { status: 204, headers: corsHeaders });
    }

    const url = new URL(request.url);
    const kv = env.DOCS_INSIGHTS;
    if (!kv) {
      return Response.json({ ok: false, error: 'KV binding DOCS_INSIGHTS missing' }, { status: 500, headers: corsHeaders });
    }

    if (request.method === 'POST' && url.pathname === '/hit') {
      let page = (url.searchParams.get('page') || 'beranda')
        .toLowerCase()
        .replace(/[^a-z0-9_-]/g, '')
        .slice(0, 80);
      if (!page) page = 'beranda';

      const key = 'page:' + page;
      const current = parseInt((await kv.get(key)) || '0', 10) || 0;
      const next = current + 1;
      await kv.put(key, String(next));
      await caches.default.delete(new Request(url.origin + '/summary', { method: 'GET' }));

      return Response.json({ ok: true, page, views: next }, { headers: corsHeaders });
    }

    if (request.method === 'GET' && url.pathname === '/summary') {
      const cache = caches.default;
      const cacheReq = new Request(url.origin + '/summary', { method: 'GET' });
      const cachedRes = await cache.match(cacheReq);
      if (cachedRes) {
        return cachedRes;
      }

      const list = await kv.list({ prefix: 'page:' });
      const pages = {};
      let total = 0;

      for (const item of list.keys) {
        const val = parseInt((await kv.get(item.name)) || '0', 10) || 0;
        const slug = item.name.slice(5);
        if (slug) {
          pages[slug] = val;
          total += val;
        }
      }

      const sortedPages = Object.fromEntries(
        Object.entries(pages).sort((a, b) => b[1] - a[1])
      );

      const res = Response.json(
        { ok: true, total, pages: sortedPages },
        {
          headers: {
            ...corsHeaders,
            'Cache-Control': total > 0 ? 'public, max-age=300' : 'no-store',
          },
        }
      );
      if (total > 0) {
        await cache.put(cacheReq, res.clone());
      }
      return res;
    }

    return Response.json({ ok: false, error: 'Not found' }, { status: 404, headers: corsHeaders });
  },
};
