import { useState, type ReactNode } from "react";
import {
  Activity,
  AlertTriangle,
  CheckCircle2,
  Clock,
  Gauge,
  Inbox,
  RefreshCw,
  Star,
  TicketCheck,
  Timer,
  UserPlus,
  XCircle,
  Zap,
} from "lucide-react";
import { useStore } from "../store";
import {
  Badge,
  BarChart,
  Col,
  DataTable,
  Donut,
  Empty,
  LineChart,
  PageHeader,
  Panel,
  ReportTable,
  StatCard,
  StatGrid,
  Tabs,
} from "../ui";
import { PRIORITIES, SlaCell, TicketTable, useOpen, useTicketModals } from "./Tickets";
import { ago, count, fmtDT, fmtDate, isActive, isDone, slaInfo } from "../lib";
import { ME } from "../seed";
import type { Ticket } from "../types";

const useMine = () => {
  const { db, unit } = useStore();
  const group = unit === "CCG" ? "CCG SUPPORT" : "ITG SUPPORT";
  return db.tickets.filter((t) => t.technician && (t.supportGroup || "ITG SUPPORT") === group);
};

export function SupportDashboard() {
  const s = useStore();
  const { db, go, toast, me } = s;
  const open = useOpen();
  const modals = useTicketModals();
  const mine = useMine();
  const active = mine.filter(isActive);
  const pending = active.filter((t) => t.status === "Pending Acceptance");
  const avail = db.tickets.filter(
    (t) => !t.technician && ["Open", "Pending Assignment"].includes(t.status),
  );
  const authorized = db.permissions.support.Assignments.assign;
  const upcoming = active
    .filter((t) => t.slaDeadline)
    .sort((a, b) => (a.slaDeadline || "").localeCompare(b.slaDeadline || ""))
    .slice(0, 5);
  const pri = count(active, (t) => t.priority);
  const st = count(active, (t) => t.status);
  const activity = mine
    .flatMap((t) => t.timeline.map((e) => ({ ...e, id: t.id, subject: t.subject })))
    .sort((a, b) => b.time.localeCompare(a.time))
    .slice(0, 6);
  const overdue = active.filter((t) => slaInfo(t).breached).length;
  return (
    <>
      <PageHeader
        eyebrow="My workspace"
        title={`Good ${new Date().getHours() < 12 ? "morning" : "day"}, ${me.name.split(" ")[0]}`}
        desc={`You have ${active.length} active ticket(s) and ${overdue} overdue.`}
        actions={
          <button className="btn btn--primary" onClick={() => go("assigned")}>
            <TicketCheck size={16} /> Open my queue
          </button>
        }
      />
      <StatGrid cols={6} className="support-summary">
        <StatCard
          label="My assigned tickets"
          value={active.length}
          icon={TicketCheck}
          onClick={() => go("assigned")}
        />
        <StatCard
          label="New assignments"
          value={pending.length}
          icon={Inbox}
          tone="cyan"
          onClick={() => go("assigned")}
        />
        <StatCard
          label="In progress"
          value={active.filter((t) => t.status === "In Progress").length}
          icon={RefreshCw}
          tone="violet"
          onClick={() => go("in-progress")}
        />
        <StatCard
          label="Awaiting user response"
          value={active.filter((t) => t.status === "Awaiting User Response").length}
          icon={Clock}
          tone="amber"
          onClick={() => go("awaiting")}
        />
        <StatCard
          label="Overdue tickets"
          value={overdue}
          icon={AlertTriangle}
          tone="red"
          onClick={() => go("assigned")}
        />
        <StatCard
          label="Resolved tickets"
          value={mine.filter(isDone).length}
          icon={CheckCircle2}
          tone="green"
          onClick={() => go("resolved")}
        />
      </StatGrid>
      {pending.length > 0 && (
        <Panel title="New assignments" desc="Accept or decline within 30 minutes.">
          <div className="acceptance-list">
            {pending.map((t) => (
              <article key={t.id}>
                <div>
                  <span className="mono link">{t.id}</span>
                  <b>{t.subject}</b>
                  <small>
                    {t.category} · {t.assignedPosition || "Support specialist"}
                  </small>
                </div>
                <span className="acceptance-timer">
                  <Clock size={13} /> Respond within 30 min
                </span>
                <div className="row-actions">
                  <button
                    className="btn btn--primary btn--sm"
                    onClick={() => {
                      s.acceptTicket(t.id);
                      toast(`${t.id} accepted and moved to In Progress.`);
                    }}
                  >
                    <CheckCircle2 size={14} /> Accept
                  </button>
                  <button className="btn btn--secondary btn--sm" onClick={() => modals.decline(t)}>
                    <XCircle size={14} /> Decline
                  </button>
                </div>
              </article>
            ))}
          </div>
        </Panel>
      )}
      <div className="grid-2-1">
        <Panel
          title="Upcoming SLA deadlines"
          desc="Soonest deadlines first."
          actions={
            <button className="link-btn" onClick={() => go("assigned")}>
              All tickets
            </button>
          }
        >
          {upcoming.length === 0 && <Empty icon={CheckCircle2} title="Nothing due" />}
          {upcoming.map((t) => (
            <button key={t.id} className="deadline" onClick={() => open(t.id, "dashboard")}>
              <span className="mono link">{t.id}</span>
              <b>{t.subject}</b>
              <Badge>{t.priority}</Badge>
              <SlaCell t={t} />
            </button>
          ))}
        </Panel>
        <Panel title="Priority distribution">
          <Donut
            center={active.length}
            label="Active"
            data={PRIORITIES.map((p, i) => ({
              name: p,
              value: pri[p] || 0,
              color: ["#dc2626", "#f97316", "#f59e0b", "#16a34a"][i],
            }))}
          />
        </Panel>
      </div>
      <div className="grid-2">
        <Panel title="Personal workload" desc="Active tickets by status.">
          <BarChart
            labels={Object.keys(st).map((x) =>
              x.replace("Awaiting User Response", "Awaiting user"),
            )}
            series={[{ name: "Tickets", color: "#2563eb", values: Object.values(st) }]}
            height={190}
          />
        </Panel>
        <Panel title="Recent activity">
          <ul className="activity activity--compact">
            {activity.map((a, i) => (
              <li key={i}>
                <button onClick={() => open(a.id, "dashboard")}>
                  <span>
                    <b>{a.text}</b>
                    <small>{a.id}</small>
                  </span>
                  <time>{ago(a.time)}</time>
                </button>
              </li>
            ))}
          </ul>
        </Panel>
      </div>
      {authorized && (
        <Panel
          title="Unassigned tickets you can take"
          desc="Available because you are authorized to self-assign."
          actions={
            <button className="link-btn" onClick={() => go("available")}>
              View all ({avail.length})
            </button>
          }
        >
          {avail.slice(0, 3).map((t) => (
            <div key={t.id} className="line-item">
              <span className="mono link">{t.id}</span>
              <span>{t.subject}</span>
              <Badge>{t.priority}</Badge>
              <button
                className="btn btn--secondary btn--sm"
                onClick={() => {
                  s.claim(t.id);
                  toast(`${t.id} is now assigned to you.`);
                }}
              >
                <UserPlus size={14} /> Take ownership
              </button>
            </div>
          ))}
          {avail.length === 0 && <p className="muted">No unassigned tickets right now.</p>}
        </Panel>
      )}
      {modals.node}
    </>
  );
}

