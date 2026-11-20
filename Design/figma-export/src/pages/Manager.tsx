import { useState } from "react";
import {
  AlertTriangle,
  Check,
  CheckCircle2,
  ClipboardCheck,
  Clock,
  Inbox,
  MessageSquare,
  TicketCheck,
  Users,
  X,
  XCircle,
} from "lucide-react";
import { useStore } from "../store";
import {
  ActionMenu,
  Avatar,
  Badge,
  Col,
  DataTable,
  Donut,
  Empty,
  HBars,
  LineChart,
  PageHeader,
  Panel,
  ReportTable,
  BarChart,
  StatCard,
  StatGrid,
  Tabs,
  Stepper,
  Timeline,
} from "../ui";
import { stepsFor, TicketTable, useOpen, useTicketModals, PRIORITIES, SlaCell } from "./Tickets";
import { ago, count, fmtDate, isActive, isDone, slaInfo } from "../lib";
import { ME_DEPT, PM_TREND } from "../seed";
import type { Ticket } from "../types";

const useDept = () => {
  const { db } = useStore();
  return db.tickets.filter((t) => t.department === ME_DEPT && t.status !== "Draft");
};

export function PMDashboard() {
  const { db, go } = useStore();
  const open = useOpen();
  const m = useTicketModals();
  const d = useDept();
  const pending = d.filter((t) => t.status === "Pending Approval");
  const emps = db.employees.filter((e) => e.department === ME_DEPT);
  const cats = count(d, (t) => t.category);
  const pri = count(d, (t) => t.priority);
  const activity = d
    .flatMap((t) => t.timeline.map((e) => ({ ...e, id: t.id, subject: t.subject })))
    .sort((a, b) => b.time.localeCompare(a.time))
    .slice(0, 6);
  const trend = [...PM_TREND.values.slice(0, 5), d.length + 22];
  return (
    <>
      <PageHeader
        eyebrow={`${ME_DEPT} department`}
        title="People Manager dashboard"
        desc="Supervise department IT requests and handle approvals that require your authorization."
        actions={
          <button className="btn btn--primary" onClick={() => go("approvals")}>
            <ClipboardCheck size={16} /> Pending approvals ({pending.length})
          </button>
        }
      />
      <StatGrid cols={6}>
        <StatCard
          label="Department tickets"
          value={d.length}
          icon={TicketCheck}
          onClick={() => go("dept-tickets")}
        />
        <StatCard
          label="Pending approvals"
          value={pending.length}
          detail="Need your decision"
          icon={Clock}
          tone="amber"
          onClick={() => go("approvals")}
        />
        <StatCard
          label="Approved requests"
          value={d.filter((t) => t.approvalStatus === "Approved").length}
          icon={CheckCircle2}
          tone="green"
          onClick={() => go("approvals")}
        />
        <StatCard
          label="Rejected requests"
          value={d.filter((t) => t.approvalStatus === "Rejected").length}
          icon={XCircle}
          tone="red"
          onClick={() => go("approvals")}
        />
        <StatCard
          label="Open tickets"
          value={d.filter(isActive).length}
          icon={Inbox}
          tone="cyan"
          onClick={() => go("dept-tickets")}
        />
        <StatCard
          label="Resolved tickets"
          value={d.filter(isDone).length}
          icon={Check}
          tone="violet"
          onClick={() => go("dept-tickets")}
        />
      </StatGrid>
      <div className="grid-2-1">
        <Panel
          title="Pending approval requests"
          desc="Only requests requiring People Manager authorization appear here."
          actions={
            <button className="link-btn" onClick={() => go("approvals")}>
              View all
            </button>
          }
        >
          {pending.length === 0 && (
            <Empty icon={CheckCircle2} title="No pending approvals" text="You're all caught up." />
          )}
          {pending.map((t) => (
            <div key={t.id} className="approval-row">
              <Avatar name={t.employee} />
              <div className="approval-row__main">
                <span className="mono link">
                  {t.id} · {t.requestType}
                </span>
                <b>{t.subject}</b>
                <small>
                  {t.employee} · submitted {ago(t.created)}
                </small>
              </div>
              <div className="approval-row__actions">
                <button className="btn btn--secondary btn--sm" onClick={() => m.review(t)}>
                  Review
                </button>
                <button
                  className="icon-btn icon-btn--danger"
                  title="Reject"
                  aria-label="Reject"
                  onClick={() => m.reject(t)}
                >
                  <X size={16} />
                </button>
                <button
                  className="icon-btn icon-btn--success"
                  title="Approve"
                  aria-label="Approve"
                  onClick={() => m.approve(t)}
                >
                  <Check size={16} />
                </button>
              </div>
            </div>
          ))}
        </Panel>
        <Panel title="Department ticket activity">
          <ul className="activity activity--compact">
            {activity.map((a, i) => (
              <li key={i}>
                <button onClick={() => open(a.id, "dept-tickets")}>
                  <span>
                    <b>{a.text}</b>
                    <small>
                      {a.id} · {a.actor}
                    </small>
                  </span>
                  <time>{ago(a.time)}</time>
                </button>
              </li>
            ))}
          </ul>
        </Panel>
      </div>
      <div className="grid-3">
        <Panel title="Tickets by category">
          <HBars data={Object.entries(cats).map(([label, value]) => ({ label, value }))} />
        </Panel>
        <Panel title="Tickets by priority">
          <Donut
            center={d.length}
            data={PRIORITIES.map((p, i) => ({
              name: p,
              value: pri[p] || 0,
              color: ["#dc2626", "#f97316", "#f59e0b", "#16a34a"][i],
            }))}
          />
        </Panel>
        <Panel title="Department ticket trend" desc="Tickets per month">
          <LineChart
            labels={PM_TREND.labels}
            series={[{ name: "Tickets", color: "#2563eb", values: trend }]}
            height={190}
          />
        </Panel>
      </div>
      <Panel
        title="Employee request overview"
        desc="Requests submitted by employees in your department."
        flush
      >
        <table className="plain-table">
          <thead>
            <tr>
              <th>Employee</th>
              <th>Role</th>
              <th>Total</th>
              <th>Open</th>
              <th>Pending approval</th>
              <th>Resolved</th>
            </tr>
          </thead>
          <tbody>
            {emps.map((e) => {
              const ts = d.filter((t) => t.employee === e.name);
              return (
                <tr key={e.id}>
                  <td>
                    <span className="person">
                      <Avatar name={e.name} size={26} />
                      {e.name}
                    </span>
                  </td>
                  <td>{e.title}</td>
                  <td>
                    <b>{ts.length}</b>
                  </td>
                  <td>{ts.filter(isActive).length}</td>
                  <td>{ts.filter((t) => t.status === "Pending Approval").length}</td>
                  <td>{ts.filter(isDone).length}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </Panel>
      {m.node}
    </>
  );
}

export function DeptTickets() {
  const d = useDept();
  return (
    <>
      <PageHeader
        eyebrow="Department scope"
        title="Department tickets"
        desc={`All tickets submitted by employees in ${ME_DEPT}. Other departments' records are not accessible.`}
      />
      <div className="department-tickets">
        <TicketTable rows={d} variant="pm" from="dept-tickets" exportName="department-tickets" />
      </div>
    </>
  );
}

export function PMApprovals() {
  const d = useDept();
  const open = useOpen();
  const m = useTicketModals();
  const [tab, setTab] = useState("pending");
  const reqs = d.filter((t) => t.requiresApproval);
  const sets: Record<string, Ticket[]> = {
    pending: reqs.filter((t) => t.status === "Pending Approval"),
    approved: reqs.filter((t) => t.approvalStatus === "Approved"),
    rejected: reqs.filter((t) => t.approvalStatus === "Rejected"),
    all: reqs,
  };
  const cols: Col<Ticket>[] = [
    {
      key: "id",
      label: "Request ID",
      sort: (t) => t.id,
      render: (t) => <b className="mono link">{t.id}</b>,
    },
    {
      key: "emp",
      label: "Employee name",
      sort: (t) => t.employee,
      render: (t) => (
        <span className="person">
          <Avatar name={t.employee} size={26} />
          {t.employee}
        </span>
      ),
    },
    {
      key: "type",
      label: "Request type",
      sort: (t) => t.requestType,
      render: (t) => t.requestType,
    },
    { key: "dept", label: "Department", sort: (t) => t.department, render: (t) => t.department },
    {
      key: "just",
      label: "Business justification",
      text: (t) => t.justification || t.description,
      render: (t) => <span className="clamp">{t.justification || t.description}</span>,
    },
    {
      key: "date",
      label: "Submission date",
      sort: (t) => t.created,
      text: (t) => fmtDate(t.created),
      render: (t) => fmtDate(t.created),
    },
    {
      key: "status",
      label: "Approval status",
      sort: (t) => t.approvalStatus,
      render: (t) => <Badge>{t.approvalStatus}</Badge>,
    },
    {
      key: "actions",
      label: "Actions",
      render: (t) => (
        <div className="row-actions" onClick={(e) => e.stopPropagation()}>
          <button className="btn btn--secondary btn--sm" onClick={() => m.review(t)}>
            Review
          </button>
          {t.status === "Pending Approval" && (
            <>
              <button
                className="icon-btn icon-btn--success"
                title="Approve"
                aria-label="Approve"
                onClick={() => m.approve(t)}
              >
                <Check size={16} />
              </button>
              <button
                className="icon-btn icon-btn--danger"
                title="Reject"
                aria-label="Reject"
                onClick={() => m.reject(t)}
              >
                <X size={16} />
              </button>
            </>
          )}
          <ActionMenu
            items={[
              {
                label: "Request additional information",
                icon: MessageSquare,
                onClick: () => m.approvalInfo(t),
                hidden: t.status !== "Pending Approval",
              },
              { label: "Add comments", icon: MessageSquare, onClick: () => m.approvalComment(t) },
              {
                label: "Open ticket",
                icon: ClipboardCheck,
                onClick: () => open(t.id, "approvals"),
              },
            ]}
          />
        </div>
      ),
    },
  ];
  return (
    <>
      <PageHeader
        eyebrow="Governance"
        title="Pending approvals"
        desc="Review requests that need People Manager authorization. Normal incidents bypass this queue and go directly to IT."
      />
      <StatGrid>
        <StatCard
          label="Awaiting your decision"
          value={sets.pending.length}
          icon={Clock}
          tone="amber"
        />
        <StatCard
          label="Info requested"
          value={sets.pending.filter((t) => t.approvalStatus === "Info Requested").length}
          icon={MessageSquare}
          tone="violet"
        />
        <StatCard label="Approved" value={sets.approved.length} icon={CheckCircle2} tone="green" />
        <StatCard label="Rejected" value={sets.rejected.length} icon={XCircle} tone="red" />
      </StatGrid>
      <Tabs
        active={tab}
        onChange={setTab}
        tabs={[
          { id: "pending", label: "Pending", count: sets.pending.length },
          { id: "approved", label: "Approved", count: sets.approved.length },
          { id: "rejected", label: "Rejected", count: sets.rejected.length },
          { id: "all", label: "All requests", count: sets.all.length },
        ]}
      />
      <DataTable
        key={tab}
        rows={sets[tab]}
        cols={cols}
        exportName="approval-requests"
        searchText={(t) => `${t.id} ${t.employee} ${t.requestType} ${t.subject}`}
        searchPlaceholder="Search requests…"
        onRowClick={(t) => m.review(t)}
        emptyTitle={tab === "pending" ? "No requests awaiting approval" : "No requests"}
        emptyText="Requests requiring your approval will appear here."
        filters={[
          {
            key: "type",
            label: "Request type",
            options: ["All", "Access Request", "Equipment Request", "Change Request"],
            match: (t, v) => t.requestType === v,
          },
        ]}
      />
      {m.node}
    </>
  );
}

export function EmployeeRequests() {
  const { db } = useStore();
  const open = useOpen();
  const d = useDept();
  const [who, setWho] = useState<string | null>(null);
  const emps = db.employees.filter((e) => e.department === ME_DEPT);
  const rows = emps.map((e) => ({ ...e, ts: d.filter((t) => t.employee === e.name) }));
  type Row = (typeof rows)[number];
  const cols: Col<Row>[] = [
    {
      key: "name",
      label: "Employee",
      sort: (r) => r.name,
      render: (r) => (
        <span className="person">
          <Avatar name={r.name} size={30} />
          <span className="cell-main">
            {r.name}
            <small>{r.email}</small>
          </span>
        </span>
      ),
    },
    { key: "title", label: "Position", sort: (r) => r.title, render: (r) => r.title },
    {
      key: "total",
      label: "Total requests",
      sort: (r) => r.ts.length,
      render: (r) => <b>{r.ts.length}</b>,
    },
    {
      key: "open",
      label: "Open",
      sort: (r) => r.ts.filter(isActive).length,
      render: (r) => r.ts.filter(isActive).length,
    },
    {
      key: "pend",
      label: "Awaiting approval",
      sort: (r) => r.ts.filter((t) => t.status === "Pending Approval").length,
      render: (r) => r.ts.filter((t) => t.status === "Pending Approval").length || "—",
    },
    {
      key: "last",
      label: "Latest request",
      sort: (r) => r.ts[0]?.created || "",
      text: (r) => r.ts[0]?.subject || "—",
      render: (r) => <span className="clamp">{r.ts[0]?.subject || "—"}</span>,
    },
    {
      key: "actions",
      label: "Actions",
      render: (r) => (
        <button
          className="btn btn--secondary btn--sm"
          onClick={(e) => {
            e.stopPropagation();
            setWho(r.id);
          }}
        >
          View requests
        </button>
      ),
    },
  ];
  const sel = rows.find((r) => r.id === who);
  return (
    <>
      <PageHeader
        eyebrow="Department scope"
        title="Employee requests"
        desc="Requests submitted by each employee in your department."
      />
      <DataTable
        rows={rows}
        cols={cols}
        exportName="employee-requests"
        searchText={(r) => `${r.name} ${r.title}`}
        searchPlaceholder="Search employees…"
        onRowClick={(r) => setWho(r.id)}
      />
      {sel && (
        <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && setWho(null)}>
          <div className="modal modal--lg" role="dialog" aria-modal="true">
            <header>
              <div>
                <h3>{sel.name}</h3>
                <p>
                  {sel.title} · {sel.ts.length} request(s)
                </p>
              </div>
              <button className="icon-btn" onClick={() => setWho(null)} aria-label="Close">
                <X size={18} />
              </button>
            </header>
            <div className="modal__body">
              {sel.ts.length === 0 ? (
                <Empty title="No requests yet" />
              ) : (
                sel.ts.map((t) => (
                  <button
                    key={t.id}
                    className="suggest"
                    onClick={() => open(t.id, "employee-requests")}
                  >
                    <b>{t.id}</b>
                    <span>{t.subject}</span>
                    <Badge>{t.status}</Badge>
                  </button>
                ))
              )}
            </div>
          </div>
        </div>
      )}
    </>
  );
}

export function DeptMonitoring() {
  const { db } = useStore();
  const open = useOpen();
  const d = useDept();
  const emps = db.employees.filter((e) => e.department === ME_DEPT);
  const overdue = d.filter((t) => isActive(t) && slaInfo(t).breached);
  const resolved = d.filter(isDone).length;
  const rate = d.length ? Math.round((resolved / d.length) * 100) : 0;
  const status = count(d, (t) => t.status);
  const cats = count(d, (t) => t.category);
  return (
    <>
      <PageHeader
        eyebrow="Department scope"
        title="Department monitoring"
        desc="Live view of employee ticket activity, overdue work and service statistics."
      />
      <StatGrid>
        <StatCard
          label="Active employees"
          value={emps.filter((e) => e.status === "Active").length}
          icon={Users}
        />
        <StatCard
          label="Pending requests"
          value={d.filter((t) => t.status === "Pending Approval").length}
          icon={Clock}
          tone="amber"
        />
        <StatCard
          label="Overdue tickets"
          value={overdue.length}
          icon={AlertTriangle}
          tone="red"
          detail="Past SLA deadline"
        />
        <StatCard
          label="Resolution rate"
          value={`${rate}%`}
          icon={CheckCircle2}
          tone="green"
          detail={`${resolved} of ${d.length} resolved`}
        />
      </StatGrid>
      <div className="grid-2">
        <Panel title="Employee ticket activity" flush>
          <table className="plain-table">
            <thead>
              <tr>
                <th>Employee</th>
                <th>Total</th>
                <th>Active</th>
                <th>Resolved</th>
                <th>Last activity</th>
              </tr>
            </thead>
            <tbody>
              {emps.map((e) => {
                const ts = d.filter((t) => t.employee === e.name);
                const last = ts
                  .map((t) => t.updated)
                  .sort()
                  .pop();
                return (
                  <tr key={e.id}>
                    <td>
                      <span className="person">
                        <Avatar name={e.name} size={24} />
                        {e.name}
                      </span>
                    </td>
                    <td>{ts.length}</td>
                    <td>{ts.filter(isActive).length}</td>
                    <td>{ts.filter(isDone).length}</td>
                    <td className="muted">{last ? ago(last) : "—"}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </Panel>
        <Panel title="Overdue tickets" desc="Active tickets that passed their SLA deadline.">
          {overdue.length === 0 ? (
            <Empty
              icon={CheckCircle2}
              title="No overdue tickets"
              text="All department tickets are within SLA."
            />
          ) : (
            overdue.map((t) => (
              <button key={t.id} className="suggest" onClick={() => open(t.id, "monitoring")}>
                <b>{t.id}</b>
                <span>{t.subject}</span>
                <SlaCell t={t} />
              </button>
            ))
          )}
        </Panel>
      </div>
      <div className="grid-2">
        <Panel title="Resolution status">
          <Donut
            center={d.length}
            data={Object.entries(status).map(([name, value]) => ({ name, value }))}
          />
        </Panel>
        <Panel title="Department service statistics">
          <HBars data={Object.entries(cats).map(([label, value]) => ({ label, value }))} />
        </Panel>
      </div>
    </>
  );
}

export function TicketTracking() {
  const d = useDept();
  const open = useOpen();
  const [q, setQ] = useState("");
  const [sel, setSel] = useState(d[0]?.id || "");
  const list = d.filter((t) =>
    `${t.id} ${t.subject} ${t.employee}`.toLowerCase().includes(q.toLowerCase()),
  );
  const t = d.find((x) => x.id === sel) || list[0];
  const lanes: [string, string[]][] = [
    ["Pending approval", ["Pending Approval"]],
    ["Awaiting IT", ["Open", "Pending Assignment"]],
    ["In progress", ["Assigned", "In Progress", "Reopened"]],
    ["Waiting / escalated", ["Awaiting User Response", "Escalated"]],
    ["Resolved / closed", ["Resolved", "Closed", "Rejected"]],
  ];
  return (
    <>
      <PageHeader
        eyebrow="Department scope"
        title="Ticket tracking"
        desc="Follow any department ticket through the approval and support workflow."
      />
      <div className="tracking">
        <Panel title="Find a ticket">
          <div className="search search--block">
            <input
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Search ID, subject or employee…"
              aria-label="Search tickets"
            />
          </div>
          <div className="track-list">
            {list.map((x) => (
              <button
                key={x.id}
                className={x.id === t?.id ? "on" : ""}
                onClick={() => setSel(x.id)}
              >
                <b>{x.id}</b>
                <span>{x.subject}</span>
                <Badge>{x.status}</Badge>
              </button>
            ))}
            {list.length === 0 && <Empty title="No matching tickets" />}
          </div>
        </Panel>
        {t ? (
          <Panel
            title={t.subject}
            desc={`${t.id} · ${t.employee}`}
            actions={
              <button className="btn btn--secondary btn--sm" onClick={() => open(t.id, "tracking")}>
                Open details
              </button>
            }
          >
            <Stepper steps={stepsFor(t)} />
            <h4 className="sub-title">Progress history</h4>
            <Timeline events={t.timeline} />
          </Panel>
        ) : (
          <Panel>
            <Empty title="Select a ticket to track" />
          </Panel>
        )}
      </div>
      <h3 className="section-title">Department workflow board</h3>
      <div className="lanes">
        {lanes.map(([label, sts]) => {
          const items = d.filter((x) => sts.includes(x.status));
          return (
            <section key={label} className="lane">
              <header>
                {label}
                <i>{items.length}</i>
              </header>
              {items.map((x) => (
                <button key={x.id} className="lane-card" onClick={() => setSel(x.id)}>
                  <span className="mono link">{x.id}</span>
                  <b>{x.subject}</b>
                  <small>{x.employee}</small>
                  <Badge>{x.priority}</Badge>
                </button>
              ))}
              {items.length === 0 && <p className="muted">Nothing here</p>}
            </section>
          );
        })}
      </div>
    </>
  );
}

export function DeptReports() {
  const d = useDept();
  const [tab, setTab] = useState("monthly");
  const [range, setRange] = useState("All time");
  const days =
    range === "Last 7 days"
      ? 7
      : range === "Last 30 days"
        ? 30
        : range === "Last 90 days"
          ? 90
          : 9999;
  const r = d.filter((t) => Date.now() - new Date(t.created).getTime() <= days * 86400000);
  const trend = [...PM_TREND.values.slice(0, 5), d.length + 22];
  const byEmp = count(r, (t) => t.employee);
  const byCat = count(r, (t) => t.category);
  const pend = r.filter((t) => t.requiresApproval);
  const resolved = r.filter(isDone);
  return (
    <>
      <PageHeader
        eyebrow="Department scope"
        title="Department reports"
        desc="Operational reports for your department with date filters and export options."
        actions={
          <select
            className="select-inline"
            value={range}
            onChange={(e) => setRange(e.target.value)}
            aria-label="Date range"
          >
            {["All time", "Last 7 days", "Last 30 days", "Last 90 days"].map((o) => (
              <option key={o}>{o}</option>
            ))}
          </select>
        }
      />
      <Tabs
        active={tab}
        onChange={setTab}
        tabs={[
          { id: "monthly", label: "Monthly ticket report" },
          { id: "employee", label: "Volume by employee" },
          { id: "category", label: "Category analysis" },
          { id: "approval", label: "Pending approval report" },
          { id: "resolution", label: "Resolution statistics" },
        ]}
      />
      {tab === "monthly" && (
        <>
          <Panel title="Monthly ticket volume">
            <BarChart
              labels={PM_TREND.labels}
              series={[
                { name: "Created", color: "#2563eb", values: trend },
                {
                  name: "Resolved",
                  color: "#16a34a",
                  values: trend.map((v) => Math.max(0, v - 3)),
                },
              ]}
            />
          </Panel>
          <ReportTable
            name="monthly-ticket-report"
            headers={["Month", "Tickets created", "Tickets resolved", "Resolution rate"]}
            rows={PM_TREND.labels.map((l, i) => [
              l,
              trend[i],
              Math.max(0, trend[i] - 3),
              `${Math.round(((trend[i] - 3) / trend[i]) * 100)}%`,
            ])}
          />
        </>
      )}
      {tab === "employee" && (
        <>
          <Panel title="Ticket volume by employee">
            <HBars data={Object.entries(byEmp).map(([label, value]) => ({ label, value }))} />
          </Panel>
          <ReportTable
            name="volume-by-employee"
            headers={["Employee", "Tickets", "Open", "Resolved"]}
            rows={Object.keys(byEmp).map((e) => [
              e,
              byEmp[e],
              r.filter((t) => t.employee === e && isActive(t)).length,
              r.filter((t) => t.employee === e && isDone(t)).length,
            ])}
          />
        </>
      )}
      {tab === "category" && (
        <>
          <Panel title="Category analysis">
            <Donut
              center={r.length}
              data={Object.entries(byCat).map(([name, value]) => ({ name, value }))}
            />
          </Panel>
          <ReportTable
            name="category-analysis"
            headers={["Category", "Tickets", "Share"]}
            rows={Object.keys(byCat).map((c) => [
              c,
              byCat[c],
              `${Math.round((byCat[c] / Math.max(r.length, 1)) * 100)}%`,
            ])}
          />
        </>
      )}
      {tab === "approval" && (
        <ReportTable
          name="pending-approval-report"
          headers={[
            "Request ID",
            "Employee",
            "Request type",
            "Approval status",
            "Submitted",
            "Decision by",
          ]}
          rows={pend.map((t) => [
            t.id,
            t.employee,
            t.requestType,
            t.approvalStatus,
            fmtDate(t.created),
            t.approval.by || "—",
          ])}
        />
      )}
      {tab === "resolution" && (
        <>
          <StatGrid cols={3}>
            <StatCard
              label="Resolved / closed"
              value={resolved.length}
              icon={CheckCircle2}
              tone="green"
            />
            <StatCard
              label="Average CSAT"
              value={(
                resolved.filter((t) => t.csat).reduce((a, t) => a + (t.csat || 0), 0) /
                Math.max(1, resolved.filter((t) => t.csat).length)
              ).toFixed(1)}
              icon={Check}
              tone="amber"
              detail="Out of 5"
            />
            <StatCard
              label="SLA met"
              value={`${Math.round((resolved.filter((t) => !slaInfo(t).breached).length / Math.max(resolved.length, 1)) * 100)}%`}
              icon={ClipboardCheck}
            />
          </StatGrid>
          <ReportTable
            name="resolution-statistics"
            headers={["Ticket", "Subject", "Technician", "Status", "Root cause", "CSAT"]}
            rows={resolved.map((t) => [
              t.id,
              t.subject,
              t.technician,
              t.status,
              t.resolution?.rootCause || "—",
              t.csat ?? "—",
            ])}
          />
        </>
      )}
    </>
  );
}
