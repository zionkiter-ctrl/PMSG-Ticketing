import { useState } from "react";
import { AlertOctagon, AlertTriangle, CheckCircle2, ClipboardCheck, Clock, Flag, Inbox, Layers, Megaphone, RefreshCw, Send, ShieldCheck, TicketCheck, Timer, UserPlus, Zap } from "lucide-react";
import { useStore } from "../store";
import {
  ActionMenu,
  Avatar,
  Badge,
  BarChart,
  Col,
  DataTable,
  Donut,
  Empty,
  FormFields,
  FormModal,
  HBars,
  LineChart,
  Modal,
  PageHeader,
  Panel,
  StatCard,
  StatGrid,
  Tabs,
  Timeline,
  useForm,
  type Field,
} from "../ui";
import { PRIORITIES, SlaCell, TicketTable, useOpen, useTicketModals } from "./Tickets";
import { ago, count, fmtDT, fmtDate, isActive, isDone, slaInfo } from "../lib";
import { DAILY, MONTHLY, SKILLS } from "../seed";
import type { Ticket } from "../types";

const useAll = () => {
  const { db } = useStore();
  return db.tickets.filter((t) => t.status !== "Draft");
};
const unassigned = (t: Ticket) => !t.technician && ["Open", "Pending Assignment"].includes(t.status);
const SKILL_FOR: Record<string, string> = { Network: "Networking", Hardware: "Hardware repair", Printer: "Printers & peripherals", Software: "Windows & Microsoft 365", Email: "Email systems", Security: "Cybersecurity", "Account Access": "Identity & access", "System/Application": "ERP / Applications" };

export function AdminDashboard() {
  const { db, go } = useStore();
  const open = useOpen();
  const all = useAll();
  const act = all.filter(isActive);
  const breached = act.filter((t) => slaInfo(t).breached);
  const withSla = all.filter((t) => t.slaDeadline);
  const compliance = withSla.length ? Math.round((withSla.filter((t) => !slaInfo(t).breached).length / withSla.length) * 100) : 100;
  const deptCount = count(all, (t) => t.department);
  const cat = count(all, (t) => t.category);
  const pri = count(all, (t) => t.priority);
  const sts = count(all, (t) => t.status);
  const recent = [...all].sort((a, b) => b.created.localeCompare(a.created)).slice(0, 5);
  const urgent = act.filter((t) => ["Critical", "High"].includes(t.priority)).sort((a, b) => PRIORITIES.indexOf(a.priority) - PRIORITIES.indexOf(b.priority)).slice(0, 5);
  const attention = act
    .map((t) => ({ t, why: slaInfo(t).breached ? "SLA breached" : t.status === "Escalated" ? "Escalated" : unassigned(t) && Date.now() - new Date(t.created).getTime() > 7200000 ? "Unassigned > 2h" : t.status === "Pending Approval" && Date.now() - new Date(t.created).getTime() > 24 * 3600000 ? "Approval overdue" : "" }))
    .filter((x) => x.why)
    .slice(0, 6);
  return (
    <>
      <PageHeader eyebrow="Operations overview" title="IT service management dashboard" desc="Monitor ticket volume, workload, approvals and SLA performance across all departments." actions={<button className="btn btn--primary" onClick={() => go("assignment")}><UserPlus size={16} /> Assign tickets</button>} />
      <StatGrid>
        <StatCard label="Total tickets" value={all.length} detail={`${act.length} active`} icon={TicketCheck} onClick={() => go("all-tickets")} />
        <StatCard label="New tickets" value={all.filter((t) => t.status === "Open").length} icon={Inbox} tone="cyan" onClick={() => go("queue")} />
        <StatCard label="Unassigned tickets" value={all.filter(unassigned).length} detail="Waiting for assignment" icon={UserPlus} tone="amber" onClick={() => go("unassigned")} />
        <StatCard label="In progress" value={all.filter((t) => t.status === "In Progress").length} icon={RefreshCw} tone="violet" onClick={() => go("queue")} />
        <StatCard label="Pending approvals" value={all.filter((t) => t.status === "Pending Approval").length} icon={ClipboardCheck} tone="amber" onClick={() => go("approvals")} />
        <StatCard label="Escalated tickets" value={all.filter((t) => t.status === "Escalated").length} icon={Zap} tone="red" onClick={() => go("escalation")} />
        <StatCard label="SLA breaches" value={breached.length} detail="Active tickets overdue" icon={AlertTriangle} tone="red" onClick={() => go("sla-monitoring")} />
        <StatCard label="Resolved tickets" value={all.filter((t) => t.status === "Resolved").length} detail={`${all.filter((t) => t.status === "Closed").length} closed`} icon={CheckCircle2} tone="green" onClick={() => go("history")} />
      </StatGrid>
      <div className="grid-2-1">
        <Panel title="Ticket volume trends" desc="Created vs resolved, last 14 days (sample data)"><LineChart labels={DAILY.labels} series={[{ name: "Created", color: "#2563eb", values: DAILY.created }, { name: "Resolved", color: "#16a34a", values: DAILY.resolved }]} /></Panel>
        <Panel title="SLA compliance rate">
          <div className="gauge">
            <Donut center={`${compliance}%`} label="On target" data={[{ name: "Within SLA", value: compliance, color: "#16a34a" }, { name: "Breached", value: 100 - compliance, color: "#dc2626" }]} />
          </div>
        </Panel>
      </div>
      <div className="grid-3">
        <Panel title="Tickets by department"><BarChart labels={Object.keys(deptCount).map((d) => d.split(" ")[0])} series={[{ name: "Tickets", color: "#2563eb", values: Object.values(deptCount) }]} height={190} /></Panel>
        <Panel title="Tickets by category"><HBars data={Object.entries(cat).map(([label, value]) => ({ label, value }))} /></Panel>
        <Panel title="Tickets by priority"><Donut center={all.length} data={PRIORITIES.map((p, i) => ({ name: p, value: pri[p] || 0, color: ["#dc2626", "#f97316", "#f59e0b", "#16a34a"][i] }))} /></Panel>
      </div>
      <div className="grid-3">
        <Panel title="Ticket status distribution"><Donut center={all.length} data={Object.entries(sts).map(([name, value]) => ({ name, value }))} /></Panel>
        <Panel title="Monthly resolution trends"><BarChart labels={MONTHLY.labels} series={[{ name: "Created", color: "#2563eb", values: MONTHLY.created }, { name: "Resolved", color: "#16a34a", values: MONTHLY.resolved }]} height={190} /></Panel>
        <Panel title="Technician workload" desc="Active tickets per technician"><HBars max={8} data={db.techs.map((t) => ({ label: t.name, value: db.tickets.filter((x) => x.technician === t.name && isActive(x)).length }))} /></Panel>
      </div>
      <div className="grid-2">
        <Panel title="Urgent tickets" actions={<button className="link-btn" onClick={() => go("all-tickets")}>View all</button>}>
          {urgent.map((t) => <button key={t.id} className="deadline" onClick={() => open(t.id, "dashboard")}><span className="mono link">{t.id}</span><b>{t.subject}</b><Badge>{t.priority}</Badge><SlaCell t={t} /></button>)}
        </Panel>
        <Panel title="Tickets requiring attention">
          {attention.length === 0 && <Empty icon={CheckCircle2} title="Nothing needs attention" />}
          {attention.map(({ t, why }) => <button key={t.id} className="deadline" onClick={() => open(t.id, "dashboard")}><span className="mono link">{t.id}</span><b>{t.subject}</b><Badge tone={why === "SLA breached" ? "critical" : "pending"}>{why}</Badge></button>)}
        </Panel>
      </div>
      <div className="grid-2">
        <Panel title="Recent tickets" flush>
          <table className="plain-table"><thead><tr><th>Ticket</th><th>Subject</th><th>Priority</th><th>Status</th></tr></thead><tbody>
            {recent.map((t) => <tr key={t.id} className="clickable" onClick={() => open(t.id, "dashboard")}><td className="mono link">{t.id}</td><td>{t.subject}</td><td><Badge>{t.priority}</Badge></td><td><Badge>{t.status}</Badge></td></tr>)}
          </tbody></table>
        </Panel>
        <Panel title="Recent administrative activities" actions={<button className="link-btn" onClick={() => go("audit")}>Audit logs</button>}>
          <ul className="activity activity--compact">
            {db.audit.slice(0, 6).map((a) => <li key={a.id}><div className="activity__row"><span><b>{a.action}</b><small>{a.user} · {a.record}</small></span><time>{ago(a.time)}</time></div></li>)}
          </ul>
        </Panel>
      </div>
    </>
  );
}

