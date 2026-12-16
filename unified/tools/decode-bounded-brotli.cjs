'use strict';
// Internal binary pipe only. Never invoke as a user-facing log printer.
const {brotliDecompressSync}=require('node:zlib');
let size=0;const chunks=[];
process.stdin.on('data',chunk=>{size+=chunk.length;if(size>12*1024*1024)process.exit(2);chunks.push(chunk);});
process.stdin.on('end',()=>{try{process.stdout.write(brotliDecompressSync(Buffer.concat(chunks),{maxOutputLength:12*1024*1024}));}catch(error){process.stderr.write(String(error.code || 'DECODE_FAILED'));process.exitCode=3;}});
