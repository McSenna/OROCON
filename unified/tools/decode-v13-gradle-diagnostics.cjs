'use strict';
// Streaming decompression and fixed compiler-line extraction. Never output raw logs.
const {createBrotliDecompress}=require('node:zlib');
let compressed=0,bytes=0,buffer='',entries=0,context=0;
const diagnostics=[];
function inspect(line){
 let entry;try{entry=JSON.parse(line);}catch{return;}
 entries++;
 const message=String(entry.msg||entry.message||'');
 for(let value of message.split('\n')){
  value=value.replace(/\x1b\[[0-9;]*m/g,'');
  if(value.startsWith('* What went wrong:'))context=12;
  if(context>0||/^(e: |error:|Execution failed for task|> Task .*FAILED|> Compilation error|FAILURE: Build failed|BUILD FAILED|Caused by:)/.test(value)||/Unresolved reference|Cannot access class|Could not resolve|Could not find|Conflicting overloads|incompatible version|Duplicate class/.test(value)){
   value=value.replace(/https?:\/\/\S+/g,'[URL REDACTED]').replace(/(token|password|secret|authorization|cookie)\s*[:=]\s*\S+/ig,'$1=[REDACTED]').slice(0,1600);
   if(diagnostics.length<120&&!diagnostics.includes(value))diagnostics.push(value);
  }
  if(context>0)context--;
 }
}
const decoder=createBrotliDecompress();
process.stdin.on('data',c=>{compressed+=c.length;if(compressed>16*1024*1024)process.exit(2);});
decoder.on('data',chunk=>{
 bytes+=chunk.length;if(bytes>128*1024*1024)process.exit(3);
 buffer+=chunk.toString('utf8');let i;
 while((i=buffer.indexOf('\n'))!==-1){inspect(buffer.slice(0,i));buffer=buffer.slice(i+1);}
 if(buffer.length>4*1024*1024)process.exit(4);
});
decoder.on('end',()=>{if(buffer)inspect(buffer);process.stdout.write(JSON.stringify({diagnostics,entries,bytes,compressed}));});
decoder.on('error',()=>{process.stderr.write('STREAM_DECODE_FAILED');process.exitCode=5;});
process.stdin.pipe(decoder);