export function AllTickets() {
  const all = useAll();
  return (
    <>
      <PageHeader eyebrow="Overview" title="All tickets" desc="Central ticket database with advanced filters, bulk assignment and exports." />
      <TicketTable rows={all} variant="itg" from="all-tickets" exportName="all-tickets" bulk />
    </>
  );
}

const COLUMNS: [string, string][] = [
  ["New", "Open"],
  ["Pending Approval", "Pending Approval"],
  ["Pending Assignment", "Pending Assignment"],
  ["Assigned", "Assigned"],
  ["In Progress", "In Progress"],
  ["Awaiting User Response", "Awaiting User Response"],
  ["Escalated", "Escalated"],
  ["Resolved", "Resolved"],
  ["Closed", "Closed"],
];

export function TicketQueue() {
  const { db } = useStore();
  const open = useOpen();
  const m = useTicketModals();
  const [pri, setPri] = useState("All priorities");
  const [q, setQ] = useState("");
  const all = useAll().filter((t) => (pri === "All priorities" || t.priority === pri) && `${t.id} ${t.subject} ${t.employee}`.toLowerCase().includes(q.toLowerCase()));
  void db;
  return (
    <>
      <PageHeader eyebrow="Overview" title="Ticket queue" desc="Every ticket by lifecycle stage. Use the card menu to assign, escalate or move a ticket." />
      <div className="board-tools">
        <div className="search"><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Filter board…" aria-label="Filter board" /></div>
        <select className="select-inline" value={pri} onChange={(e) => setPri(e.target.value)} aria-label="Priority filter">{["All priorities", ...PRIORITIES].map((p) => <option key={p}>{p}</option>)}</select>
      </div>
      <div className="board">
        {COLUMNS.map(([label, status]) => {
          const items = all.filter((t) => t.status === status);
          return (
            <section key={label} className="lane lane--board">
              <header>{label}<i>{items.length}</i></header>
              {items.map((t) => (
                <div key={t.id} className="lane-card" role="button" tabIndex={0} onClick={() => open(t.id, "queue")} onKeyDown={(e) => e.key === "Enter" && open(t.id, "queue")}>
                  <div className="lane-card__top"><span className="mono link">{t.id}</span><span onClick={(e) => e.stopPropagation()}>
                    <ActionMenu items={[
                      { label: t.technician ? "Reassign" : "Assign", icon: UserPlus, onClick: () => m.assign([t]), hidden: !isActive(t) || t.status === "Pending Approval" },
                      { label: "Change status", icon: RefreshCw, onClick: () => m.status(t), hidden: !isActive(t) },
                      { label: "Escalate", icon: Zap, onClick: () => m.escalate(t), hidden: !["Assigned", "In Progress", "Awaiting User Response"].includes(t.status) },
                      { label: "Close ticket", icon: CheckCircle2, onClick: () => m.close(t), hidden: t.status !== "Resolved" },
                      { label: "Open details", onClick: () => open(t.id, "queue") },
                    ]} /></span></div>
                  <b>{t.subject}</b>
                  <small>{t.employee} · {t.department}</small>
                  <div className="lane-card__foot"><Badge>{t.priority}</Badge>{t.technician ? <Avatar name={t.technician} size={22} /> : <span className="muted">Unassigned</span>}</div>
                </div>
              ))}
              {items.length === 0 && <p className="muted">No tickets</p>}
            </section>
          );
        })}
      </div>
      {m.node}
    </>
  );
}

