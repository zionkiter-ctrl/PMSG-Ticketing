import { useState } from "react";
import {
  Activity,
  ArrowUpRight,
  CheckCircle2,
  FilePlus2,
  MessageSquare,
  UserPlus,
  Zap,
  Clock,
  Inbox,
  LifeBuoy,
  MailQuestion,
  Phone,
  Plus,
  RefreshCw,
  Send,
  TicketCheck,
} from "lucide-react";
import { useStore } from "../store";
import {
  Badge,
  Donut,
  Empty,
  Faq,
  FormFields,
  PageHeader,
  Panel,
  StatCard,
  StatGrid,
  Tabs,
  useForm,
  type Field,
  Avatar,
} from "../ui";
import { TicketTable, useOpen } from "./Tickets";
import { ago, fmtDate, isActive } from "../lib";
import { FAQS, ME } from "../seed";
import { kindIcon } from "../shell";
import type { Ticket } from "../types";

const activityIcon = (text: string) => {
  const t = text.toLowerCase();
  if (/escalat/.test(t)) return Zap;
  if (/resolv|closed|approved/.test(t)) return CheckCircle2;
  if (/assign/.test(t)) return UserPlus;
  if (/repl|message|comment|respon|info/.test(t)) return MessageSquare;
  if (/creat|submit|generated|draft/.test(t)) return FilePlus2;
  if (/status|progress|updated/.test(t)) return ArrowUpRight;
  return Activity;
};

const mineOf = (tickets: Ticket[]) => tickets.filter((t) => t.employee === ME.employee);

