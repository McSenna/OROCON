/**
 * Date and time helpers.
 *
 * Storage is UTC (every timestamp column is timestamptz). Resident-facing
 * scheduling is Asia/Manila wall-clock time, as the legacy workflow required,
 * so appointment dates and slot times are handled as plain calendar strings in
 * that zone and never as timezone-shifted Date objects.
 */
import { env } from "../config/env.ts";

const MANILA = env.timezone;

const dateFormatter = new Intl.DateTimeFormat("en-CA", {
  timeZone: MANILA,
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

const timeFormatter = new Intl.DateTimeFormat("en-GB", {
  timeZone: MANILA,
  hour: "2-digit",
  minute: "2-digit",
  second: "2-digit",
  hour12: false,
});

/** Today's calendar date in Manila, as YYYY-MM-DD. */
export function manilaDate(at: Date = new Date()): string {
  return dateFormatter.format(at);
}

/** The current Manila wall-clock time, as HH:MM:SS. */
export function manilaTime(at: Date = new Date()): string {
  // en-GB with hour12:false can render midnight as "24:00:00".
  return timeFormatter.format(at).replace(/^24:/, "00:");
}

export function manilaNow(at: Date = new Date()): { date: string; time: string } {
  return { date: manilaDate(at), time: manilaTime(at) };
}

/** ISO weekday for a calendar date: 1 = Monday … 7 = Sunday. */
export function isoWeekday(date: string): number {
  const [y, m, d] = date.split("-").map(Number);
  const day = new Date(Date.UTC(y, m - 1, d)).getUTCDay();
  return day === 0 ? 7 : day;
}

/** The barangay office is closed on Sundays. */
export function isSunday(date: string): boolean {
  return isoWeekday(date) === 7;
}

/** Calendar arithmetic on YYYY-MM-DD, free of timezone drift. */
export function addDays(date: string, days: number): string {
  const [y, m, d] = date.split("-").map(Number);
  const shifted = new Date(Date.UTC(y, m - 1, d + days));
  return `${shifted.getUTCFullYear()}-${String(shifted.getUTCMonth() + 1).padStart(2, "0")}-${String(
    shifted.getUTCDate(),
  ).padStart(2, "0")}`;
}

/** Seconds since midnight for an HH:MM:SS value. */
export function timeToSeconds(time: string): number {
  const [h, m, s] = time.split(":").map(Number);
  return h * 3600 + m * 60 + (s || 0);
}

export function secondsToTime(seconds: number): string {
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;
  return [h, m, s].map((v) => String(v).padStart(2, "0")).join(":");
}

export type Slot = { start: string; end: string };

/**
 * Divides working hours into fixed-length slots. A trailing partial slot is
 * dropped: the final slot must end at or before the closing time.
 */
export function generateSlots(start: string, end: string, minutes: number): Slot[] {
  const step = minutes * 60;
  const closing = timeToSeconds(end);
  const slots: Slot[] = [];
  for (let cursor = timeToSeconds(start); cursor + step <= closing; cursor += step) {
    slots.push({ start: secondsToTime(cursor), end: secondsToTime(cursor + step) });
  }
  return slots;
}

/** True when two half-open [start, end) intervals overlap. */
export function overlaps(a: Slot, b: { start_time: string; end_time: string }): boolean {
  return a.start < b.end_time && b.start_time < a.end;
}

/** True when `date` is before today in Manila. */
export function isPastDate(date: string, now = manilaNow()): boolean {
  return date < now.date;
}

/** Validates an HH:MM:SS clock value. */
export function isValidTime(value: string): boolean {
  return /^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/.test(value);
}

/** Formats a timestamp for a resident-facing message, in Manila time. */
export function formatManilaTimestamp(at: Date): string {
  return new Intl.DateTimeFormat("en-PH", {
    timeZone: MANILA,
    dateStyle: "medium",
    timeStyle: "short",
  }).format(at);
}

/** Renders HH:MM:SS as a 12-hour label, e.g. "1:30 PM". */
export function formatSlotLabel(time: string): string {
  const [h, m] = time.split(":").map(Number);
  const suffix = h >= 12 ? "PM" : "AM";
  const hour12 = h % 12 === 0 ? 12 : h % 12;
  return `${hour12}:${String(m).padStart(2, "0")} ${suffix}`;
}