export function UnassignedTickets() {
  const rows = useAll().filter(unassigned);
  const m = useTicketModals();
  const open = useOpen();
  const cols: Col<Ticket>[] = [
    { key: "id", label: "Ticket ID", sort: (t) => t.id, render: (t) => <b className="mono link">{t.id}</b> },
    { key: "emp", label: "Employee", sort: (t) => t.employee, render: (t) => <span className="person"><Avatar name={t.employee} size={26} />{t.employee}</span> },
    { key: "dept", label: "Department", sort: (t) => t.department, render: (t) => t.department },
    { key: "subj", label: "Subject", sort: (t) => t.subject, render: (t) => <span className="cell-main">{t.subject}<small>{t.requestType}</small></span> },
    { key: "cat", label: "Category", sort: (t) => t.category, render: (t) => t.category },
    { key: "pri", label: "Priority", sort: (t) => PRIORITIES.indexOf(t.priority), text: (t) => t.priority, render: (t) => <Badge>{t.priority}</Badge> },
    { key: "wait", label: "Waiting", sort: (t) => t.created, text: (t) => ago(t.created), render: (t) => <span className="muted">{ago(t.created)}</span> },
    { key: "sla", label: "SLA", sort: (t) => t.slaDeadline || "", text: (t) => slaInfo(t).label, render: (t) => <SlaCell t={t} /> },
    { key: "actions", label: "Actions", render: (t) => <div className="row-actions" onClick={(e) => e.stopPropagation()}><button className="btn btn--primary btn--sm" onClick={() => m.assign([t])}><UserPlus size={14} /> Assign</button><ActionMenu items={[{ label: "Change priority", icon: Flag, onClick: () => m.priority(t) }, { label: "Open details", onClick: () => open(t.id, "unassigned") }]} /></div> },
  ];
  return (
    <>
      <PageHeader eyebrow="Overview" title="Unassigned tickets" desc="Tickets without a technician. Select several to assign them together." />
      <StatGrid cols={3}><StatCard label="Waiting for assignment" value={rows.length} icon={Inbox} tone="amber" /><StatCard label="Critical / high" value={rows.filter((t) => ["Critical", "High"].includes(t.priority)).length} icon={AlertTriangle} tone="red" /><StatCard label="Oldest waiting" value={rows.length ? ago(rows.map((t) => t.created).sort()[0]) : "—"} icon={Clock} /></StatGrid>
      <DataTable rows={rows} cols={cols} exportName="unassigned-tickets" searchText={(t) => `${t.id} ${t.subject} ${t.employee} ${t.department}`} onRowClick={(t) => open(t.id, "unassigned")} bulk={[{ label: "Assign selected", icon: UserPlus, onClick: (ids) => m.assign(rows.filter((t) => ids.includes(t.id))) }]} emptyTitle="No unassigned tickets" emptyText="Every active ticket has a technician." defaultSort={{ key: "pri", dir: "asc" }} filters={[{ key: "pri", label: "Priority", options: ["All", ...PRIORITIES], match: (t, v) => t.priority === v }, { key: "cat", label: "Category", options: ["All", ...Array.from(new Set(rows.map((t) => t.category)))], match: (t, v) => t.category === v }]} />
      {m.node}
    </>
  );
}

function AssignForm({ t, onDone }: { t: Ticket; onDone: () => void }) {
  const s = useStore();
  const { db, toast } = s;
  const load = (n: string) => db.tickets.filter((x) => x.technician === n && isActive(x)).length;
  const need = SKILL_FOR[t.category];
  const opts = [...db.techs].filter((x) => x.status === "Active").sort((a, b) => Number(b.skills.includes(need)) - Number(a.skills.includes(need))).map((x) => `${x.name} — ${load(x.name)} active${x.skills.includes(need) ? " · skill match" : ""}`);
  const fields: Field[] = [
    { name: "skills", label: "Required skills", type: "chips", options: SKILLS },
    { name: "technician", label: "Available technician", type: "select", options: opts, required: true },
    { name: "priority", label: "Priority", type: "select", options: PRIORITIES },
    { name: "notes", label: "Assignment notes", type: "textarea", rows: 3 },
  ];
  const form = useForm(fields, { skills: need ? [need] : [], technician: opts[0], priority: t.priority });
  const name = String(form.values.technician || "").split(" — ")[0];
  const sel = db.techs.find((x) => x.name === name);
  return (
    <>
      <div className="mini-card"><div><b>{t.id}</b><Badge>{t.priority}</Badge><Badge>{t.status}</Badge></div><p>{t.subject}</p><small>{t.category} · {t.department} · {t.employee}</small></div>
      <FormFields fields={fields} form={form} />
      {sel && <div className="workload-note"><Avatar name={sel.name} size={26} /><span>{sel.name} currently has <b>{load(sel.name)}</b> active ticket(s) · {sel.availability}</span></div>}
      <div className="form-actions">
        <button className="btn btn--ghost" onClick={onDone}>Clear selection</button>
        <button className="btn btn--primary" onClick={() => { if (!form.validate()) return; const v = form.values; s.assign(t.id, name, `${v.notes}${v.skills.length ? ` Skills: ${v.skills.join(", ")}.` : ""}`.trim(), v.priority); toast(`${t.id} assigned to ${name}.`); onDone(); }}><UserPlus size={15} /> Assign ticket</button>
      </div>
    </>
  );
}

