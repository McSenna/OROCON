const key = process.env.BREVO_API_KEY ?? "";
if (!key) throw new Error("BREVO_API_KEY not set");
const h = { "api-key": key, accept: "application/json" };

async function get(path: string): Promise<unknown> {
  const res = await fetch(`https://api.brevo.com/v3${path}`, { headers: h });
  const text = await res.text();
  if (!res.ok) return { httpStatus: res.status, body: text.slice(0, 400) };
  try { return JSON.parse(text); } catch { return { unparseable: text.slice(0, 200) }; }
}

console.log("=== verified senders ===");
const senders = (await get("/senders")) as { senders?: Array<Record<string, unknown>> };
for (const s of senders.senders ?? []) {
  console.log(`  ${s.email}  active=${s.active}  name=${s.name}  id=${s.id}`);
}
if (!senders.senders) console.log(JSON.stringify(senders).slice(0, 400));

console.log("\n=== recent events for catc.valladolid@gmail.com ===");
const ev = (await get("/smtp/statistics/events?email=catc.valladolid%40gmail.com&limit=25")) as {
  events?: Array<Record<string, unknown>>;
};
for (const e of ev.events ?? []) {
  console.log(`  ${e.date}  ${e.event}  from=${e.from}  reason=${e.reason ?? ""}  msg=${e.messageId}`);
}
if (!ev.events) console.log(JSON.stringify(ev).slice(0, 600));

console.log("\n=== account ===");
const acct = (await get("/account")) as Record<string, unknown>;
console.log(JSON.stringify(acct.plan ?? acct).slice(0, 500));
