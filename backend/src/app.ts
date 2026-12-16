/**
 * The HTTP application.
 *
 * Built here and exported so tests can drive it without starting a server, and
 * so index.ts stays a thin entry point for the Neon Functions runtime.
 */
import { Hono } from "hono";
import { cors } from "hono/cors";
import { env } from "./config/env.ts";
import { errorHandler, notFoundHandler, securityHeaders } from "./middleware/security.ts";
import type { AppEnv } from "./middleware/auth.ts";
import { registerRoutes } from "./routes.ts";

export function createApp(): Hono<AppEnv> {
  const app = new Hono<AppEnv>();

  /**
   * CORS with credentials, so the browser sends the session cookie.
   *
   * The origin list is explicit: a wildcard is not permitted with credentials,
   * and would let any site drive a signed-in resident's session.
   */
  app.use(
    "*",
    cors({
      origin: (origin) => (env.allowedOrigins.includes(origin) ? origin : null),
      credentials: true,
      allowHeaders: ["Content-Type", "Authorization", "X-CSRF-Token"],
      allowMethods: ["GET", "HEAD", "POST", "PUT", "PATCH", "DELETE", "OPTIONS"],
      exposeHeaders: [
        "X-Oroconnect-Document-State",
        "X-Oroconnect-Issue-Date",
        "X-Oroconnect-Row-Count",
      ],
      maxAge: 600,
    }),
  );

  app.use("*", securityHeaders);

  // Errors become safe JSON here; no stack trace, SQL statement or credential
  // ever reaches a response.
  app.onError(errorHandler);
  app.notFound(notFoundHandler);

  registerRoutes(app);

  return app;
}

export const app = createApp();