export function TicketAssignment() {
  const { db } = useStore();
  const m = useTicketModals();
  const open = useOpen();
  const all = useAll();
  const un = all.filter(unassigned);
  const [sel, setSel] = useState<string | null>(null);
  const [tab, setTab] = useState("active");
  const t = un.find((x) => x.id === sel);
  const activeAssigned = all.filter((x) => x.technician && isActive(x));
  const overdue = activeAssigned.filter((x) => slaInfo(x).breached);
  const history = all.flatMap((x) => x.timeline.filter((e) => /^Assigned to|Reassigned|took ownership/.test(e.text)).map((e) => ({ ...e, id: x.id, subject: x.subject }))).sort((a, b) => b.time.localeCompare(a.time)).slice(0, 12);
  const rowsFor = (rows: Ticket[]) => (
    <table className="plain-table"><thead><tr><th>Ticket</th><th>Subject</th><th>Technician</th><th>Status</th><th>SLA</th><th /></tr></thead><tbody>
      {rows.map((x) => <tr key={x.id}><td className="mono link" onClick={() => open(x.id, "assignment")}>{x.id}</td><td>{x.subject}</td><td><span className="person"><Avatar name={x.technician} size={22} />{x.technician}</span></td><td><Badge>{x.status}</Badge></td><td><SlaCell t={x} /></td><td><button className="btn btn--secondary btn--sm" onClick={() => m.assign([x])}>Reassign</button></td></tr>)}
      {rows.length === 0 && <tr><td colSpan={6}><Empty title="Nothing to show" /></td></tr>}
    </tbody></table>
  );
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="Ticket assignment" desc="Match unassigned tickets to the right technician using skills and current workload." />
      <StatGrid>
        <StatCard label="Unassigned tickets" value={un.length} icon={Inbox} tone="amber" />
        <StatCard label="Available technicians" value={db.techs.filter((x) => x.status === "Active" && x.availability !== "Away").length} icon={ShieldCheck} tone="green" />
        <StatCard label="Active assignments" value={activeAssigned.length} icon={TicketCheck} />
        <StatCard label="Overdue assignments" value={overdue.length} icon={AlertTriangle} tone="red" />
      </StatGrid>
      <div className="assign-layout">
        <Panel title="Unassigned tickets" desc="Select a ticket to assign it.">
          <div className="pick-list">
            {un.length === 0 && <Empty icon={CheckCircle2} title="All tickets are assigned" />}
            {un.map((x) => <button key={x.id} className={x.id === sel ? "on" : ""} onClick={() => setSel(x.id)}><span className="mono link">{x.id}</span><b>{x.subject}</b><small>{x.category} · {x.department}</small><Badge>{x.priority}</Badge></button>)}
          </div>
        </Panel>
        <Panel title="Assignment" desc={t ? "Review details and choose a technician." : "No ticket selected."} actions={t && <><button className="btn btn--ghost btn--sm" onClick={() => m.priority(t)}><Flag size={14} /> Change priority</button><button className="btn btn--ghost btn--sm" onClick={() => m.escalate(t)}><Zap size={14} /> Escalate</button></>}>
          {t ? <AssignForm key={t.id} t={t} onDone={() => setSel(null)} /> : <Empty icon={UserPlus} title="Select a ticket" text="Choose an unassigned ticket from the list to open the assignment form." />}
        </Panel>
        <Panel title="Technician workload">
          <div className="tech-load">
            {db.techs.filter((x) => x.status === "Active").map((x) => {
              const n = db.tickets.filter((y) => y.technician === x.name && isActive(y)).length;
              return (
                <div key={x.id}>
                  <Avatar name={x.name} size={32} />
                  <div><b>{x.name}</b><small>{x.skills.join(" · ")}</small><div className="bar"><i style={{ width: `${Math.min(100, (n / 8) * 100)}%`, background: n >= 6 ? "#dc2626" : n >= 4 ? "#f59e0b" : "#16a34a" }} /></div></div>
                  <span className="tech-load__n">{n}<small>{x.availability}</small></span>
                </div>
              );
            })}
          </div>
        </Panel>
      </div>
      <Panel flush>
        <Tabs active={tab} onChange={setTab} tabs={[{ id: "active", label: "Active assignments", count: activeAssigned.length }, { id: "overdue", label: "Overdue assignments", count: overdue.length }, { id: "history", label: "Assignment history" }]} />
        <div className="table-scroll">
          {tab === "active" && rowsFor(activeAssigned)}
          {tab === "overdue" && rowsFor(overdue)}
          {tab === "history" && <div className="panel__body"><Timeline events={history.map((h) => ({ time: h.time, actor: h.actor, text: `${h.text} — ${h.id}` }))} /></div>}
        </div>
      </Panel>
      {m.node}
    </>
  );
}

