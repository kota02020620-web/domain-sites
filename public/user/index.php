<?php
/**
 * =====================================================================
 *  TDS · клиентский скрипт интеграции
 *  Аккаунт: or*****@g***.com
 *  Сгенерирован: 2026-12-05 14:27:20 UTC
 * =====================================================================
 *
 *  ОДИН ФАЙЛ НА ВСЕ КАМПАНИИ. Кампанию выбирает хвост ссылки,
 *  поэтому при создании новой кампании заливать ничего не нужно —
 *  просто возьмите её ссылку в кабинете.
 *
 *  УСТАНОВКА
 *  1. Загрузите этот файл на свой сайт под именем index.php.
 *  2. Рядом положите safe.html — страницу, которую увидят боты
 *     и отфильтрованный трафик. Если файла нет, покажется
 *     встроенная заглушка ниже.
 *  3. Требуется PHP 7.4+ и расширение cURL.
 *  4. Скажите в кабинете, по какому адресу лежит файл — оттуда
 *     будут собираться ссылки для объявлений.
 *
 *  КАК РАБОТАЕТ
 *  Скрипт спрашивает решение у центрального роутера, передавая
 *  данные оригинального посетителя (IP, User-Agent, Referer),
 *  подписанные ключом кампании. По ответу он либо редиректит
 *  на целевую страницу, либо молча показывает Safe Page.
 *
 *  ЕСЛИ ЦЕНТРАЛЬНЫЙ СЕРВЕР НЕДОСТУПЕН — показывается Safe Page.
 *  Это намеренно: лучше отдать белую страницу, чем показать
 *  посетителю ошибку или увести весь трафик на оффер вслепую.
 *
 *  СЕКРЕТНЫЙ КЛЮЧ НИЖЕ НЕ ПОКАЗЫВАЙТЕ ПОСТОРОННИМ.
 *  Тот, кто его знает, может подделывать данные посетителей.
 */

declare(strict_types=1);

// ── Настройки ────────────────────────────────────────────────────────
$TDS_BASE   = 'https://cloakingflow.com';
$TDS_SECRET = '6b18f8b850dcd604fc93c26de741122ad1c9e2b4b3a9a47f1fe4a4bda2ac546a';

// Имя метки «этот человек уже был» — для кампаний с «Только уникальные».
// Метку ставит этот файл на вашем домене, а не наш сервер.
$TDS_UV_COOKIE = '_tdsv';

// ── Какая это кампания ───────────────────────────────────────────────
// Хвост берётся из трёх мест сразу, чтобы файл работал и с правилом
// переписи (/go/xxxx), и без него (/click.php/xxxx или ?c=xxxx).
function tds_campaign_hash(): string
{
    $candidates = array();

    if (isset($_GET['c'])) {
        $candidates[] = (string) $_GET['c'];
    }

    // Голая строка запроса: адрес вида /go/?AbCd1234. Берём ПЕРВЫЙ
    // кусок до '&' и до '=': рекламная сеть всегда дописывает свои
    // метки, и вся строка целиком с хешем уже не совпадёт.
    if (!empty($_SERVER['QUERY_STRING'])) {
        $first = explode('&', (string) $_SERVER['QUERY_STRING'])[0];
        $candidates[] = rawurldecode(explode('=', $first)[0]);
    }

    if (!empty($_SERVER['PATH_INFO'])) {
        $candidates[] = trim((string) $_SERVER['PATH_INFO'], '/');
    }

    $path = isset($_SERVER['REQUEST_URI'])
        ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH)
        : '';
    $parts = array_values(array_filter(explode('/', $path), 'strlen'));

    if ($parts) {
        $candidates[] = end($parts);
    }

    foreach ($candidates as $value) {
        // Хеш подставляется в АДРЕС запроса к роутеру, поэтому
        // сверяется по белому списку символов, а не экранируется.
        if (preg_match('~^[A-Za-z0-9]{6,32}$~', $value) === 1) {
            return $value;
        }
    }

    return '';
}

// С PHP 8.0 закрывать дескриптор не нужно, а в 8.5 вызов даёт
// предупреждение, которое при включённом display_errors портит ответ.
function tds_curl_close($handle)
{
    if (PHP_VERSION_ID < 80000) {
        curl_close($handle);
    }
}

