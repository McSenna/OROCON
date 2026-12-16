import { sendEmail, otpEmail } from "./src/services/mailService.ts";
import { env } from "./src/config/env.ts";

const to = process.argv[2];
if (!to) throw new Error("usage: send-otp-probe.ts <email>");

const code = String(Math.floor(100000 + Math.random() * 900000));
console.log(`provider=${env.mail.provider} from="${env.mail.from}" to=${to}`);

const outcome = await sendEmail({ to, ...otpEmail(code, "registration", 10) });
console.log(`state=${outcome.state}`);
console.log(`providerResponse=${outcome.providerResponse}`);
if (outcome.state === "accepted") console.log(`code sent: ${code}`);