function Queue({
  eyebrow,
  title,
  desc,
  rows,
  stats,
  from,
}: {
  eyebrow: string;
  title: string;
  desc: string;
  rows: Ticket[];
  stats?: ReactNode;
  from: string;
}) {
  return (
    <>
      <PageHeader eyebrow={eyebrow} title={title} desc={desc} />
      {stats}
      <TicketTable rows={rows} variant="support" from={from} exportName={from} />
    </>
  );
}

export function MyAssigned() {
  const act = useMine().filter(isActive);
  return (
    <Queue
      from="assigned"
      eyebrow="My workspace"
      title="My assigned tickets"
      desc="Everything currently assigned to you, ordered by SLA deadline."
      rows={act}
      stats={
        <StatGrid>
          <StatCard label="Active" value={act.length} icon={TicketCheck} />
          <StatCard
            label="New assignments"
            value={act.filter((t) => t.status === "Pending Acceptance").length}
            icon={Inbox}
            tone="cyan"
          />
          <StatCard
            label="At risk"
            value={act.filter((t) => slaInfo(t).atRisk).length}
            icon={Timer}
            tone="amber"
          />
          <StatCard
            label="Overdue"
            value={act.filter((t) => slaInfo(t).breached).length}
            icon={AlertTriangle}
            tone="red"
          />
        </StatGrid>
      }
    />
  );
}