$TDS_CAMPAIGN = tds_campaign_hash();

// Параметры ссылки (gclid, sub1…) добавляются НИЖЕ, из QUERY_STRING.
// Второй раз здесь их приписывать нельзя — метка задвоится.
$TDS_ENDPOINT = $TDS_BASE . '/go/' . $TDS_CAMPAIGN;

// Таймауты. Держим короткими: посетитель ждёт, и лучше показать
// Safe Page быстро, чем заставить его смотреть на белый экран.
$TDS_CONNECT_TIMEOUT = 2;   // секунд на установку соединения
$TDS_TOTAL_TIMEOUT   = 4;   // секунд на весь запрос

// Белая страница: сначала рядом со скриптом, потом в корне сайта.
// Второе нужно, когда снипет положен в подпапку, а белая страница
// со своими картинками и стилями осталась в корне.
function tds_safe_path($name)
{
    $file = __DIR__ . '/' . $name;

    if (is_readable($file)) {
        return $file;
    }

    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $root = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') . '/' . $name;

        if (is_readable($root)) {
            return $root;
        }
    }

    return $file;
}

$TDS_SAFE_FILE = tds_safe_path('safe.html');

// ── Проба из кабинета ────────────────────────────────────────────────
// Отвечает ТОЛЬКО на запрос, подписанный ключом аккаунта: посторонний
// не должен уметь опознать снипет по ответу. Роутер при этом не
// дёргается — проба не должна попадать в статистику кампании.
if (isset($_GET['__tdscheck'])) {
    $expect = substr(hash_hmac('sha256', 'check', $TDS_SECRET), 0, 32);

    if (hash_equals($expect, (string) $_GET['__tdscheck'])) {
        $routerOk = false;

        if (function_exists('curl_init')) {
            $probe = curl_init($TDS_BASE . '/health');
            curl_setopt_array($probe, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 5,
            ));
            $body     = (string) curl_exec($probe);
            $routerOk = (int) curl_getinfo($probe, CURLINFO_HTTP_CODE) === 200;
            tds_curl_close($probe);
        }

        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode(array(
            'tds'    => 'ok',
            // Кабинет по этому числу понимает, исполнит ли снипет
            // выбранный способ показа белой страницы. Старые файлы
            // ключа не отдают вовсе — и это тоже ответ.
            // 3 — умеет «Только уникальные» (метку повторного визита).
            'ver'    => 3,
            // Кабинет сверяет это с ожидаемым хешем: без сверки проба
            // говорит «файл на месте» и молчит о том, что кампанию
            // он из адреса не вытащил.
            'campaign' => tds_campaign_hash(),
            'router' => $routerOk,
            'safe'   => is_readable($TDS_SAFE_FILE),
            'curl'   => function_exists('curl_init'),
            'php'    => PHP_VERSION,
        ));
        exit;
    }
}