export function EmployeeDashboard() {
  const s = useStore();
  const { db, go, toast } = s;
  const open = useOpen();
  const mine = mineOf(db.tickets);
  const real = mine.filter((t) => t.status !== "Draft");
  const activity = real
    .flatMap((t) =>
      t.timeline.map((e) => ({
        ...e,
        id: t.id,
        subject: t.subject,
        status: t.status,
        supportGroup: t.supportGroup || "ITG SUPPORT",
      })),
    )
    .sort((a, b) => b.time.localeCompare(a.time))
    .slice(0, 6);
  const notices = db.notices
    .filter((n) => n.role === "employee")
    .sort((a, b) => b.time.localeCompare(a.time))
    .slice(0, 4);
  const openTickets = real.filter(isActive);
  const inProg = real.filter((t) => t.status === "In Progress").length;
  const awaiting = real.filter((t) => t.status === "Awaiting User Response").length;
  const resolved = real.filter((t) => t.status === "Resolved").length;
  const closed = real.filter((t) => t.status === "Closed").length;
  const quickFields: Field[] = [
    {
      name: "subject",
      label: "What do you need help with?",
      required: true,
      minLength: 5,
      placeholder: "e.g. Laptop will not connect to Wi-Fi",
      full: true,
    },
    {
      name: "category",
      label: "Category",
      type: "select",
      options: db.categories.map((c) => c.name),
    },
    {
      name: "supportGroup",
      label: "Support Group",
      type: "select",
      options: ["ITG SUPPORT", "CCG SUPPORT"],
      required: true,
      placeholder: "Select support group",
    },
    {
      name: "description",
      label: "Details",
      type: "textarea",
      rows: 3,
      required: true,
      minLength: 15,
    },
  ];
  const quick = useForm(quickFields, { category: "Hardware", supportGroup: "" });
  const submitQuick = () => {
    const ok = quick.validate();
    const noGroup = !quick.values.supportGroup;
    if (noGroup) quick.setErrors((e) => ({ ...e, supportGroup: "Please select a support group" }));
    if (!ok || noGroup) return;
    const cat = db.categories.find((c) => c.name === quick.values.category);
    const id = s.createTicket(
      {
        ...quick.values,
        requestType: "Incident",
        subcategory: cat?.subcategories[0] || "",
        department: db.profiles.employee.department,
        location: "Makati Head Office",
        priority: "Medium",
        impact: "Medium",
        urgency: "Medium",
      },
      false,
    );
    toast(`Ticket ${id} submitted.`);
    quick.setValues({ subject: "", category: "Hardware", supportGroup: "", description: "" });
    open(id, "tickets");
  };
  return (
    <>
      <PageHeader
        eyebrow={new Date().toLocaleDateString("en-US", {
          weekday: "long",
          month: "long",
          day: "numeric",
        })}
        title={`Good ${new Date().getHours() < 12 ? "morning" : new Date().getHours() < 18 ? "afternoon" : "evening"}, ${s.me.name.split(" ")[0]}`}
        desc="Track your IT tickets and service requests in one place."
        actions={
          <button className="btn btn--primary" onClick={() => go("create")}>
            <Plus size={16} /> Create ticket
          </button>
        }
      />
      <StatGrid cols={5}>
        <StatCard
          label="Total tickets"
          value={real.length}
          detail={`${mine.length - real.length} draft(s)`}
          icon={TicketCheck}
          onClick={() => go("tickets")}
        />
        <StatCard
          label="Open tickets"
          value={openTickets.length}
          detail="Awaiting action"
          icon={Inbox}
          tone="cyan"
          onClick={() => go("tickets")}
        />
        <StatCard
          label="In progress"
          value={inProg}
          detail="Being worked on"
          icon={RefreshCw}
          tone="violet"
          onClick={() => go("tickets")}
        />
        <StatCard
          label="Awaiting response"
          value={awaiting}
          detail="IT needs your reply"
          icon={Clock}
          tone="amber"
          onClick={() => go("tickets")}
        />
        <StatCard
          label="Resolved"
          value={resolved}
          detail={`${closed} closed`}
          icon={CheckCircle2}
          tone="green"
          onClick={() => go("tickets")}
        />
      </StatGrid>
      <div className="grid-2-1">
        <Panel
          className="employee-activity-card"
          title="Recent Activity"
          actions={
            <button className="link-btn" onClick={() => go("tickets")}>
              View all
            </button>
          }
        >
          {activity.length === 0 ? (
            <Empty
              title="No recent activity yet"
              text="Updates to your tickets will appear here."
            />
          ) : (
            <ul className="employee-activity">
              {activity.map((a, i) => {
                const Icon = activityIcon(a.text);
                return (
                  <li key={i}>
                    <button
                      onClick={() => open(a.id, "tickets")}
                      title={`${a.text} - ${a.id} ${a.subject}`}
                    >
                      <span className="act-icon">
                        <Icon size={15} />
                      </span>
                      <b className="mono">{a.id}</b>
                      <span className="employee-activity__title">
                        <b>{a.subject}</b>
                        <time>{ago(a.time)}</time>
                      </span>
                      <Badge tone={a.supportGroup === "CCG SUPPORT" ? "ccg" : "itg"}>
                        {a.supportGroup === "CCG SUPPORT" ? "CCG" : "ITG"}
                      </Badge>
                      <Badge>{a.status}</Badge>
                      <time>{ago(a.time)}</time>
                    </button>
                  </li>
                );
              })}
            </ul>
          )}
        </Panel>
        <Panel title="Ticket status overview">
          <Donut
            center={real.length}
            data={[
              {
                name: "Open / pending",
                value: openTickets.length - inProg - awaiting,
                color: "#2563eb",
              },
              { name: "In progress", value: inProg, color: "#7c3aed" },
              { name: "Awaiting response", value: awaiting, color: "#f59e0b" },
              { name: "Resolved", value: resolved, color: "#16a34a" },
              { name: "Closed", value: closed, color: "#94a3b8" },
            ]}
          />
        </Panel>
      </div>
      <div className="grid-3">
        <Panel title="Quick submit ticket" desc="Report a common problem in seconds.">
          <FormFields fields={quickFields} form={quick} />
          <div className="form-actions">
            <button className="btn btn--primary" onClick={submitQuick}>
              <Send size={15} /> Submit
            </button>
          </div>
        </Panel>
        <Panel
          title="Recent notifications"
          actions={
            <button className="link-btn" onClick={() => go("notifications")}>
              View all
            </button>
          }
        >
          {notices.map((n) => {
            const Icon = kindIcon(n.kind);
            return (
              <button
                key={n.id}
                className="notice-item"
                onClick={() => (n.ticketId ? open(n.ticketId, "tickets") : go("notifications"))}
              >
                <span className="notice-icon">
                  <Icon size={15} />
                </span>
                <span>
                  <b>{n.text}</b>
                  <small>{ago(n.time)}</small>
                </span>
              </button>
            );
          })}
        </Panel>
        <Panel
          title="Frequently asked questions"
          actions={
            <button className="link-btn" onClick={() => go("kb")}>
              Knowledge base
            </button>
          }
        >
          <Faq items={FAQS.slice(0, 4)} />
        </Panel>
      </div>
    </>
  );
}

export function MyTickets() {
  const { db, go } = useStore();
  const mine = mineOf(db.tickets);
  return (
    <>
      <PageHeader
        eyebrow="Employee portal"
        title="My tickets"
        desc="Search, filter and track every ticket you have submitted."
        actions={
          <button className="btn btn--primary" onClick={() => go("create")}>
            <Plus size={16} /> New ticket
          </button>
        }
      />
      <TicketTable rows={mine} variant="employee" from="tickets" exportName="my-tickets" />
    </>
  );
}

