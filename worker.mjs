export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    if (url.pathname === '/go' || url.pathname === '/go/') {
      return new Response(null, {status:302,headers:{Location:'/user/', 'Cache-Control':'no-store'}});
    }
    return env.ASSETS.fetch(request);
  }
};
