export default {
  async fetch(request, env, ctx) {
    const url = new URL(request.url);
    const pathname = url.pathname;

    // 1. Статичні ресурси бота (CSS, JS, картинки тощо)
    if (pathname.startsWith('/bot/assets/')) {
      return env.ASSETS.fetch(request);
    }

    // 2. Явний запит сторінки бота
    if (pathname === '/bot' || pathname === '/bot/' || pathname === '/bot/index.html') {
      return serveAsset(env, request, '/bot/index.html');
    }

    // 3. Явний запит сторінки користувача — пускаємо лише після проходження дії (cookie)
    if (pathname === '/user' || pathname === '/user/' || pathname === '/user/index.html') {
      const cookies = parseCookies(request.headers.get('Cookie') || '');
      if (cookies.human_ok === '1') {
        return serveAsset(env, request, '/user/index.html');
      }
      return serveAsset(env, request, '/bot/index.html');
    }

    // 4. Перевірка серверних умов на вході
    const hasGclid = Boolean(url.searchParams.get('gclid')?.trim());
    const hasReferer = Boolean(request.headers.get('Referer')?.trim());
    const country = request.cf?.country || '';
    const isArgentina = country === 'AR';

    const ua = (request.headers.get('User-Agent') || '').toLowerCase();
    const isBotUA = /bot|crawl|spider|slurp|headless|curl|wget|python/i.test(ua);
    const botScore = request.cf?.botManagement?.score;
    const isHumanServerSide = !isBotUA && (botScore === undefined || botScore > 30);

    const serverMissed = [];
    if (!hasGclid) serverMissed.push('gclid');
    if (!hasReferer) serverMissed.push('Referer');
    if (!isArgentina) serverMissed.push(`країна AR (поточна: ${country || 'невідомо'})`);
    if (!isHumanServerSide) serverMissed.push('ознака людини (серверна перевірка)');

    // Якщо серверні умови не виконані — віддаємо /bot/index.html
    if (serverMissed.length > 0) {
      const res = await serveAsset(env, request, '/bot/index.html');
      const headers = new Headers(res.headers);
      headers.set('X-Filter-Missed', encodeURIComponent(serverMissed.join(', ')));
      return new Response(res.body, {
        status: res.status,
        statusText: res.statusText,
        headers
      });
    }

    // 5. Якщо серверні умови виконані — віддаємо екран перевірки дії (клік / свайп)
    return new Response(getChallengePage(url.search), {
      headers: { 'Content-Type': 'text/html; charset=utf-8' }
    });
  }
};

async function serveAsset(env, request, assetPath) {
  const assetUrl = new URL(assetPath, request.url);
  return env.ASSETS.fetch(new Request(assetUrl.toString(), request));
}

function parseCookies(cookieHeader) {
  const result = {};
  for (const part of cookieHeader.split(';')) {
    const idx = part.indexOf('=');
    if (idx > -1) {
      result[part.slice(0, idx).trim()] = part.slice(idx + 1).trim();
    }
  }
  return result;
}

function getChallengePage(searchParams) {
  return `<!doctype html>
<html lang="uk">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Перевірка безпеки</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;background:#f4f6f9;color:#182a40;font:16px/1.5 system-ui;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
    main{max-width:480px;width:100%;background:white;padding:28px;border-radius:18px;border:1px solid #d9e2ec;text-align:center}
    small{font-weight:700;letter-spacing:.12em;color:#13695e}
    h1{font-size:26px;margin:8px 0 12px}
    p{color:#41516a;margin:0 0 20px}
    #pad{padding:18px;background:#096653;color:white;width:100%;font-size:16px;font-weight:650;border:0;border-radius:12px;cursor:pointer;touch-action:none;user-select:none}
    #pad:active{background:#074f40}
  </style>
</head>
<body>
  <main>
    <small>NEWSWIRES.PICS</small>
    <h1>Підтвердьте дію</h1>
    <p>Натисніть кнопку нижче або проведіть по ній пальцем, щоб продовжити.</p>
    <button id="pad">Натисни або проведи пальцем ↔</button>
  </main>
  <script>
    const pad = document.getElementById('pad');
    let start = null;
    let triggered = false;

    function proceed() {
      if (triggered) return;
      triggered = true;
      document.cookie = 'human_ok=1; Path=/; Max-Age=3600; SameSite=Lax';
      window.location.replace('/user/' + ${JSON.stringify(searchParams)});
    }

    pad.onclick = () => proceed();

    pad.onpointerdown = e => {
      if (e.isPrimary) {
        start = e;
        pad.setPointerCapture(e.pointerId);
      }
    };

    pad.onpointercancel = () => { start = null; };

    pad.onpointerup = e => {
      if (start && start.pointerId === e.pointerId && e.pointerType === 'touch') {
        if (Math.hypot(e.clientX - start.clientX, e.clientY - start.clientY) >= 40) {
          proceed();
        }
      }
      start = null;
    };
  </script>
</body>
</html>`;
}