// ── Сбор отпечатка отдаётся С ЭТОГО домена ───────────────────────────
// И скрипт, и приёмник проксируются снипетом. Иначе в исходном коде
// страницы стоял бы адрес сервиса, и модератору достаточно открыть
// исходник, чтобы увидеть, чем пользуется владелец сайта.
if (isset($_GET['__tdsfp'])) {
    if ($_GET['__tdsfp'] === 'js') {
        header('Content-Type: application/javascript; charset=UTF-8');
        header('Cache-Control: public, max-age=86400');
        echo '(function () {
    \'use strict\';

    var self = document.currentScript;
    if (!self) { return; }

    var endpoint = self.getAttribute(\'data-fp-endpoint\') || \'\';
    var campaign = self.getAttribute(\'data-fp-campaign\') || \'\';
    var clickId  = self.getAttribute(\'data-fp-click\') || \'\';
    var token    = self.getAttribute(\'data-fp-token\') || \'\';

    if (!endpoint || !campaign || !clickId || !token) { return; }

    function timezone() {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone || \'\';
        } catch (e) {
            return \'\';
        }
    }

    function renderer() {
        try {
            var canvas = document.createElement(\'canvas\');
            var gl = canvas.getContext(\'webgl\') || canvas.getContext(\'experimental-webgl\');
            if (!gl) { return \'\'; }
            var info = gl.getExtension(\'WEBGL_debug_renderer_info\');
            return info ? String(gl.getParameter(info.UNMASKED_RENDERER_WEBGL) || \'\') : \'\';
        } catch (e) {
            return \'\';
        }
    }

    function touchPoints() {
        if (typeof navigator.maxTouchPoints === \'number\') { return navigator.maxTouchPoints; }
        return (\'ontouchstart\' in window) ? 1 : 0;
    }

    var body = {
        c:   campaign,
        id:  clickId,
        t:   token,
        wd:  navigator.webdriver === true ? 1 : 0,
        tz:  timezone(),
        ch:  (typeof window.chrome === \'object\' && window.chrome !== null) ? 1 : 0,
        gl:  renderer().slice(0, 120),
        sw:  (screen && screen.width) || 0,
        sh:  (screen && screen.height) || 0,
        dpr: window.devicePixelRatio || 0,
        lg:  (navigator.languages && navigator.languages.length) || 0,
        tp:  touchPoints(),
        cpu: navigator.hardwareConcurrency || 0
    };

    var json = JSON.stringify(body);

    function send() {
        // text/plain — чтобы не вызвать preflight: отпечаток уходит
        // на наш домен, а страницу в этот момент отдаёт чужой.
        try {
            if (navigator.sendBeacon) {
                navigator.sendBeacon(endpoint, new Blob([json], { type: \'text/plain\' }));
                return;
            }
        } catch (e) {}

        try {
            var xhr = new XMLHttpRequest();
            xhr.open(\'POST\', endpoint, true);
            xhr.setRequestHeader(\'Content-Type\', \'text/plain\');
            xhr.send(json);
        } catch (e) {}
    }

    // Отпечаток снимается уже после отдачи ответа и ничего не задерживает.
    if (document.readyState === \'complete\') {
        send();
    } else {
        window.addEventListener(\'load\', send, { once: true });
    }
})();
';
        exit;
    }

    $isPost = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST';

    if ($_GET['__tdsfp'] === 'in' && $isPost && function_exists('curl_init')) {
        $raw = (string) file_get_contents('php://input', false, null, 0, 4096);

        $fpIp = tds_client_ip();
        $fpUa = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        $fpTs = time();

        // Подпись обязательна: без неё роутер увидит адрес НАШЕГО
        // сервера вместо адреса посетителя и запишет вердикт не тому.
        $fpSign = hash_hmac(
            'sha256',
            implode("\n", array($fpIp, $fpUa, '', '', (string) $fpTs)),
            $TDS_SECRET
        );

        $fpCh = curl_init($TDS_BASE . '/fp');
        curl_setopt_array($fpCh, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $raw,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_HTTPHEADER     => array(
                'Content-Type: text/plain',
                'X-TDS-Client: 1',
                'X-TDS-Ip: ' . $fpIp,
                'X-TDS-Ua: ' . base64_encode($fpUa),
                'X-TDS-Referer: ',
                'X-TDS-Lang: ',
                'X-TDS-Ts: ' . $fpTs,
                'X-TDS-Sign: ' . $fpSign,
            ),
        ));
        $fpOut = curl_exec($fpCh);
        tds_curl_close($fpCh);

        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo $fpOut === false ? '{"ok":false}' : $fpOut;
        exit;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';
    exit;
}

if ($TDS_CAMPAIGN === '') {
    // Хвост есть, но на метку кампании не похож — значит это запрос
    // файла, прилетевший сюда из-за относительной ссылки на странице
    // (styles.css, img/…). Отдать на него белую страницу с кодом 200
    // нельзя: браузер примет HTML за стили и молча ничего не покажет.
    $tail = isset($_SERVER['PATH_INFO']) ? trim((string) $_SERVER['PATH_INFO'], '/') : '';

    if ($tail !== '') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Not Found';
        exit;
    }

    // Заход на сам файл без метки — показываем белую страницу.
    tds_safe_page($TDS_SAFE_FILE);
}

// Адрес приёма клиентского отпечатка. Пустая строка в $TDS_FP —
// сбор для кампании выключен, тег не вставляется.
// Свой же адрес: и скрипт, и приём отпечатка идут через него,
// поэтому в разметке нет ни одного постороннего домена.
$TDS_FP_SELF = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
$TDS_FP      = '';

// Тег сборщика отпечатка. Вставляется в страницы, которые рисует
// сам снипет: при редиректе страницу открывает чужой домен,
// и вставить туда нечего.
function tds_fp_tag(string $self, string $campaign, string $clickId, string $token): string
{
    if ($self === '' || $token === '' || $clickId === '') {
        return '';
    }

    $attr = function (string $v): string {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    };

    return '<script src="' . $attr($self . '?__tdsfp=js') . '"'
         . ' data-fp-endpoint="' . $attr($self . '?__tdsfp=in') . '"'
         . ' data-fp-campaign="' . $attr($campaign) . '"'
         . ' data-fp-click="' . $attr($clickId) . '"'
         . ' data-fp-token="' . $attr($token) . '" async></script>';
}

// ── Safe Page ────────────────────────────────────────────────────────
// Вызывается при любом отказе: сеть, таймаут, не-200, битый JSON,
// а также когда роутер сам решил отдать безопасный маршрут.
// Каталог, относительно которого браузер ищет стили и картинки.
//
// Адрес вида /click.php/AbCd1234 или /go/AbCd1234 сдвигает базовый
// каталог страницы: браузер начинает просить styles.css по адресу
// /click.php/styles.css, попадает в ЭТОТ ЖЕ скрипт и получает
// белую страницу вместо стилей. Тег <base> возвращает всё
// к каталогу скрипта.
// Считается от КАТАЛОГА БЕЛОЙ СТРАНИЦЫ, а не скрипта: снипет может
// лежать в подпапке, а страница со своими картинками — в корне.
function tds_base_href(string $file): string
{
    $root = isset($_SERVER['DOCUMENT_ROOT'])
        ? realpath((string) $_SERVER['DOCUMENT_ROOT'])
        : false;
    $real = realpath($file);

    if ($root !== false && $real !== false) {
        $root = str_replace('\\', '/', $root);
        $real = str_replace('\\', '/', $real);

        if (strpos($real, $root) === 0) {
            // dirname() на Windows отдаёт '\' для корня — нормализуем
            // ПОСЛЕ него, иначе в href уезжает обратный слэш.
            $dir = str_replace('\\', '/', dirname(substr($real, strlen($root))));

            return rtrim($dir, '/') . '/';
        }
    }

    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));

    return rtrim($dir, '/') . '/';
}

function tds_safe_page(string $file, string $fpTag = '', string $fallbackUrl = ''): void
{
    $base = '<base href="' . htmlspecialchars(tds_base_href($file), ENT_QUOTES, 'UTF-8') . '">';

    if (is_readable($file)) {
        header('Content-Type: text/html; charset=UTF-8');

        $html = (string) file_get_contents($file);

        // Свой <base> в файле не трогаем: владелец знает лучше.
        if (stripos($html, '<base') === false) {
            $injected = preg_replace('~<head\b[^>]*>~i', '$0' . $base, $html, 1);
            $html = $injected !== null && $injected !== $html ? $injected : $base . $html;
        }

        echo $html, $fpTag;
        exit;
    }

    // Файла нет. Прежде чем показывать заглушку — уводим туда,
    // куда владелец настроил запасной адрес: пустая рыба
    // «The page you requested is being prepared» это худшее,
    // что может увидеть модератор.
    $scheme = strtolower((string) parse_url($fallbackUrl, PHP_URL_SCHEME));

    if ($fallbackUrl !== ''
        && !preg_match('/[\x00-\x1F\x7F]/', $fallbackUrl)
        && ($scheme === 'http' || $scheme === 'https')) {
        header('Location: ' . $fallbackUrl, true, 302);
        exit;
    }

    // Встроенная заглушка на случай, если файл не залит.
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Welcome</title></head><body>'
       . '<h1>Welcome</h1><p>The page you requested is being prepared.</p>'
       . $fpTag
       . '</body></html>';
    exit;
}

// ── Данные оригинального посетителя ──────────────────────────────────
function tds_client_ip(): string
{
    // ВАЖНО: если ваш сайт стоит за Cloudflare или другим прокси,
    // раскомментируйте подходящую строку — иначе в TDS уйдёт
    // адрес прокси, а не посетителя.
    //
    // if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
    //     return $_SERVER['HTTP_CF_CONNECTING_IP'];
    // }
    // if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    //     return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    // }

    return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

$ip        = tds_client_ip();
$userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
$referer   = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
$language  = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '';
$timestamp = time();

// Метка повторного визита: номера кампаний, в которых человек уже был.
// Берётся из cookie ЭТОГО домена и в подпись не входит.
$uv = isset($_COOKIE[$TDS_UV_COOKIE]) && is_string($_COOKIE[$TDS_UV_COOKIE])
    ? (string) $_COOKIE[$TDS_UV_COOKIE]
    : '';

if ($uv !== '' && preg_match('~^[0-9]{1,10}(?:,[0-9]{1,10}){0,49}$~D', $uv) !== 1) {
    $uv = '';
}

// Подпись. Порядок полей менять нельзя — на той стороне
// строка собирается ровно так же.
$signature = hash_hmac(
    'sha256',
    implode("\n", array($ip, $userAgent, $referer, $language, (string) $timestamp)),
    $TDS_SECRET
);

// UA и Referer уходят в base64: в них попадаются символы,
// недопустимые в значении HTTP-заголовка, а перенос строки
// внутри заголовка — готовая инъекция.
$headers = array(
    'X-TDS-Client: 1',
    'X-TDS-Ip: ' . $ip,
    'X-TDS-Ua: ' . base64_encode($userAgent),
    'X-TDS-Referer: ' . base64_encode($referer),
    'X-TDS-Lang: ' . base64_encode($language),
    'X-TDS-Ts: ' . $timestamp,
    'X-TDS-Sign: ' . $signature,
);

if ($uv !== '') {
    $headers[] = 'X-TDS-Uv: ' . $uv;
}

// Метки трафика (gclid, sub1, ...) пробрасываем дальше, а метку
// кампании убираем: она наша служебная и на оффере ей делать нечего.
// При форме /go/?AbCd1234 хеш приходит ключом без значения — иначе
// он уехал бы на оффер мусорным параметром.
$TDS_PASS = $_GET;
unset($TDS_PASS['c'], $TDS_PASS[$TDS_CAMPAIGN]);

$url = $TDS_ENDPOINT;
if ($TDS_PASS) {
    $url .= '?' . http_build_query($TDS_PASS);
}

// ── Запрос к роутеру ─────────────────────────────────────────────────
if (!function_exists('curl_init')) {
    tds_safe_page($TDS_SAFE_FILE);
}

$ch = curl_init($url);
curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_CONNECTTIMEOUT => $TDS_CONNECT_TIMEOUT,
    CURLOPT_TIMEOUT        => $TDS_TOTAL_TIMEOUT,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_USERAGENT      => 'TDS-Snippet/1.0',
));

$body   = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
tds_curl_close($ch);

// Любая проблема на нашей стороне — показываем Safe Page.
if ($body === false || $status !== 200) {
    tds_safe_page($TDS_SAFE_FILE);
}

$decision = json_decode((string) $body, true);
if (!is_array($decision) || empty($decision['route'])) {
    tds_safe_page($TDS_SAFE_FILE);
}

// «Только уникальные»: роутер не может поставить cookie посетителю —
// браузер говорит с этим сайтом, а не с ним. Значение приходит
// в ответе, ставим здесь, ДО любого вывода.
if (isset($decision['uv']) && is_string($decision['uv'])
    && preg_match('~^[0-9]{1,10}(?:,[0-9]{1,10}){0,49}$~D', $decision['uv']) === 1
    && !headers_sent()) {
    $uvTtl = isset($decision['uv_ttl']) ? (int) $decision['uv_ttl'] : 2592000;
    $uvTtl = max(60, min($uvTtl, 31536000));

    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

    // Решение зависит от метки, поэтому ни браузер, ни прокси его
    // кэшировать не должны (301 иначе не доходит до роутера повторно).
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    setcookie($TDS_UV_COOKIE, $decision['uv'], array(
        'expires'  => time() + $uvTtl,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
}

$TDS_FP = tds_fp_tag(
    $TDS_FP_SELF,
    $TDS_CAMPAIGN,
    isset($decision['click_id']) ? (string) $decision['click_id'] : '',
    isset($decision['fp_token']) ? (string) $decision['fp_token'] : ''
);

// ── Исполнение решения ───────────────────────────────────────────────
$action = isset($decision['action']) ? (string) $decision['action'] : '';
$target = isset($decision['url']) ? (string) $decision['url'] : '';
$body   = isset($decision['html']) ? $decision['html'] : null;
$backup = '';

if ($decision['route'] !== 'target') {
    $safe = isset($decision['safe']) && is_array($decision['safe'])
        ? $decision['safe']
        : array();

    // Ответа без блока быть не должно, но если он придёт — показываем
    // локальный файл. Это единственный способ без редиректа
    // на посторонний домен, то есть безопасный по умолчанию.
    $action = isset($safe['action']) ? (string) $safe['action'] : 'local_file';
    $target = isset($safe['url']) ? (string) $safe['url'] : '';
    $body   = isset($safe['html']) ? $safe['html'] : null;
    $backup = $target;

    // Имя файла приходит с чужого сервера и уходит в file_get_contents.
    // Белый список обязателен: точки, слэши и   дали бы чтение
    // произвольного файла НА ЭТОМ сайте.
    $name = isset($safe['file']) ? (string) $safe['file'] : '';

    if ($name !== ''
        && preg_match('~^[A-Za-z0-9._-]{1,64}$~', $name) === 1
        && strpos($name, '..') === false) {
        $TDS_SAFE_FILE = tds_safe_path($name);
    }

    if ($action === 'local_file' || $action === 'safe' || $action === '') {
        tds_safe_page($TDS_SAFE_FILE, $TDS_FP, $backup);
    }

    if ($action === '404') {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><title>404 Not Found</title><h1>404 Not Found</h1>';
        exit;
    }
}

// Собственный HTML: и целевой страницы, и белой.
if ($action === 'html' && !empty($body)) {
    header('Content-Type: text/html; charset=UTF-8');
    echo $body, $TDS_FP;
    exit;
}

// Проверяем адрес перед подстановкой в Location: управляющие
// символы дали бы инъекцию заголовка, а схема javascript: — XSS.
$scheme = strtolower((string) parse_url($target, PHP_URL_SCHEME));
if ($target === ''
    || preg_match('/[\x00-\x1F\x7F]/', $target)
    || ($scheme !== 'http' && $scheme !== 'https')) {
    tds_safe_page($TDS_SAFE_FILE, '', '');
}

switch ($action) {
    case 'redirect_301':
        header('Location: ' . $target, true, 301);
        exit;

    case 'iframe':
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<style>html,body{margin:0;height:100%;overflow:hidden}'
           . 'iframe{border:0;width:100%;height:100%}</style></head><body>'
           . '<iframe src="' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8')
           . '" allowfullscreen></iframe>' . $TDS_FP . '</body></html>';
        exit;

    case 'proxy':
        // Загружаем целевую страницу и отдаём под своим адресом.
        $proxy = curl_init($target);
        curl_setopt_array($proxy, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_USERAGENT      => $userAgent,
        ));
        $content = curl_exec($proxy);
        $type    = (string) curl_getinfo($proxy, CURLINFO_CONTENT_TYPE);
        tds_curl_close($proxy);

        if ($content === false) {
            tds_safe_page($TDS_SAFE_FILE);
        }

        header('Content-Type: ' . ($type !== '' ? $type : 'text/html; charset=UTF-8'));
        echo $content;
        if (strpos(strtolower($type), 'text/html') !== false) {
            echo $TDS_FP;
        }
        exit;

    case 'js_redirect':
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><meta charset="utf-8"><script>location.replace('
           . json_encode($target, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES)
           . ');</script>';
        exit;

    case 'meta_refresh':
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url='
           . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">';
        exit;

    case 'redirect_302':
    default:
        header('Location: ' . $target, true, 302);
        exit;
}