export function EscalationPage() {
  const s = useStore();
  const { db, toast } = s;
  const open = useOpen();
  const m = useTicketModals();
  const [hist, setHist] = useState<string | null>(null);
  const [newEsc, setNewEsc] = useState(false);
  const rows = useAll().filter((t) => t.escalation);
  const active = rows.filter((t) => t.escalation?.status === "Active");
  const cols: Col<Ticket>[] = [
    { key: "id", label: "Ticket", sort: (t) => t.id, render: (t) => <b className="mono link">{t.id}</b> },
    { key: "subj", label: "Subject", sort: (t) => t.subject, render: (t) => <span className="clamp">{t.subject}</span> },
    { key: "reason", label: "Escalation reason", text: (t) => t.escalation!.reason, render: (t) => <span className="clamp">{t.escalation!.reason}</span> },
    { key: "level", label: "Level", sort: (t) => t.escalation!.level, render: (t) => t.escalation!.level },
    { key: "resp", label: "Responsible", sort: (t) => t.escalation!.responsible, render: (t) => t.escalation!.responsible },
    { key: "date", label: "Escalated", sort: (t) => t.escalation!.date, text: (t) => fmtDT(t.escalation!.date), render: (t) => fmtDT(t.escalation!.date) },
    { key: "target", label: "Resolution target", sort: (t) => t.escalation!.target, text: (t) => fmtDate(t.escalation!.target), render: (t) => fmtDate(t.escalation!.target) },
    { key: "st", label: "Escalation status", sort: (t) => t.escalation!.status, text: (t) => t.escalation!.status, render: (t) => <Badge tone={t.escalation!.status === "Active" ? "escalated" : "resolved"}>{t.escalation!.status}</Badge> },
    {
      key: "actions", label: "Actions",
      render: (t) => (
        <div className="row-actions" onClick={(e) => e.stopPropagation()}>
          <button className="btn btn--secondary btn--sm" onClick={() => setHist(t.id)}>History</button>
          <ActionMenu items={[
            { label: "Close escalation", icon: CheckCircle2, onClick: () => { s.deescalate(t.id, "Escalation resolved by ITG Manager"); toast(`Escalation on ${t.id} closed.`); }, hidden: t.escalation!.status !== "Active" },
            { label: "Reassign ticket", icon: UserPlus, onClick: () => m.assign([t]), hidden: !isActive(t) },
            { label: "Open ticket", onClick: () => open(t.id, "escalation") },
          ]} />
        </div>
      ),
    },
  ];
  const eligible = db.tickets.filter((t) => ["Assigned", "In Progress", "Awaiting User Response"].includes(t.status));
  const h = rows.find((t) => t.id === hist);
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="Ticket escalation" desc="Track escalated tickets, responsible personnel and resolution targets." actions={<button className="btn btn--primary" onClick={() => setNewEsc(true)}><Zap size={16} /> Escalate a ticket</button>} />
      <StatGrid>
        <StatCard label="Active escalations" value={active.length} icon={Zap} tone="red" />
        <StatCard label="Critical priority" value={active.filter((t) => t.priority === "Critical").length} icon={AlertOctagon} tone="amber" />
        <StatCard label="Past target date" value={active.filter((t) => new Date(t.escalation!.target).getTime() < Date.now()).length} icon={Clock} tone="violet" />
        <StatCard label="Closed escalations" value={rows.length - active.length} icon={CheckCircle2} tone="green" />
      </StatGrid>
      <DataTable rows={rows} cols={cols} exportName="escalations" searchText={(t) => `${t.id} ${t.subject} ${t.escalation!.reason} ${t.escalation!.responsible}`} onRowClick={(t) => open(t.id, "escalation")} filters={[{ key: "lv", label: "Level", options: ["All", "Level 2 – Subject Matter Expert", "Level 3 – ITG Manager", "Vendor / external support"], match: (t, v) => t.escalation!.level === v }, { key: "es", label: "Status", options: ["All", "Active", "Resolved"], match: (t, v) => t.escalation!.status === v }]} emptyTitle="No escalations" />
      {h && (
        <Modal title="Escalation history" subtitle={`${h.id} · ${h.subject}`} onClose={() => setHist(null)}>
          <Timeline events={h.escalation!.history.map((e) => ({ time: e.time, actor: "", text: e.text }))} />
        </Modal>
      )}
      {newEsc && (
        <FormModal
          title="Escalate a ticket"
          size="lg"
          fields={[
            { name: "ticket", label: "Ticket", type: "select", options: eligible.map((t) => `${t.id} — ${t.subject}`), required: true },
            { name: "level", label: "Escalation level", type: "select", options: ["Level 2 – Subject Matter Expert", "Level 3 – ITG Manager", "Vendor / external support"], required: true },
            { name: "responsible", label: "Responsible personnel", type: "select", options: ["Rafael Villanueva", ...db.techs.map((x) => x.name)], required: true },
            { name: "target", label: "Resolution target date", type: "date", required: true, validate: (v) => (new Date(v) < new Date(new Date().toDateString()) ? "Target date cannot be in the past." : undefined) },
            { name: "reason", label: "Escalation reason", type: "textarea", required: true, minLength: 10 },
          ]}
          submitLabel="Escalate"
          onSubmit={(v) => { const id = String(v.ticket).split(" — ")[0]; s.escalate(id, v as any); toast(`${id} escalated.`); }}
          onClose={() => setNewEsc(false)}
        />
      )}
      {m.node}
    </>
  );
}

