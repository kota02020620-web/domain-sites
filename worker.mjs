export default {
  async fetch(request, env, ctx) {
    const url = new URL(request.url);
    
    // Якщо це вже запит на цільові маршрути /user/ або /bot/
    if (url.pathname === '/user/' || url.pathname === '/user') {
      return new Response(getUserPage(), {
        headers: { 'Content-Type': 'text/html; charset=utf-8' }
      });
    }

    if (url.pathname === '/bot/' || url.pathname === '/bot') {
      return new Response(getBotPage(), {
        headers: { 'Content-Type': 'text/html; charset=utf-8' }
      });
    }

    // 1. Перевірка параметрів запиту на сервері (Edge)
    const hasGclid = Boolean(url.searchParams.get('gclid')?.trim());
    const hasReferer = Boolean(request.headers.get('Referer')?.trim());
    
    // Cloudflare автоматично визначає країну в об'єкті request.cf
    const country = request.cf?.country || '';
    const isArgentina = country === 'AR';

    // Базова перевірка на бота (User-Agent + Cloudflare Bot Score, якщо доступний на тарифі)
    const ua = (request.headers.get('User-Agent') || '').toLowerCase();
    const isBotUA = /bot|crawl|spider|slurp|headless|curl|wget|python/i.test(ua);
    const botScore = request.cf?.botManagement?.score;
    const isHumanServerSide = !isBotUA && (botScore === undefined || botScore > 30);

    // Збираємо список відсутніх серверних умов
    const serverMissed = [];
    if (!hasGclid) serverMissed.push('gclid');
    if (!hasReferer) serverMissed.push('Referer');
    if (!isArgentina) serverMissed.push(`країна AR (поточна: ${country || 'невідомо'})`);
    if (!isHumanServerSide) serverMissed.push('ознака людини (серверна перевірка)');

    // Якщо серверні умови вже не виконані — одразу віддаємо сторінку для ботів
    // (Або можна віддати проміжну сторінку, як у вашому демо, щоб показати причину)
    if (serverMissed.length > 0) {
      return new Response(getBotPage(serverMissed), {
        headers: { 'Content-Type': 'text/html; charset=utf-8' }
      });
    }

    // Якщо серверні умови виконані, віддаємо проміжну сторінку для перевірки дії (клік або свайп)
    return new Response(getChallengePage(url.search), {
      headers: { 'Content-Type': 'text/html; charset=utf-8' }
    });
  }
};

// Проміжна сторінка перевірки взаємодії (клік / свайп)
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
      // Перенаправляємо на /user/ зі збереженням query-параметрів (наприклад, gclid)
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

// Сторінка для користувача (/user/)
function getUserPage() {
  return `<!doctype html>
<html lang="uk">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Кампанію знайдено</title>
  <style>
    body{margin:0;background:#eef3ff;color:#123936;font:1.15rem system-ui}
    main{max-width:42rem;margin:15vh auto;padding:2rem}
    small{letter-spacing:.12em}
    h1{font-size:clamp(2rem,6vw,4rem)}
    a{color:#056358}
  </style>
</head>
<body>
  <main>
    <small>NEWSWIRES.PICS · USER</small>
    <h1>Кампанію знайдено</h1>
    <a href="/">Головна</a> · <a href="/go/AbCd1234">Тест кампанії</a>
  </main>
</body>
</html>`;
}

// Сторінка для бота (/bot/)
function getBotPage(missed = []) {
  const reasonHtml = missed.length 
    ? `<p style="color:#5c726f;font-size:0.95rem">Причина фільтрації: ${missed.join(', ')}</p>` 
    : '';
  return `<!doctype html>
<html lang="uk">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Головна сторінка</title>
  <style>
    body{margin:0;background:#edf4f2;color:#123936;font:1.15rem system-ui}
    main{max-width:42rem;margin:15vh auto;padding:2rem}
    small{letter-spacing:.12em}
    h1{font-size:clamp(2rem,6vw,4rem)}
    a{color:#056358}
  </style>
</head>
<body>
  <main>
    <small>NEWSWIRES.PICS · BOT</small>
    <h1>Головна сторінка</h1>
    ${reasonHtml}
    <a href="/">Головна</a> · <a href="/go/AbCd1234">Тест кампанії</a>
  </main>
</body>
</html>`;
}
