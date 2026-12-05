export default {
  async fetch(request, env, ctx) {
    const url = new URL(request.url);
    const pathname = url.pathname;

    // 1. Статичні ресурси /assets/ або /bot/assets/ чи /user/assets/
    if (
      pathname.startsWith('/bot/assets/') ||
      pathname.startsWith('/user/assets/') ||
      pathname.startsWith('/assets/')
    ) {
      return env.ASSETS.fetch(request);
    }

    // 2. Перевірка параметрів та умов
    const hasGclid = Boolean(url.searchParams.get('gclid')?.trim());
    const hasReferer = Boolean(request.headers.get('Referer')?.trim());

    const country = request.cf?.country || '';
    const isArgentina = country === 'AR';

    const ua = (request.headers.get('User-Agent') || '').toLowerCase();
    const isBotUA = /bot|crawl|spider|slurp|headless|curl|wget|python/i.test(ua);
    const botScore = request.cf?.botManagement?.score;
    const isHuman = !isBotUA && (botScore === undefined || botScore > 30);

    const missed = [];
    if (!hasGclid) missed.push('gclid');
    if (!hasReferer) missed.push('Referer');
    if (!isArgentina) missed.push(`країна AR (поточна: ${country || 'невідомо'})`);
    if (!isHuman) missed.push('ознака людини');

    const isUserAllowed = missed.length === 0;

    // 3. Якщо користувач попросив напряму /user/ або /user/index.html, але умов немає — віддаємо /bot/index.html
    if (pathname === '/user' || pathname === '/user/' || pathname === '/user/index.html') {
      const target = isUserAllowed ? '/user/index.html' : '/bot/index.html';
      return serveAsset(env, request, target, missed);
    }

    // 4. Якщо попросили напряму /bot/ або /bot/index.html — віддаємо /bot/index.html
    if (pathname === '/bot' || pathname === '/bot/' || pathname === '/bot/index.html') {
      return serveAsset(env, request, '/bot/index.html', missed);
    }

    // 5. Основна фільтрація для всіх інших запитів (наприклад, "/")
    const targetAsset = isUserAllowed ? '/user/index.html' : '/bot/index.html';
    return serveAsset(env, request, targetAsset, missed);
  }
};

async function serveAsset(env, request, assetPath, missed = []) {
  const assetUrl = new URL(assetPath, request.url);
  const res = await env.ASSETS.fetch(new Request(assetUrl.toString(), request));

  const headers = new Headers(res.headers);
  if (missed.length > 0) {
    headers.set('X-Filter-Missed', encodeURIComponent(missed.join(', ')));
  } else {
    headers.set('X-Filter-Status', 'user');
  }

  return new Response(res.body, {
    status: res.status,
    statusText: res.statusText,
    headers
  });
}
