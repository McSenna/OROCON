import { defineConfig } from "@neon/config/v1";

/**
 * Neon deployment configuration for the OroConnect backend.
 *
 * Only what the service actually uses is declared here. Neon Auth, the AI
 * Gateway and Realtime are deliberately absent: authentication is handled by
 * this backend against the `users` table (so existing password hashes and
 * `auth_version` keep working), and nothing in the API subscribes to live
 * queries or calls a model provider.
 */
export default defineConfig({
  functions: {
    api: {
      name: "OROCON API",
      source: "./src/index.ts",
      env: {
        // Browser origins allowed to call the API with credentials. A wildcard
        // is never acceptable here: the session cookie travels with the request.
        ALLOWED_ORIGINS: process.env.ALLOWED_ORIGINS ?? "http://localhost:5173",
        // Signs session and CSRF tokens. Required in production; set it in the
        // deployment environment, never in the repository.
        APP_SECRET: { value: process.env.APP_SECRET, required: true },
        NODE_ENV: "production",
        // Mail transport. "brevo" uses Brevo's transactional HTTP API, which
        // works here where outbound SMTP does not.
        MAIL_PROVIDER: process.env.MAIL_PROVIDER ?? "brevo",
        // Envelope sender. Required for the same reason as the key: the
        // fallback address is a .local name that Brevo always refuses, so a
        // deploy without this would fail every send at runtime, silently.
        MAIL_FROM: { value: process.env.MAIL_FROM, required: true },
        MAIL_REPLY_TO: process.env.MAIL_REPLY_TO ?? "",
        MAIL_TIMEOUT_MS: process.env.MAIL_TIMEOUT_MS ?? "10000",
        // Brevo transactional API key. Required: a deployment that cannot send
        // mail cannot deliver a one-time code, so it must fail at deploy time
        // rather than at the first resident who tries to register.
        BREVO_API_KEY: { value: process.env.BREVO_API_KEY, required: true },
      },
    },
  },
  buckets: {
    // Resident uploads: selfies, government ID images, complaint photos and
    // generated documents. Private, always — these are read back only through
    // an authenticated route that re-checks who is asking.
    oroconnect: { access: "private" },
  },
  // Branch policy: per-branch tuning
  branch: (branch) => {
    if (branch.isDefault) {
      // Default branch: no overrides, uses project defaults
      return {};
    }
    if (!branch.exists) {
      // New non-default branches auto-expire, so a development branch created
      // with `neon checkout <name>` does not linger.
      return { ttl: "7d" };
    }
    return {};
  },
});