export function ApprovalsOverview() {
  const s = useStore();
  const { toast } = s;
  const open = useOpen();
  const [hist, setHist] = useState<string | null>(null);
  const [ovr, setOvr] = useState<Ticket | null>(null);
  const rows = useAll().filter((t) => t.requiresApproval);
  const pending = rows.filter((t) => t.status === "Pending Approval");
  const cols: Col<Ticket>[] = [
    { key: "id", label: "Ticket", sort: (t) => t.id, render: (t) => <b className="mono link">{t.id}</b> },
    { key: "emp", label: "Employee", sort: (t) => t.employee, render: (t) => t.employee },
    { key: "dept", label: "Department", sort: (t) => t.department, render: (t) => t.department },
    { key: "type", label: "Request type", sort: (t) => t.requestType, render: (t) => t.requestType },
    { key: "appr", label: "Approver", sort: (t) => t.pm, render: (t) => t.approval.by || t.pm },
    { key: "stage", label: "Stage", text: (t) => (t.status === "Pending Approval" ? "People Manager" : t.approvalStatus === "Approved" ? "ITG queue" : "Closed"), render: (t) => <Badge tone={t.status === "Pending Approval" ? "pending" : t.approvalStatus === "Approved" ? "approved" : "rejected"}>{t.status === "Pending Approval" ? "Awaiting PM" : t.approvalStatus === "Approved" ? "Approved → ITG" : "Rejected"}</Badge> },
    { key: "st", label: "Approval status", sort: (t) => t.approvalStatus, render: (t) => <Badge>{t.approvalStatus}</Badge> },
    { key: "age", label: "Waiting", sort: (t) => t.created, text: (t) => ago(t.created), render: (t) => <span className="muted">{ago(t.created)}</span> },
    { key: "actions", label: "Actions", render: (t) => (
      <div className="row-actions" onClick={(e) => e.stopPropagation()}>
        <button className="btn btn--secondary btn--sm" onClick={() => setHist(t.id)}>History</button>
        <ActionMenu items={[
          { label: `Send reminder to ${t.pm}`, icon: Send, hidden: t.status !== "Pending Approval", onClick: () => { s.sendReminder(t.id); toast(`Reminder sent to ${t.pm}.`); } },
          { label: "Approve on behalf (override)", icon: ShieldCheck, hidden: t.status !== "Pending Approval", onClick: () => setOvr(t) },
          { label: "Open ticket", onClick: () => open(t.id, "approvals") },
        ]} />
      </div>
    ) },
  ];
  const h = rows.find((t) => t.id === hist);
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="Ticket approvals" desc="Oversee People Manager approvals. Requests that need no approval go straight to the assignment queue." />
      <StatGrid>
        <StatCard label="Awaiting PM approval" value={pending.length} icon={Clock} tone="amber" />
        <StatCard label="Overdue (24h+)" value={pending.filter((t) => Date.now() - new Date(t.created).getTime() > 86400000).length} icon={AlertTriangle} tone="red" />
        <StatCard label="Approved" value={rows.filter((t) => t.approvalStatus === "Approved").length} icon={CheckCircle2} tone="green" />
        <StatCard label="Rejected" value={rows.filter((t) => t.approvalStatus === "Rejected").length} icon={AlertOctagon} tone="violet" />
      </StatGrid>
      <DataTable rows={rows} cols={cols} exportName="ticket-approvals" searchText={(t) => `${t.id} ${t.employee} ${t.department} ${t.requestType} ${t.pm}`} onRowClick={(t) => setHist(t.id)} filters={[{ key: "ap", label: "Approval status", options: ["All", "Pending", "Info Requested", "Approved", "Rejected"], match: (t, v) => t.approvalStatus === v }, { key: "ty", label: "Request type", options: ["All", "Access Request", "Equipment Request", "Change Request"], match: (t, v) => t.requestType === v }, { key: "dp", label: "Department", options: ["All", ...Array.from(new Set(rows.map((t) => t.department)))], match: (t, v) => t.department === v }]} />
      {h && (
        <Modal title="Approval history" subtitle={`${h.id} · ${h.subject}`} onClose={() => setHist(null)} footer={<button className="btn btn--secondary" onClick={() => { setHist(null); open(h.id, "approvals"); }}>Open ticket</button>}>
          <dl className="kv kv--2"><div><dt>Requester</dt><dd>{h.employee}</dd></div><div><dt>People Manager</dt><dd>{h.pm}</dd></div><div><dt>Status</dt><dd><Badge>{h.approvalStatus}</Badge></dd></div><div><dt>Decision</dt><dd>{h.approval.comment || "Pending decision"}</dd></div></dl>
          <Timeline events={h.timeline.filter((e) => /approv|reject|information|People Manager|comment|reminder|created/i.test(e.text))} />
        </Modal>
      )}
      {ovr && (
        <FormModal title="Approve on behalf of People Manager" subtitle="Override is recorded in the audit log with your remarks." intro={<div className="mini-card"><b>{ovr.id}</b><p>{ovr.subject}</p><small>Original approver: {ovr.pm}</small></div>} fields={[{ name: "remark", label: "Override remarks", type: "textarea", required: true, minLength: 10 }]} submitLabel="Approve request" onSubmit={(v) => { s.approve(ovr.id, `ITG override: ${v.remark}`); toast(`${ovr.id} approved by override.`); }} onClose={() => setOvr(null)} />
      )}
    </>
  );
}

