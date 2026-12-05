import worker from "./worker.mjs";
import assert from "node:assert/strict";
import {readFile} from "node:fs/promises";
const files=new Map();
const env={ASSETS:{async fetch(req){
  const path=new URL(req.url).pathname;
  if(!files.has(path)) files.set(path,await readFile(new URL("./sites"+path,import.meta.url),"utf8"));
  return new Response(files.get(path));
}}};
for(const host of ["newswires.pics","honchar.homes","mode-demo.example.workers.dev"]){
  const site=host.endsWith(".dev")?"newswires.pics":host;
  const get=(path,method="GET")=>worker.fetch(new Request("https://"+host+path,{method}),env);
  const counts={user:0,bot:0};
  for(let i=0;i<1000;i++){
    const res=await get(i%2 ? "/" : "/index.html");
    const m=res.headers.get("x-demo-mode");
    assert.ok(m==="user"||m==="bot");
    counts[m]++;
    const html=await res.text();
    assert.ok(html.includes("sites/"+site+"/"+m+"/index.html"));
    assert.equal(res.headers.get("cache-control"),"no-store");
    const css=await get(html.match(/href="([^"]+\.css)"/)[1]);
    assert.equal(css.headers.get("x-demo-mode"),m);
    assert.ok((await css.text()).includes(m==="user"?"#005f57":"#6535ac"));
  }
  assert.ok(counts.user && counts.bot);
  assert.equal((await get("/","HEAD")).body,null);
  assert.equal((await get("/","POST")).status,405);
  assert.equal((await get("/user/index.html")).status,404);
  console.log(host,counts);
}
