import http from "node:http";
import {readFile} from "node:fs/promises";
import worker from "./worker.mjs";
const env={ASSETS:{async fetch(req){
  const path=new URL(req.url).pathname;
  try {
    const bytes=await readFile(new URL("./sites"+path,import.meta.url));
    return new Response(bytes,{headers:{"Content-Type":path.endsWith(".css")?"text/css":"text/html; charset=utf-8"}});
  } catch {return new Response(null,{status:404})}
}}};
http.createServer(async(req,res)=>{
  const request=new Request("http://127.0.0.1:8789"+req.url,{method:req.method});
  const result=await worker.fetch(request,env);
  res.writeHead(result.status,Object.fromEntries(result.headers));
  res.end(Buffer.from(await result.arrayBuffer()));
}).listen(8789,"127.0.0.1",()=>console.log("http://127.0.0.1:8789"));
