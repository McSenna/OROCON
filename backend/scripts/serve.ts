// Runs the API on a local port for development.
//
// In production the app is served by the Neon Functions runtime, which hands
// the exported Hono app a Fetch-API Request directly. This script does the same
// thing on a plain Node HTTP server, so the web dashboard and the Expo app can
// both be pointed at http://localhost:5000 while working offline. It adds no
// dependency and is not used in production.
//
// Usage: node --env-file=.env scripts/serve.ts
import { createServer, type IncomingMessage, type ServerResponse } from "node:http";
import { Readable } from "node:stream";
import { app } from "../src/app.ts";
import { closeDatabase } from "../src/database/pool.ts";
import { env } from "../src/config/env.ts";

if (env.isProduction) {
  throw new Error(
    "scripts/serve.ts is a development server. In production the Neon Functions runtime serves src/index.ts.",
  );
}

/** Node request -> Fetch Request, streaming the body rather than buffering it. */
function toRequest(req: IncomingMessage): Request {
  const host = req.headers.host ?? `localhost:${env.port}`;
  const url = new URL(req.url ?? "/", `http://${host}`);

  const headers = new Headers();
  for (const [name, value] of Object.entries(req.headers)) {
    if (value === undefined) continue;
    if (Array.isArray(value)) for (const v of value) headers.append(name, v);
    else headers.set(name, value);
  }

  const hasBody = req.method !== "GET" && req.method !== "HEAD";
  return new Request(url, {
    method: req.method,
    headers,
    // An upload (a selfie, an ID photo, a complaint image) can be megabytes;
    // streaming keeps it out of memory until the handler reads it.
    body: hasBody ? (Readable.toWeb(req) as ReadableStream) : undefined,
    ...(hasBody ? { duplex: "half" } : {}),
  } as RequestInit);
}

async function writeResponse(response: Response, res: ServerResponse): Promise<void> {
  const headers: Record<string, string | string[]> = {};
  for (const [name, value] of response.headers) {
    headers[name] = name.toLowerCase() === "set-cookie" ? response.headers.getSetCookie() : value;
  }
  res.writeHead(response.status, headers);

  if (!response.body) {
    res.end();
    return;
  }
  for await (const chunk of response.body as unknown as AsyncIterable<Uint8Array>) {
    res.write(chunk);
  }
  res.end();
}

const server = createServer((req, res) => {
  void (async () => {
    try {
      await writeResponse(await app.fetch(toRequest(req)), res);
    } catch (err) {
      // The app's own error handler covers anything thrown inside a route; this
      // only catches a failure in the adapter itself.
      console.error("[serve] adapter failure", err);
      if (!res.headersSent) res.writeHead(500, { "Content-Type": "application/json" });
      res.end(JSON.stringify({ success: false, message: "The request could not be completed.", data: {} }));
    }
  })();
});

server.listen(env.port, () => {
  console.log(`OroConnect API (development) on http://localhost:${env.port}`);
  console.log(`allowed browser origins: ${env.allowedOrigins.join(", ")}`);
});

for (const signal of ["SIGINT", "SIGTERM"] as const) {
  process.on(signal, () => {
    server.close(() => {
      void closeDatabase().then(() => process.exit(0));
    });
  });
}
