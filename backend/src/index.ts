/**
 * Neon Functions entry point for the OroConnect API.
 *
 * Everything the service does is assembled in app.ts; this file exists so the
 * runtime has a default export to serve, and so the single module-scope
 * connection pool is attached to the function's lifecycle exactly once.
 */
import { app } from "./app.ts";

export default app;