export function InProgress() {
  const rows = useMine().filter((t) => t.status === "In Progress");
  return (
    <Queue
      from="in-progress"
      eyebrow="My workspace"
      title="In progress"
      desc="Tickets you are actively investigating."
      rows={rows}
    />
  );
}

export function Awaiting() {
  const rows = useMine().filter((t) => t.status === "Awaiting User Response");
  return (
    <Queue
      from="awaiting"
      eyebrow="My workspace"
      title="Awaiting user response"
      desc="Waiting for the employee to reply. The SLA clock keeps running until they respond."
      rows={rows}
    />
  );
}

export function EscalatedTickets() {
  const rows = useMine().filter((t) => t.status === "Escalated");
  return (
    <Queue
      from="escalated"
      eyebrow="My workspace"
      title="Escalated tickets"
      desc="Tickets you escalated to the IT Group Manager or a specialist."
      rows={rows}
      stats={
        <StatGrid cols={3}>
          <StatCard label="Active escalations" value={rows.length} icon={Zap} tone="red" />
          <StatCard
            label="Critical"
            value={rows.filter((t) => t.priority === "Critical").length}
            icon={AlertTriangle}
            tone="amber"
          />
          <StatCard
            label="Awaiting ITG response"
            value={rows.filter((t) => t.escalation?.status === "Active").length}
            icon={Clock}
          />
        </StatGrid>
      }
    />
  );
}

export function ResolvedTickets() {
  const rows = useMine().filter(isDone);
  const rated = rows.filter((t) => t.csat);
  return (
    <Queue
      from="resolved"
      eyebrow="My workspace"
      title="Resolved tickets"
      desc="Tickets you resolved. They close after employee confirmation or per the closure rule."
      rows={rows}
      stats={
        <StatGrid cols={3}>
          <StatCard
            label="Awaiting confirmation"
            value={rows.filter((t) => t.status === "Resolved").length}
            icon={Clock}
            tone="amber"
          />
          <StatCard
            label="Closed"
            value={rows.filter((t) => t.status === "Closed").length}
            icon={CheckCircle2}
            tone="green"
          />
          <StatCard
            label="Average CSAT"
            value={(
              rated.reduce((a, t) => a + (t.csat || 0), 0) / Math.max(1, rated.length)
            ).toFixed(1)}
            icon={Star}
            tone="violet"
          />
        </StatGrid>
      }
    />
  );
}