export function SlaMonitoring() {
  const s = useStore();
  const { db, toast, upsert } = s;
  const open = useOpen();
  const [tab, setTab] = useState("overview");
  const all = useAll();
  const withSla = all.filter((t) => t.slaDeadline);
  const act = all.filter(isActive);
  const breached = act.filter((t) => slaInfo(t).breached);
  const approaching = act.filter((t) => slaInfo(t).atRisk);
  const compliance = withSla.length ? Math.round((withSla.filter((t) => !slaInfo(t).breached).length / withSla.length) * 100) : 100;
  const resolved = all.filter((t) => t.resolvedAt);
  const avgRes = resolved.length ? resolved.reduce((a, t) => a + (new Date(t.resolvedAt!).getTime() - new Date(t.created).getTime()) / 3600000, 0) / resolved.length : 0;
  const assigned = all.filter((t) => t.assignedDate);
  const avgResp = assigned.length ? assigned.reduce((a, t) => a + (new Date(t.assignedDate!).getTime() - new Date(t.created).getTime()) / 60000, 0) / assigned.length : 0;
  const base = db.sla.filter((p) => p.category === "All categories");
  const [targets, setTargets] = useState<Record<string, { fr: string; res: string }>>(() => Object.fromEntries(base.map((p) => [p.id, { fr: String(p.firstResponse), res: String(p.resolution) }])));
  const hoursFields: Field[] = [
    { name: "businessStart", label: "Business hours start", type: "time", required: true },
    { name: "businessEnd", label: "Business hours end", type: "time", required: true, validate: (v, a) => (v <= a.businessStart ? "End time must be after start time." : undefined) },
    { name: "workingDays", label: "Working days", type: "chips", options: ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"], required: true },
    { name: "escalation1", label: "First escalation warning (% of SLA elapsed)", type: "number", min: 1, required: true },
    { name: "escalation2", label: "Escalate when SLA elapsed (%)", type: "number", min: 1, required: true, validate: (v, a) => (Number(v) <= Number(a.escalation1) ? "Must be greater than the first warning threshold." : undefined) },
    { name: "escalateTo", label: "Escalate to", type: "select", options: ["IT Group Manager", "Technician team lead", "Department head"] },
  ];
  const hf = useForm(hoursFields, db.settings);
  const byPri = PRIORITIES.map((p) => {
    const ts = withSla.filter((t) => t.priority === p);
    return { label: p, value: ts.length ? Math.round((ts.filter((t) => !slaInfo(t).breached).length / ts.length) * 100) : 100 };
  });
  const cols: Col<Ticket>[] = [
    { key: "id", label: "Ticket", sort: (t) => t.id, render: (t) => <b className="mono link">{t.id}</b> },
    { key: "subj", label: "Subject", sort: (t) => t.subject, render: (t) => <span className="clamp">{t.subject}</span> },
    { key: "pri", label: "Priority", sort: (t) => PRIORITIES.indexOf(t.priority), text: (t) => t.priority, render: (t) => <Badge>{t.priority}</Badge> },
    { key: "tech", label: "Technician", sort: (t) => t.technician, text: (t) => t.technician || "Unassigned", render: (t) => t.technician || <span className="muted">Unassigned</span> },
    { key: "dl", label: "Deadline", sort: (t) => t.slaDeadline || "", text: (t) => (t.slaDeadline ? fmtDT(t.slaDeadline) : "—"), render: (t) => (t.slaDeadline ? fmtDT(t.slaDeadline) : "—") },
    { key: "sla", label: "SLA", text: (t) => slaInfo(t).label, render: (t) => <SlaCell t={t} /> },
  ];
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="SLA monitoring" desc="Track compliance and configure service targets, business hours and escalation rules." />
      <Tabs active={tab} onChange={setTab} tabs={[{ id: "overview", label: "Monitoring" }, { id: "config", label: "Configuration" }]} />
      {tab === "overview" ? (
        <>
          <StatGrid cols={5}>
            <StatCard label="SLA compliance" value={`${compliance}%`} icon={ShieldCheck} tone="green" />
            <StatCard label="Avg first response" value={`${Math.round(avgResp)} min`} icon={Clock} tone="cyan" />
            <StatCard label="Avg resolution time" value={`${avgRes.toFixed(1)} h`} icon={Timer} tone="violet" />
            <StatCard label="Approaching deadline" value={approaching.length} icon={AlertTriangle} tone="amber" />
            <StatCard label="Breached" value={breached.length} icon={AlertOctagon} tone="red" />
          </StatGrid>
          <div className="grid-2">
            <Panel title="Compliance by priority"><HBars max={100} suffix="%" data={byPri.map((p, i) => ({ ...p, color: p.value >= 90 ? "#16a34a" : p.value >= 70 ? "#f59e0b" : "#dc2626" }))} /></Panel>
            <Panel title="Approaching deadlines" desc="Less than 20% of the SLA window remaining.">
              {approaching.length === 0 && <Empty icon={CheckCircle2} title="No tickets at risk" />}
              {approaching.map((t) => <button key={t.id} className="deadline" onClick={() => open(t.id, "sla-monitoring")}><span className="mono link">{t.id}</span><b>{t.subject}</b><SlaCell t={t} /></button>)}
            </Panel>
          </div>
          <h3 className="section-title">Breached tickets</h3>
          <DataTable rows={breached} cols={cols} exportName="sla-breaches" searchText={(t) => `${t.id} ${t.subject} ${t.technician}`} onRowClick={(t) => open(t.id, "sla-monitoring")} emptyTitle="No breached tickets" emptyText="All active tickets are within their SLA." />
        </>
      ) : (
        <>
          <Panel title="SLA targets by priority" desc="Applied to new tickets. Category-specific policies are managed under SLA Policies.">
            <table className="plain-table"><thead><tr><th>Priority</th><th>First response target (minutes)</th><th>Resolution target (hours)</th></tr></thead><tbody>
              {base.map((p) => (
                <tr key={p.id}><td><Badge>{p.priority}</Badge></td>
                  <td><input className="table-input" type="number" min={1} value={targets[p.id].fr} onChange={(e) => setTargets({ ...targets, [p.id]: { ...targets[p.id], fr: e.target.value } })} aria-label={`${p.priority} first response`} /></td>
                  <td><input className="table-input" type="number" min={1} value={targets[p.id].res} onChange={(e) => setTargets({ ...targets, [p.id]: { ...targets[p.id], res: e.target.value } })} aria-label={`${p.priority} resolution`} /></td></tr>
              ))}
            </tbody></table>
            <div className="form-actions"><button className="btn btn--primary" onClick={() => {
              const bad = base.find((p) => !(Number(targets[p.id].fr) > 0 && Number(targets[p.id].res) > 0));
              if (bad) { toast("Targets must be positive numbers.", "error"); return; }
              base.forEach((p) => upsert("sla", { ...p, firstResponse: Number(targets[p.id].fr), resolution: Number(targets[p.id].res) }, "SLA policy"));
              toast("SLA targets saved. New tickets will use these targets.");
            }}>Save targets</button></div>
          </Panel>
          <Panel title="Business hours, working days and escalation rules">
            <FormFields fields={hoursFields} form={hf} />
            <div className="form-actions"><button className="btn btn--primary" onClick={() => { if (hf.validate()) { s.updateSettings(hf.values, "SLA business hours & escalation rules"); toast("SLA configuration saved."); } }}>Save configuration</button></div>
          </Panel>
        </>
      )}
    </>
  );
}

