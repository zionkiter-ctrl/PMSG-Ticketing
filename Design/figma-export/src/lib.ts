import type { Ticket } from "./types";

export const cx = (...a: (string | false | undefined | null)[]) => a.filter(Boolean).join(" ");
export const uid = () => Math.random().toString(36).slice(2, 9);
export const pad = (n: number, l = 5) => String(n).padStart(l, "0");
export const isoAgo = (h: number) => new Date(Date.now() - h * 3600000).toISOString();
export const isoIn = (h: number) => new Date(Date.now() + h * 3600000).toISOString();
export const nowIso = () => new Date().toISOString();
export const initials = (n: string) =>
  n
    .split(" ")
    .map((w) => w[0])
    .join("")
    .slice(0, 2)
    .toUpperCase();
export const slug = (s: unknown) =>
  String(s)
    .toLowerCase()
    .replace(/[^a-z]+/g, "-")
    .replace(/^-|-$/g, "");

export const fmtDate = (s: string) =>
  new Date(s).toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric" });
export const fmtTime = (s: string) =>
  new Date(s).toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit" });
export const fmtDT = (s: string) => `${fmtDate(s)}, ${fmtTime(s)}`;

export function ago(s: string) {
  const m = Math.max(0, Math.round((Date.now() - new Date(s).getTime()) / 60000));
  if (m < 1) return "Just now";
  if (m < 60) return `${m} min ago`;
  const h = Math.round(m / 60);
  if (h < 24) return `${h} hr ago`;
  const d = Math.round(h / 24);
  return `${d} day${d > 1 ? "s" : ""} ago`;
}

export function duration(ms: number) {
  const a = Math.abs(ms);
  const d = Math.floor(a / 86400000);
  const h = Math.floor((a % 86400000) / 3600000);
  const m = Math.floor((a % 3600000) / 60000);
  if (d > 0) return `${d}d ${h}h`;
  if (h > 0) return `${h}h ${m}m`;
  return `${m}m`;
}

export const ACTIVE: Ticket["status"][] = [
  "Open",
  "Pending Approval",
  "Pending Acceptance",
  "Pending Assignment",
  "Assigned",
  "In Progress",
  "Awaiting User Response",
  "Escalated",
  "Reopened",
];
export const isActive = (t: Ticket) => ACTIVE.includes(t.status);
export const isDone = (t: Ticket) => t.status === "Resolved" || t.status === "Closed";

export type SlaState = {
  label: string;
  tone: "ok" | "warn" | "bad" | "muted";
  breached: boolean;
  atRisk: boolean;
  ms: number | null;
};

export function slaInfo(t: Ticket): SlaState {
  const none = { label: "—", tone: "muted" as const, breached: false, atRisk: false, ms: null };
  if (t.status === "Draft" || t.status === "Rejected") return none;
  if (t.status === "Pending Approval") return { ...none, label: "Not started" };
  if (!t.slaDeadline) return none;
  const dl = new Date(t.slaDeadline).getTime();
  if (isDone(t)) {
    const at = new Date(t.resolvedAt || t.updated).getTime();
    const met = at <= dl;
    return {
      label: met ? "Met" : "Missed",
      tone: met ? "ok" : "bad",
      breached: !met,
      atRisk: false,
      ms: null,
    };
  }
  const ms = dl - Date.now();
  if (ms < 0)
    return { label: `Breached ${duration(ms)}`, tone: "bad", breached: true, atRisk: false, ms };
  const total = dl - new Date(t.created).getTime();
  const risk = ms < 2 * 3600000 || ms / Math.max(total, 1) < 0.2;
  return { label: duration(ms), tone: risk ? "warn" : "ok", breached: false, atRisk: risk, ms };
}

export function download(name: string, mime: string, content: string) {
  const url = URL.createObjectURL(new Blob([content], { type: mime }));
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 500);
}

export const csvCell = (v: unknown) => `"${String(v ?? "").replace(/"/g, '""')}"`;
export const toCSV = (headers: string[], rows: string[][]) =>
  [headers, ...rows].map((r) => r.map(csvCell).join(",")).join("\n");
export const toXLS = (headers: string[], rows: string[][]) =>
  `<html><head><meta charset="utf-8"></head><body><table border="1"><tr>${headers
    .map((h) => `<th>${h}</th>`)
    .join("")}</tr>${rows
    .map((r) => `<tr>${r.map((c) => `<td>${String(c).replace(/</g, "&lt;")}</td>`).join("")}</tr>`)
    .join("")}</table></body></html>`;

export const count = <T>(items: T[], key: (t: T) => string) => {
  const m: Record<string, number> = {};
  items.forEach((i) => {
    const k = key(i);
    m[k] = (m[k] || 0) + 1;
  });
  return m;
};