export function AvailableTickets() {
  const s = useStore();
  const { db, toast } = s;
  const open = useOpen();
  const authorized = db.permissions.support.Assignments.assign;
  const rows = db.tickets.filter(
    (t) => !t.technician && ["Open", "Pending Assignment"].includes(t.status),
  );
  const cols: Col<Ticket>[] = [
    {
      key: "id",
      label: "Ticket ID",
      sort: (t) => t.id,
      render: (t) => <b className="mono link">{t.id}</b>,
    },
    {
      key: "subject",
      label: "Subject",
      sort: (t) => t.subject,
      render: (t) => (
        <span className="cell-main">
          {t.subject}
          <small>{t.requestType}</small>
        </span>
      ),
    },
    { key: "emp", label: "Employee", sort: (t) => t.employee, render: (t) => t.employee },
    { key: "cat", label: "Category", sort: (t) => t.category, render: (t) => t.category },
    {
      key: "pri",
      label: "Priority",
      sort: (t) => PRIORITIES.indexOf(t.priority),
      text: (t) => t.priority,
      render: (t) => <Badge>{t.priority}</Badge>,
    },
    {
      key: "sla",
      label: "SLA remaining",
      sort: (t) => t.slaDeadline || "",
      text: (t) => slaInfo(t).label,
      render: (t) => <SlaCell t={t} />,
    },
    {
      key: "date",
      label: "Submitted",
      sort: (t) => t.created,
      text: (t) => fmtDate(t.created),
      render: (t) => fmtDate(t.created),
    },
    {
      key: "actions",
      label: "Actions",
      render: (t) => (
        <div className="row-actions" onClick={(e) => e.stopPropagation()}>
          <button className="btn btn--secondary btn--sm" onClick={() => open(t.id, "available")}>
            View
          </button>
          <button
            className="btn btn--primary btn--sm"
            onClick={() => {
              s.claim(t.id);
              toast(`${t.id} is now assigned to you.`);
            }}
          >
            <UserPlus size={14} /> Take ownership
          </button>
        </div>
      ),
    },
  ];
  if (!authorized)
    return (
      <>
        <PageHeader
          eyebrow="My workspace"
          title="Available tickets"
          desc="Unassigned tickets that you may take."
        />
        <Panel>
          <Empty
            title="Self-assignment is not enabled for your role"
            text="The IT Group Manager assigns tickets. This permission can be enabled under Roles & Permissions."
          />
        </Panel>
      </>
    );
  return (
    <>
      <PageHeader
        eyebrow="My workspace"
        title="Available tickets"
        desc="Unassigned tickets in the queue. Take ownership to start working on one."
      />
      <StatGrid cols={3}>
        <StatCard label="Unassigned" value={rows.length} icon={Inbox} />
        <StatCard
          label="Critical / high"
          value={rows.filter((t) => ["Critical", "High"].includes(t.priority)).length}
          icon={AlertTriangle}
          tone="red"
        />
        <StatCard
          label="Oldest waiting"
          value={rows.length ? ago(rows.map((t) => t.created).sort()[0]) : "—"}
          icon={Clock}
          tone="amber"
        />
      </StatGrid>
      <DataTable
        rows={rows}
        cols={cols}
        exportName="available-tickets"
        searchText={(t) => `${t.id} ${t.subject} ${t.employee} ${t.category}`}
        onRowClick={(t) => open(t.id, "available")}
        emptyTitle="No unassigned tickets"
        emptyText="New tickets awaiting assignment will appear here."
        defaultSort={{ key: "pri", dir: "asc" }}
      />
    </>
  );
}

export function SupportHistory() {
  const { db, me } = useStore();
  const mine = useMine();
  const [tab, setTab] = useState("tickets");
  const log = db.audit.filter((a) => a.user === me.name);
  return (
    <>
      <PageHeader
        eyebrow="My workspace"
        title="Ticket history"
        desc="Every ticket you have handled and the actions you performed."
      />
      <Tabs
        active={tab}
        onChange={setTab}
        tabs={[
          { id: "tickets", label: "Tickets handled", count: mine.length },
          { id: "log", label: "My activity log", count: log.length },
        ]}
      />
      {tab === "tickets" ? (
        <TicketTable rows={mine} variant="support" from="history" exportName="ticket-history" />
      ) : (
        <ReportTable
          name="my-activity-log"
          headers={["Time", "Action", "Record", "From", "To"]}
          rows={log.map((a) => [fmtDT(a.time), a.action, a.record, a.prev, a.next])}
        />
      )}
    </>
  );
}