export function MajorIncidents() {
  const s = useStore();
  const { toast } = s;
  const open = useOpen();
  const [declare, setDeclare] = useState(false);
  const [post, setPost] = useState<Ticket | null>(null);
  const [close, setClose] = useState<Ticket | null>(null);
  const all = useAll();
  const live = all.filter((t) => t.majorIncident);
  const past = all.filter((t) => !t.majorIncident && t.majorUpdates?.length);
  const candidates = all.filter((t) => !t.majorIncident && isActive(t) && ["Critical", "High"].includes(t.priority));
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="Major incidents" desc="Coordinate high-impact outages. Post status updates and close the incident when service is restored." actions={<button className="btn btn--danger" onClick={() => setDeclare(true)}><Megaphone size={16} /> Declare major incident</button>} />
      <StatGrid cols={3}><StatCard label="Active major incidents" value={live.length} icon={AlertOctagon} tone="red" /><StatCard label="Eligible tickets" value={candidates.length} detail="Critical / high priority" icon={AlertTriangle} tone="amber" /><StatCard label="Closed incidents" value={past.length} icon={CheckCircle2} tone="green" /></StatGrid>
      {live.length === 0 && <Panel><Empty icon={CheckCircle2} title="No active major incidents" text="Declare a major incident from a critical or high priority ticket." /></Panel>}
      {live.map((t) => (
        <Panel key={t.id} className="incident" title={t.subject} desc={`${t.id} · ${t.department} · ${t.employee}`} actions={<><Badge>{t.status}</Badge><Badge>{t.priority}</Badge></>}>
          <div className="incident__grid">
            <div><h4 className="sub-title">Impact</h4><p>{t.description}</p><dl className="kv"><div><dt>Technician</dt><dd>{t.technician || "Unassigned"}</dd></div><div><dt>SLA</dt><dd><SlaCell t={t} /></dd></div><div><dt>Escalation</dt><dd>{t.escalation?.responsible || "—"}</dd></div></dl></div>
            <div><h4 className="sub-title">Status updates</h4><Timeline events={(t.majorUpdates || []).map((u) => ({ time: u.time, actor: "", text: u.text }))} /></div>
          </div>
          <div className="form-actions"><button className="btn btn--ghost" onClick={() => open(t.id, "major-incidents")}>Open ticket</button><button className="btn btn--secondary" onClick={() => setPost(t)}><Send size={14} /> Post update</button><button className="btn btn--primary" onClick={() => setClose(t)}><CheckCircle2 size={14} /> Close incident</button></div>
        </Panel>
      ))}
      {past.length > 0 && <Panel title="Previous incidents" flush><table className="plain-table"><tbody>{past.map((t) => <tr key={t.id} className="clickable" onClick={() => open(t.id, "major-incidents")}><td className="mono link">{t.id}</td><td>{t.subject}</td><td><Badge>{t.status}</Badge></td></tr>)}</tbody></table></Panel>}
      {declare && <FormModal title="Declare major incident" subtitle="Notifies IT Support and marks the ticket as a major incident." fields={[{ name: "ticket", label: "Ticket", type: "select", options: candidates.map((t) => `${t.id} — ${t.subject}`), required: true }, { name: "text", label: "Initial impact statement", type: "textarea", required: true, minLength: 10 }]} danger submitLabel="Declare incident" onSubmit={(v) => { const id = String(v.ticket).split(" — ")[0]; s.declareMajor(id, "declare", v.text); toast(`${id} declared as a major incident.`, "info"); }} onClose={() => setDeclare(false)} />}
      {post && <FormModal title="Post incident update" subtitle={post.id} fields={[{ name: "text", label: "Status update", type: "textarea", required: true, minLength: 8 }]} submitLabel="Post update" onSubmit={(v) => { s.declareMajor(post.id, "update", v.text); toast("Update posted."); }} onClose={() => setPost(null)} />}
      {close && <FormModal title="Close major incident" subtitle={close.id} fields={[{ name: "text", label: "Closure summary", type: "textarea", required: true, minLength: 8 }]} submitLabel="Close incident" onSubmit={(v) => { s.declareMajor(close.id, "close", v.text); toast("Major incident closed."); }} onClose={() => setClose(null)} />}
    </>
  );
}

export function ServiceRequestsPage() {
  const rows = useAll().filter((t) => t.requestType !== "Incident");
  const types = count(rows, (t) => t.requestType);
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="Service requests" desc="Access, equipment, change, service and consultation requests across all departments." />
      <StatGrid cols={5}>
        {Object.entries(types).map(([k, v], i) => <StatCard key={k} label={k} value={v} icon={[ClipboardCheck, Layers, TicketCheck, Inbox, ShieldCheck][i % 5]} tone={["blue", "violet", "cyan", "amber", "green"][i % 5]} />)}
      </StatGrid>
      <TicketTable rows={rows} variant="itg" from="service-requests" exportName="service-requests" bulk />
    </>
  );
}

export function TicketHistory() {
  const open = useOpen();
  const rows = useAll().filter(isDone);
  const cols: Col<Ticket>[] = [
    { key: "id", label: "Ticket", sort: (t) => t.id, render: (t) => <b className="mono link">{t.id}</b> },
    { key: "subj", label: "Subject", sort: (t) => t.subject, render: (t) => <span className="clamp">{t.subject}</span> },
    { key: "emp", label: "Employee", sort: (t) => t.employee, render: (t) => t.employee },
    { key: "dept", label: "Department", sort: (t) => t.department, render: (t) => t.department },
    { key: "cat", label: "Category", sort: (t) => t.category, render: (t) => t.category },
    { key: "tech", label: "Technician", sort: (t) => t.technician, render: (t) => t.technician },
    { key: "root", label: "Root cause", sort: (t) => t.resolution?.rootCause || "", text: (t) => t.resolution?.rootCause || "—", render: (t) => t.resolution?.rootCause || "—" },
    { key: "date", label: "Resolved", sort: (t) => t.resolvedAt || "", text: (t) => (t.resolvedAt ? fmtDate(t.resolvedAt) : "—"), render: (t) => (t.resolvedAt ? fmtDate(t.resolvedAt) : "—") },
    { key: "csat", label: "CSAT", sort: (t) => t.csat || 0, text: (t) => (t.csat ? `${t.csat}/5` : "—"), render: (t) => (t.csat ? `${t.csat}/5` : <span className="muted">Pending</span>) },
    { key: "st", label: "Status", sort: (t) => t.status, render: (t) => <Badge>{t.status}</Badge> },
  ];
  return (
    <>
      <PageHeader eyebrow="Ticket management" title="Ticket history" desc="Archive of resolved and closed tickets with root causes and satisfaction ratings." />
      <DataTable rows={rows} cols={cols} exportName="ticket-history" searchText={(t) => `${t.id} ${t.subject} ${t.employee} ${t.technician} ${t.resolution?.rootCause}`} onRowClick={(t) => open(t.id, "history")} defaultSort={{ key: "date", dir: "desc" }} filters={[{ key: "st", label: "Status", options: ["All", "Resolved", "Closed"], match: (t, v) => t.status === v }, { key: "cat", label: "Category", options: ["All", ...Array.from(new Set(rows.map((t) => t.category)))], match: (t, v) => t.category === v }, { key: "tech", label: "Technician", options: ["All", ...Array.from(new Set(rows.map((t) => t.technician)))], match: (t, v) => t.technician === v }]} />
    </>
  );
}
