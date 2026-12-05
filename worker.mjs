// При каждом запросе HTML выбираем вариант заново.
const previewSite = "newswires.pics";

export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    const error = (status, message) => new Response(request.method === "HEAD" ? null : message, {
      status, headers: {"Cache-Control":"no-store", "Content-Type":"text/plain; charset=utf-8"}
    });
    if (!["GET","HEAD"].includes(request.method)) return error(405,"Только GET и HEAD");
    const preview = url.hostname.endsWith(".workers.dev") ||
      ["localhost","127.0.0.1","[::1]"].includes(url.hostname);
    const site = preview ? previewSite : url.hostname;
    const page = url.pathname === "/" || url.pathname === "/index.html";
    let mode;
    if (page) {
      const bit = crypto.getRandomValues(new Uint8Array(1))[0] & 1;
      mode = bit === 0 ? "user" : "bot";
      url.pathname = "/" + site + "/" + mode + "/index.html";
    } else {
      // Путь к стилям уже указан в HTML. Для ресурсов повторного выбора нет.
      const match = url.pathname.match(/^\/(user|bot)\/assets\/(?:[a-zA-Z0-9_-]+\/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.(?:css|js|jpg|jpeg|png|webp|svg|ico|woff2)$/i);
      if (!match) return error(404,"Страница не найдена");
      mode = match[1];
      url.pathname = "/" + site + url.pathname;
    }
    url.search = "";
    const file = await env.ASSETS.fetch(new Request(url, { method: request.method }));
    if (file.status === 404) return error(404,"Файл не найден");
    const headers = new Headers(file.headers);
    headers.set("Cache-Control","no-store");
    headers.set("X-Demo-Mode",mode);
    headers.set("X-Robots-Tag","noindex");
    return new Response(request.method === "HEAD" ? null : file.body,{status:file.status,headers});
  }
};