export function MyPerformance() {
  const open = useOpen();
  const mine = useMine();
  const done = mine.filter(isDone);
  const hrs = done.map(
    (t) =>
      (new Date(t.resolvedAt || t.updated).getTime() -
        new Date(t.assignedDate || t.created).getTime()) /
      3600000,
  );
  const avg = hrs.length ? hrs.reduce((a, b) => a + b, 0) / hrs.length : 0;
  const withSla = mine.filter((t) => t.slaDeadline);
  const compliance = withSla.length
    ? Math.round((withSla.filter((t) => !slaInfo(t).breached).length / withSla.length) * 100)
    : 100;
  const rated = done.filter((t) => t.csat);
  const csat = rated.length ? rated.reduce((a, t) => a + (t.csat || 0), 0) / rated.length : 0;
  const trend = [31, 36, 29, 38, 42, done.length + 24];
  return (
    <>
      <PageHeader
        eyebrow="My workspace"
        title="My performance"
        desc="Your resolution volume, speed, SLA compliance and customer satisfaction."
      />
      <StatGrid cols={5}>
        <StatCard
          label="Tickets resolved"
          value={done.length}
          detail="This period"
          icon={CheckCircle2}
          tone="green"
        />
        <StatCard
          label="Avg resolution time"
          value={`${avg.toFixed(1)}h`}
          icon={Timer}
          tone="violet"
        />
        <StatCard label="SLA compliance" value={`${compliance}%`} icon={Gauge} />
        <StatCard
          label="Current workload"
          value={mine.filter(isActive).length}
          detail="Active tickets"
          icon={Activity}
          tone="cyan"
        />
        <StatCard
          label="CSAT rating"
          value={csat ? csat.toFixed(1) : "—"}
          detail={`${rated.length} rating(s)`}
          icon={Star}
          tone="amber"
        />
      </StatGrid>
      <div className="grid-2">
        <Panel title="Monthly resolution trend">
          <LineChart
            labels={["Oct", "Nov", "Dec", "Jan", "Feb", "Mar"]}
            series={[{ name: "Resolved", color: "#2563eb", values: trend }]}
            height={200}
          />
        </Panel>
        <Panel title="Workload mix and escalations">
          <Donut
            center={mine.length}
            label="Handled"
            data={[
              { name: "Resolved / closed", value: done.length, color: "#16a34a" },
              {
                name: "In progress",
                value: mine.filter((t) =>
                  ["In Progress", "Assigned", "Reopened"].includes(t.status),
                ).length,
                color: "#2563eb",
              },
              {
                name: "Awaiting user",
                value: mine.filter((t) => t.status === "Awaiting User Response").length,
                color: "#f59e0b",
              },
              {
                name: "Escalated",
                value: mine.filter((t) => t.escalation).length,
                color: "#dc2626",
              },
            ]}
          />
        </Panel>
      </div>
      <Panel title="Recently resolved tickets" flush>
        <table className="plain-table">
          <thead>
            <tr>
              <th>Ticket</th>
              <th>Subject</th>
              <th>Root cause</th>
              <th>Time spent</th>
              <th>CSAT</th>
            </tr>
          </thead>
          <tbody>
            {done.map((t) => (
              <tr key={t.id} className="clickable" onClick={() => open(t.id, "performance")}>
                <td className="mono link">{t.id}</td>
                <td>{t.subject}</td>
                <td>{t.resolution?.rootCause}</td>
                <td>{t.resolution?.timeSpent}</td>
                <td>{t.csat ? `${t.csat}/5` : "Pending"}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </Panel>
    </>
  );
}