export function MyServiceRequests() {
  const { db, go } = useStore();
  const open = useOpen();
  const [tab, setTab] = useState("All");
  const reqs = mineOf(db.tickets).filter((t) => t.requestType !== "Incident");
  const types = ["All", ...Array.from(new Set(reqs.map((r) => r.requestType)))];
  const list = reqs.filter((r) => tab === "All" || r.requestType === tab);
  const stage = (t: Ticket) => {
    const labels = t.requiresApproval
      ? ["Submitted", "Manager approval", "IT assignment", "Fulfilment", "Completed"]
      : ["Submitted", "IT assignment", "Fulfilment", "Completed"];
    let cur = 0;
    const done = t.status === "Closed" || t.status === "Resolved";
    if (t.status === "Draft") cur = -1;
    else if (t.requiresApproval)
      cur =
        t.status === "Pending Approval" || t.approvalStatus === "Rejected"
          ? 1
          : ["Pending Assignment", "Pending Acceptance", "Open"].includes(t.status)
            ? 2
            : done
              ? 4
              : 3;
    else cur = ["Pending Assignment", "Open"].includes(t.status) ? 1 : done ? 3 : 2;
    return { labels, cur, failed: t.approvalStatus === "Rejected" };
  };
  return (
    <>
      <PageHeader
        eyebrow="Employee portal"
        title="My service requests"
        desc="Access, equipment, change and consultation requests with their approval progress."
        actions={
          <button
            className="btn btn--primary"
            onClick={() => go("create", { type: "Service Request" })}
          >
            <Plus size={16} /> New request
          </button>
        }
      />
      <Tabs
        active={tab}
        onChange={setTab}
        tabs={types.map((t) => ({
          id: t,
          label: t,
          count: t === "All" ? reqs.length : reqs.filter((r) => r.requestType === t).length,
        }))}
      />
      {list.length === 0 ? (
        <Panel>
          <Empty
            icon={LifeBuoy}
            title="No service requests"
            text="Submit a service, access or equipment request to see it here."
          />
        </Panel>
      ) : (
        <div className="request-list">
          {list.map((t) => {
            const st = stage(t);
            return (
              <article key={t.id} className="request-card">
                <header>
                  <div>
                    <span className="mono link">{t.id}</span>
                    <h3>{t.subject}</h3>
                    <small>
                      {t.requestType} · {t.category} · Submitted {fmtDate(t.created)}
                    </small>
                  </div>
                  <div className="request-card__badges">
                    <Badge>{t.status}</Badge>
                    <Badge>{t.priority}</Badge>
                  </div>
                </header>
                <ol className="mini-steps">
                  {st.labels.map((l, i) => (
                    <li
                      key={l}
                      className={
                        i < st.cur ? "done" : i === st.cur ? (st.failed ? "failed" : "current") : ""
                      }
                    >
                      <i />
                      <span>{l}</span>
                    </li>
                  ))}
                </ol>
                <footer>
                  <span className="muted">
                    {t.approvalStatus === "Rejected"
                      ? `Rejected by ${t.approval.by}: ${t.approval.comment}`
                      : t.status === "Pending Approval"
                        ? `Waiting for ${t.pm}`
                        : `${t.supportGroup || "ITG SUPPORT"} · ${t.status}`}
                  </span>
                  <button
                    className="btn btn--secondary btn--sm"
                    onClick={() =>
                      t.status === "Draft"
                        ? go("create", { draftId: t.id })
                        : open(t.id, "requests")
                    }
                  >
                    {t.status === "Draft" ? "Continue draft" : "View details"}
                  </button>
                </footer>
              </article>
            );
          })}
        </div>
      )}
    </>
  );
}

export function HelpSupport() {
  const s = useStore();
  const { go, toast } = s;
  const fields: Field[] = [
    { name: "subject", label: "Subject", required: true, minLength: 5, full: true },
    {
      name: "topic",
      label: "Topic",
      type: "select",
      options: [
        "Using the ticketing system",
        "Account or login help",
        "Feedback or suggestion",
        "Other",
      ],
    },
    {
      name: "message",
      label: "How can the IT Service Desk help?",
      type: "textarea",
      required: true,
      minLength: 15,
    },
  ];
  const form = useForm(fields);
  return (
    <>
      <PageHeader
        eyebrow="Employee portal"
        title="Help & support"
        desc="Get answers quickly or contact the IT Service Desk."
      />
      <StatGrid cols={3}>
        <StatCard
          icon={Phone}
          label="Service desk hotline"
          value="Local 2200"
          detail="Mon–Fri · 8:00 AM – 6:00 PM"
        />
        <StatCard
          icon={MailQuestion}
          label="Email"
          value="itservicedesk@dci.com.ph"
          detail="Responses within 4 business hours"
          tone="violet"
        />
        <StatCard
          icon={Activity}
          label="Critical outages"
          value="Local 2299"
          detail="24/7 on-call support"
          tone="red"
        />
      </StatGrid>
      <div className="grid-2-1">
        <Panel
          title="Contact the IT Service Desk"
          desc="For general questions about the ticketing system. For IT problems, create a ticket instead."
        >
          <FormFields fields={fields} form={form} />
          <div className="form-actions">
            <button className="btn btn--ghost" onClick={() => go("create")}>
              Create a ticket instead
            </button>
            <button
              className="btn btn--primary"
              onClick={() => {
                if (form.validate()) {
                  s.addNotice(
                    "itg",
                    `Help request from ${s.me.name}: ${form.values.subject}`,
                    "info",
                  );
                  toast("Message sent to the IT Service Desk.");
                  form.setValues({ subject: "", topic: "Using the ticketing system", message: "" });
                }
              }}
            >
              <Send size={15} /> Send message
            </button>
          </div>
        </Panel>
        <Panel title="Frequently asked questions">
          <Faq items={FAQS} />
        </Panel>
      </div>
    </>
  );
}
