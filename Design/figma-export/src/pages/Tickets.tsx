import { useEffect, useRef, useState, type ReactNode } from "react";
import {
  ArrowLeft,
  BarChart3,
  CircleHelp,
  Monitor,
  Check,
  CheckCircle2,
  Clock,
  ClipboardCheck,
  Edit3,
  Flag,
  Link2,
  Lock,
  MessageSquare,
  Paperclip,
  Play,
  RefreshCw,
  RotateCcw,
  Send,
  ShieldCheck,
  Trash2,
  Upload,
  UserPlus,
  X,
  Zap,
} from "lucide-react";
import { canSee, TRANSITIONS, useStore } from "../store";
import type { Priority, Status, Ticket } from "../types";
import {
  Avatar,
  Badge,
  Col,
  Confirm,
  DataTable,
  Empty,
  FilterDef,
  FormModal,
  Modal,
  Panel,
  Rating,
  Stepper,
  Tabs,
  Timeline,
  type MenuItem,
  ActionMenu,
  PageHeader,
} from "../ui";
import { ago, cx, fmtDate, fmtDT, isActive, isoIn, slaInfo, uid } from "../lib";
import { LOCATIONS, ME } from "../seed";

export const PRIORITIES: Priority[] = ["Critical", "High", "Medium", "Low"];
export const LEVELS = ["Low", "Medium", "High"];
const SKILL_FOR: Record<string, string> = {
  Network: "Networking",
  Hardware: "Hardware repair",
  Printer: "Printers & peripherals",
  Software: "Windows & Microsoft 365",
  Email: "Email systems",
  Security: "Cybersecurity",
  "Account Access": "Identity & access",
  "System/Application": "ERP / Applications",
};

export function useTick(ms = 30000) {
  const [, set] = useState(0);
  useEffect(() => {
    const i = setInterval(() => set((n) => n + 1), ms);
    return () => clearInterval(i);
  }, [ms]);
}

export const SlaCell = ({ t }: { t: Ticket }) => {
  const i = slaInfo(t);
  return <span className={`sla sla--${i.tone}`}>{i.label}</span>;
};

/* ---------- Action modals shared by tables, queues and detail pages ---------- */
export function useTicketModals() {
  const s = useStore();
  const { db, toast, role } = s;
  const [node, setNode] = useState<ReactNode>(null);
  const close = () => setNode(null);
  const load = (name: string) =>
    db.tickets.filter((x) => x.technician === name && isActive(x)).length;
  const techOptions = (cat?: string) =>
    [...db.techs]
      .filter((t) => t.status === "Active")
      .sort(
        (a, b) =>
          Number(b.skills.includes(SKILL_FOR[cat || ""])) -
          Number(a.skills.includes(SKILL_FOR[cat || ""])),
      )
      .map(
        (t) =>
          `${t.name} — ${load(t.name)} active${t.skills.includes(SKILL_FOR[cat || ""]) ? " · skill match" : ""}`,
      );

  const intro = (t: Ticket) => (
    <div className="mini-card">
      <div>
        <b>{t.id}</b>
        <Badge>{t.priority}</Badge>
        <Badge>{t.status}</Badge>
      </div>
      <p>{t.subject}</p>
      <small>
        {t.category} · {t.department} · {t.employee}
      </small>
    </div>
  );

  const api = {
    assign(ts: Ticket[]) {
      const t = ts[0];
      const reassign = ts.length === 1 && !!t.technician;
      setNode(
        <FormModal
          title={
            ts.length > 1
              ? `Assign ${ts.length} tickets`
              : reassign
                ? "Reassign ticket"
                : "Assign ticket"
          }
          subtitle={
            ts.length > 1 ? "The selected technician will receive all selected tickets." : undefined
          }
          intro={
            ts.length === 1 ? (
              <>
                {intro(t)}
                <p className="hint">
                  Required skill: <b>{SKILL_FOR[t.category] || "General IT support"}</b>
                </p>
              </>
            ) : undefined
          }
          fields={[
            {
              name: "technician",
              label: "Available technician",
              type: "select",
              options: techOptions(t.category),
              required: true,
              help: "Workload shows currently active tickets per technician.",
            },
            { name: "priority", label: "Priority", type: "select", options: PRIORITIES },
            {
              name: "notes",
              label: "Assignment notes",
              type: "textarea",
              rows: 3,
              placeholder: "Context or instructions for the technician",
            },
          ]}
          initial={{ priority: t.priority }}
          submitLabel={reassign ? "Reassign" : "Assign"}
          onSubmit={(v) => {
            const name = String(v.technician).split(" — ")[0];
            ts.forEach((x) =>
              x.technician
                ? s.reassign(x.id, name, v.notes, x.technician, v.priority)
                : s.assign(x.id, name, v.notes, v.priority),
            );
            toast(
              `${ts.length > 1 ? `${ts.length} tickets` : t.id} ${reassign ? "reassigned" : "assigned"} to ${name}.`,
            );
          }}
          onClose={close}
        />,
      );
    },
    priority(t: Ticket) {
      setNode(
        <FormModal
          title="Change priority"
          intro={intro(t)}
          fields={[
            {
              name: "priority",
              label: "New priority",
              type: "select",
              options: PRIORITIES,
              required: true,
            },
            {
              name: "reason",
              label: "Reason for change",
              type: "textarea",
              rows: 3,
              required: true,
            },
          ]}
          initial={{ priority: t.priority }}
          submitLabel="Update priority"
          onSubmit={(v) => {
            s.changePriority(t.id, v.priority, v.reason);
            toast(`Priority of ${t.id} changed to ${v.priority}. SLA deadline recalculated.`);
          }}
          onClose={close}
        />,
      );
    },
    escalate(t: Ticket) {
      const toSupport = role === "support";
      setNode(
        <FormModal
          title={toSupport ? "Escalate to IT Group Manager" : "Escalate ticket"}
          intro={intro(t)}
          fields={[
            {
              name: "level",
              label: "Escalation level",
              type: "select",
              options: toSupport
                ? ["Level 3 – ITG Manager", "Level 2 – Subject Matter Expert"]
                : [
                    "Level 2 – Subject Matter Expert",
                    "Level 3 – ITG Manager",
                    "Vendor / external support",
                  ],
              required: true,
            },
            {
              name: "responsible",
              label: "Responsible personnel",
              type: "select",
              options: toSupport
                ? ["Rafael Villanueva"]
                : [
                    "Rafael Villanueva",
                    ...db.techs.filter((x) => x.status === "Active").map((x) => x.name),
                  ],
              required: true,
            },
            {
              name: "reason",
              label: "Escalation reason",
              type: "textarea",
              rows: 3,
              required: true,
              minLength: 10,
              placeholder: "Explain why this needs escalation and what has been tried",
            },
            {
              name: "target",
              label: "Resolution target date",
              type: "date",
              required: true,
              validate: (v) =>
                new Date(v) < new Date(new Date().toDateString())
                  ? "Target date cannot be in the past."
                  : undefined,
            },
          ]}
          initial={{ target: isoIn(24).slice(0, 10) }}
          submitLabel="Escalate"
          onSubmit={(v) => {
            s.escalate(t.id, v as any);
            toast(`${t.id} escalated to ${v.responsible}.`);
          }}
          onClose={close}
        />,
      );
    },
    edit(t: Ticket) {
      setNode(
        <FormModal
          title="Edit ticket"
          subtitle={t.id}
          size="lg"
          fields={[
            { name: "subject", label: "Subject", required: true, full: true },
            {
              name: "category",
              label: "Category",
              type: "select",
              options: db.categories.filter((c) => c.status === "Active").map((c) => c.name),
              required: true,
            },
            {
              name: "subcategory",
              label: "Subcategory",
              type: "select",
              optionsFor: (a) =>
                db.categories.find((c) => c.name === a.category)?.subcategories || [],
            },
            {
              name: "department",
              label: "Department",
              type: "select",
              options: db.departments.map((d) => d.name),
            },
            { name: "location", label: "Location", type: "select", options: LOCATIONS },
            { name: "impact", label: "Impact", type: "select", options: LEVELS },
            { name: "urgency", label: "Urgency", type: "select", options: LEVELS },
            { name: "description", label: "Description", type: "textarea", required: true },
          ]}
          initial={t}
          submitLabel="Save changes"
          onSubmit={(v) => {
            s.editTicket(t.id, v as Partial<Ticket>);
            toast(`${t.id} updated.`);
          }}
          onClose={close}
        />,
      );
    },
    resolve(t: Ticket) {
      setNode(
        <FormModal
          title="Resolve ticket"
          subtitle="Document the solution before closing out this ticket."
          size="lg"
          intro={intro(t)}
          fields={[
            {
              name: "rootCause",
              label: "Root cause",
              type: "select",
              options: [
                "Configuration error",
                "Hardware fault",
                "Software defect",
                "User permissions",
                "User error",
                "Network / infrastructure",
                "Third-party / vendor",
                "Unknown",
              ],
              required: true,
            },
            {
              name: "category",
              label: "Resolution category",
              type: "select",
              options: [
                "Fixed",
                "Workaround provided",
                "Replaced",
                "Access granted",
                "Information provided",
                "No fault found",
              ],
              required: true,
            },
            {
              name: "description",
              label: "Resolution description",
              type: "textarea",
              required: true,
              minLength: 10,
            },
            {
              name: "troubleshooting",
              label: "Troubleshooting performed",
              type: "textarea",
              required: true,
            },
            { name: "timeSpent", label: "Time spent", placeholder: "e.g. 1h 30m", required: true },
            { name: "date", label: "Resolution date", type: "date", required: true },
            { name: "files", label: "Attachments", type: "file" },
          ]}
          initial={{ date: new Date().toISOString().slice(0, 10) }}
          submitLabel="Mark as resolved"
          onSubmit={(v) => {
            s.resolve(t.id, v);
            if (v.files.length) s.addAttachment(t.id, v.files);
            toast(`${t.id} resolved. The employee was notified to confirm.`);
          }}
          onClose={close}
        />,
      );
    },
    requestInfo(t: Ticket) {
      setNode(
        <FormModal
          title="Request more information"
          intro={intro(t)}
          fields={[
            {
              name: "text",
              label: "What do you need from the employee?",
              type: "textarea",
              required: true,
              minLength: 8,
            },
          ]}
          submitLabel="Send request"
          onSubmit={(v) => {
            s.requestInfo(t.id, v.text);
            toast("Request sent. Ticket status is now Awaiting User Response.");
          }}
          onClose={close}
        />,
      );
    },
    upload(t: Ticket) {
      setNode(
        <FormModal
          title="Upload attachment"
          subtitle={t.id}
          fields={[
            {
              name: "files",
              label: "Files",
              type: "file",
              required: true,
              help: "PNG, JPG, PDF, DOCX, XLSX up to 10 MB each (simulated upload).",
            },
          ]}
          submitLabel="Upload"
          onSubmit={(v) => {
            s.addAttachment(t.id, v.files);
            toast(`${v.files.length} file(s) attached to ${t.id}.`);
          }}
          onClose={close}
        />,
      );
    },
    status(t: Ticket) {
      const allowed = TRANSITIONS[t.status].filter((x) =>
        role === "support"
          ? ["In Progress", "Awaiting User Response"].includes(x)
          : ["Pending Assignment", "In Progress", "Awaiting User Response"].includes(x),
      );
      if (!allowed.length) {
        toast(`No valid status change is available from "${t.status}" for your role.`, "info");
        return;
      }
      setNode(
        <FormModal
          title="Change status"
          subtitle={`Current status: ${t.status}. Only valid transitions are listed.`}
          fields={[
            {
              name: "status",
              label: "New status",
              type: "select",
              options: allowed,
              required: true,
            },
            {
              name: "note",
              label: "Note",
              type: "textarea",
              rows: 3,
              help: "Shown to the employee when the status is Awaiting User Response.",
            },
          ]}
          submitLabel="Update status"
          onSubmit={(v) => {
            if (v.status === "Awaiting User Response" && !v.note.trim())
              return "A note is required when waiting on the employee.";
            s.setStatus(t.id, v.status as Status, v.note);
            toast(`${t.id} is now ${v.status}.`);
          }}
          onClose={close}
        />,
      );
    },
    confirmResolution(t: Ticket) {
      setNode(
        <FormModal
          title="Confirm resolution"
          subtitle="Confirming closes this ticket. Please rate your experience."
          intro={intro(t)}
          fields={[
            { name: "rating", label: "Satisfaction rating (CSAT)", type: "rating", required: true },
            { name: "comment", label: "Feedback (optional)", type: "textarea", rows: 3 },
          ]}
          submitLabel="Confirm and close"
          onSubmit={(v) => {
            s.confirmResolution(t.id, v.rating, v.comment);
            toast("Thank you. Resolution confirmed and ticket closed.");
          }}
          onClose={close}
        />,
      );
    },
    reopen(t: Ticket) {
      setNode(
        <FormModal
          title={role === "employee" ? "Request reopening" : "Reopen ticket"}
          intro={intro(t)}
          fields={[
            {
              name: "reason",
              label: "Why should this ticket be reopened?",
              type: "textarea",
              required: true,
              minLength: 8,
            },
          ]}
          submitLabel="Reopen ticket"
          onSubmit={(v) => {
            s.reopen(t.id, v.reason);
            toast(`${t.id} reopened and returned to IT.`);
          }}
          onClose={close}
        />,
      );
    },
    addInfo(t: Ticket) {
      setNode(
        <FormModal
          title="Add information"
          intro={intro(t)}
          fields={[
            {
              name: "text",
              label: "Additional details",
              type: "textarea",
              required: true,
              minLength: 5,
            },
            { name: "files", label: "Attachments", type: "file" },
          ]}
          submitLabel="Send"
          onSubmit={(v) => {
            s.provideInfo(t.id, v.text);
            if (v.files.length) s.addAttachment(t.id, v.files);
            toast("Information added to your ticket.");
          }}
          onClose={close}
        />,
      );
    },
    note(t: Ticket) {
      setNode(
        <FormModal
          title="Add internal note"
          subtitle="Visible to IT personnel only. Employees cannot see internal notes."
          fields={[{ name: "text", label: "Internal note", type: "textarea", required: true }]}
          submitLabel="Add note"
          onSubmit={(v) => {
            s.addMessage(t.id, v.text, true);
            toast("Internal note added.");
          }}
          onClose={close}
        />,
      );
    },
    link(t: Ticket) {
      const options = db.tickets
        .filter((x) => x.id !== t.id && !t.related.includes(x.id) && x.status !== "Draft")
        .map((x) => `${x.id} — ${x.subject}`);
      setNode(
        <FormModal
          title="Link related ticket"
          intro={intro(t)}
          fields={[
            { name: "other", label: "Related ticket", type: "select", options, required: true },
          ]}
          submitLabel="Link tickets"
          onSubmit={(v) => {
            s.linkRelated(t.id, String(v.other).split(" — ")[0]);
            toast("Tickets linked.");
          }}
          onClose={close}
        />,
      );
    },
    close(t: Ticket) {
      if (t.status !== "Resolved") {
        toast(
          "Closure rule: only Resolved tickets with documented resolution can be closed.",
          "error",
        );
        return;
      }
      setNode(
        <FormModal
          title="Close ticket"
          subtitle="This ticket will be closed according to the configured closure rules."
          intro={intro(t)}
          fields={[{ name: "note", label: "Closure note", type: "textarea", rows: 3 }]}
          submitLabel="Close ticket"
          onSubmit={(v) => {
            s.closeTicket(t.id, v.note);
            toast(`${t.id} closed.`);
          }}
          onClose={close}
        />,
      );
    },
    deleteTicket(t: Ticket, after?: () => void) {
      setNode(
        <Confirm
          title={t.status === "Draft" ? "Delete draft?" : "Delete ticket?"}
          danger
          confirmLabel="Delete"
          message={
            <>
              Delete <b>{t.id}</b> – {t.subject}? This cannot be undone.
            </>
          }
          onConfirm={() => {
            s.deleteTicket(t.id);
            toast(`${t.id} deleted.`);
            after?.();
          }}
          onClose={close}
        />,
      );
    },
    approve(t: Ticket) {
      setNode(
        <FormModal
          title="Approve request"
          subtitle="Approval is recorded with your name, date and comments, then routed to the IT Group Manager."
          intro={intro(t)}
          fields={[
            { name: "comment", label: "Approval remarks (optional)", type: "textarea", rows: 3 },
          ]}
          submitLabel="Approve request"
          onSubmit={(v) => {
            s.approve(t.id, v.comment);
            toast(`${t.id} approved and sent to the IT Group Manager queue.`);
          }}
          onClose={close}
        />,
      );
    },
    reject(t: Ticket) {
      setNode(
        <FormModal
          title="Reject request"
          subtitle="A documented reason is required."
          intro={intro(t)}
          danger
          fields={[
            {
              name: "reason",
              label: "Rejection reason",
              type: "textarea",
              rows: 3,
              required: true,
              minLength: 10,
            },
          ]}
          submitLabel="Reject request"
          onSubmit={(v) => {
            s.reject(t.id, v.reason);
            toast(`${t.id} rejected. The employee was notified.`, "info");
          }}
          onClose={close}
        />,
      );
    },
    approvalInfo(t: Ticket) {
      setNode(
        <FormModal
          title="Request additional information"
          intro={intro(t)}
          fields={[
            {
              name: "text",
              label: "What information is needed?",
              type: "textarea",
              required: true,
              minLength: 8,
            },
          ]}
          submitLabel="Send request"
          onSubmit={(v) => {
            s.requestApprovalInfo(t.id, v.text);
            toast("Information request sent to the employee.");
          }}
          onClose={close}
        />,
      );
    },
    approvalComment(t: Ticket) {
      setNode(
        <FormModal
          title="Add approval comment"
          intro={intro(t)}
          fields={[{ name: "text", label: "Comment", type: "textarea", required: true }]}
          submitLabel="Add comment"
          onSubmit={(v) => {
            s.addApprovalComment(t.id, v.text);
            toast("Comment added to approval history.");
          }}
          onClose={close}
        />,
      );
    },
    decline(t: Ticket) {
      setNode(<DeclineAssignmentModal ticket={t} onClose={close} />);
    },
    review(t: Ticket) {
      setNode(<ReviewModal t={t} api={api} onClose={close} />);
    },
  };
  return { ...api, node, closeModal: close };
}

type Api = ReturnType<typeof useTicketModals>;

function DeclineAssignmentModal({ ticket, onClose }: { ticket: Ticket; onClose: () => void }) {
  const { declineAssignment, toast } = useStore();
  const [reason, setReason] = useState("");
  const [note, setNote] = useState("");
  return (
    <Modal
      title="Decline assignment"
      subtitle={`${ticket.id} · The ticket will automatically move to the next suitable staff member.`}
      onClose={onClose}
      footer={
        <>
          <button className="btn btn--secondary" onClick={onClose}>
            Cancel
          </button>
          <button
            className="btn btn--danger"
            disabled={!reason}
            onClick={() => {
              declineAssignment(ticket.id, reason, note);
              toast(`${ticket.id} declined and sent for reassignment.`, "info");
              onClose();
            }}
          >
            Decline assignment
          </button>
        </>
      }
    >
      <div className="form-grid form-grid--1">
        <div className="field">
          <label htmlFor="decline-reason">
            Reason <em>*</em>
          </label>
          <select
            id="decline-reason"
            value={reason}
            onChange={(event) => setReason(event.target.value)}
          >
            <option value="">Select a reason</option>
            <option>Outside my expertise</option>
            <option>Current workload</option>
            <option>Unavailable</option>
            <option>Conflict of assignment</option>
          </select>
        </div>
        <div className="field">
          <label htmlFor="decline-note">Optional note</label>
          <textarea
            id="decline-note"
            rows={3}
            value={note}
            onChange={(event) => setNote(event.target.value)}
            placeholder="Add context for the next assignee."
          />
        </div>
      </div>
    </Modal>
  );
}

function ReviewModal({
  t,
  api,
  onClose,
}: {
  t: Ticket;
  api: Pick<Api, "approve" | "reject" | "approvalInfo" | "approvalComment">;
  onClose: () => void;
}) {
  const { db } = useStore();
  const live = db.tickets.find((x) => x.id === t.id) || t;
  const pending = live.status === "Pending Approval";
  return (
    <Modal
      title="Review approval request"
      subtitle={`${live.id} · Submitted ${fmtDate(live.created)}`}
      size="lg"
      onClose={onClose}
      footer={
        <>
          <button className="btn btn--ghost" onClick={onClose}>
            Close
          </button>
          {pending && (
            <>
              <button className="btn btn--secondary" onClick={() => api.approvalComment(live)}>
                Add comment
              </button>
              <button className="btn btn--secondary" onClick={() => api.approvalInfo(live)}>
                Request information
              </button>
              <button className="btn btn--danger" onClick={() => api.reject(live)}>
                Reject
              </button>
              <button className="btn btn--primary" onClick={() => api.approve(live)}>
                Approve
              </button>
            </>
          )}
        </>
      }
    >
      <dl className="kv kv--2">
        <div>
          <dt>Employee</dt>
          <dd>{live.employee}</dd>
        </div>
        <div>
          <dt>Department</dt>
          <dd>{live.department}</dd>
        </div>
        <div>
          <dt>Request type</dt>
          <dd>{live.requestType}</dd>
        </div>
        <div>
          <dt>Category</dt>
          <dd>
            {live.category} / {live.subcategory}
          </dd>
        </div>
        <div>
          <dt>Priority</dt>
          <dd>
            <Badge>{live.priority}</Badge>
          </dd>
        </div>
        <div>
          <dt>Approval status</dt>
          <dd>
            <Badge>{live.approvalStatus}</Badge>
          </dd>
        </div>
      </dl>
      <h4 className="sub-title">Subject</h4>
      <p>{live.subject}</p>
      <h4 className="sub-title">Business justification</h4>
      <p className="quote">{live.justification || live.description}</p>
      <h4 className="sub-title">Approval history</h4>
      <Timeline
        events={live.timeline.filter((e) =>
          /approv|reject|information|People Manager|comment/i.test(e.text),
        )}
      />
      {live.approval.comments.map((c, i) => (
        <p key={i} className="quote">
          <b>{c.by}:</b> {c.text}
        </p>
      ))}
    </Modal>
  );
}

/* ---------- Ticket table ---------- */
const dateOpts = ["All dates", "Today", "Last 3 days", "Last 7 days", "Last 30 days"];
const withinDays = (iso: string, label: string) => {
  const days =
    label === "Today" ? 1 : label === "Last 3 days" ? 3 : label === "Last 7 days" ? 7 : 30;
  return Date.now() - new Date(iso).getTime() <= days * 86400000;
};

export function TicketTable({
  rows,
  variant,
  from,
  exportName,
  bulk,
  pageSize,
}: {
  rows: Ticket[];
  variant: "employee" | "pm" | "itg" | "support";
  from: string;
  exportName: string;
  bulk?: boolean;
  pageSize?: number;
}) {
  const s = useStore();
  const { db, go, toast } = s;
  const m = useTicketModals();
  useTick();
  const view = (t: Ticket) => go("ticket", { id: t.id, from });
  const uniq = (f: (t: Ticket) => string) => [
    "All",
    ...Array.from(new Set(rows.map(f)))
      .filter(Boolean)
      .sort(),
  ];

  const idCol: Col<Ticket> = {
    key: "id",
    label: "Ticket ID",
    sort: (t) => t.id,
    render: (t) => <b className="mono link">{t.id}</b>,
  };
  const subj = (label = "Subject"): Col<Ticket> => ({
    key: "subject",
    label,
    sort: (t) => t.subject,
    render: (t) => (
      <span className="cell-main">
        {t.subject}
        <small>{t.requestType}</small>
      </span>
    ),
  });
  const emp: Col<Ticket> = {
    key: "employee",
    label: variant === "employee" ? "Requester" : "Employee",
    sort: (t) => t.employee,
    render: (t) => (
      <span className="person">
        <Avatar name={t.employee} size={26} />
        {t.employee}
      </span>
    ),
  };
  const dept: Col<Ticket> = {
    className: "col-xl",
    key: "department",
    label: "Department",
    sort: (t) => t.department,
    render: (t) => t.department,
  };
  const cat: Col<Ticket> = {
    key: "category",
    label: "Category",
    sort: (t) => t.category,
    render: (t) => t.category,
  };
  const pri: Col<Ticket> = {
    key: "priority",
    label: "Priority",
    sort: (t) => PRIORITIES.indexOf(t.priority),
    text: (t) => t.priority,
    render: (t) => <Badge>{t.priority}</Badge>,
  };
  const tech: Col<Ticket> = {
    key: "technician",
    label: variant === "support" ? "Assigned personnel" : "Assigned technician",
    sort: (t) => t.technician || "zzz",
    text: (t) => t.technician || "Unassigned",
    render: (t) =>
      t.technician ? (
        <span className="person">
          <Avatar name={t.technician} size={26} />
          {t.technician}
        </span>
      ) : (
        <span className="muted">Unassigned</span>
      ),
  };
  const group: Col<Ticket> = {
    key: "supportGroup",
    label: "Support group",
    sort: (t) => t.supportGroup || "ITG SUPPORT",
    render: (t) => (
      <Badge tone={t.supportGroup === "CCG SUPPORT" ? "ccg" : "itg"}>
        {t.supportGroup === "CCG SUPPORT" ? "CCG" : "ITG"}
      </Badge>
    ),
  };
  const appr: Col<Ticket> = {
    key: "approval",
    label: "Approval",
    sort: (t) => t.approvalStatus,
    render: (t) => <Badge>{t.approvalStatus}</Badge>,
  };
  const status: Col<Ticket> = {
    key: "status",
    label: "Status",
    sort: (t) => t.status,
    render: (t) => <Badge>{t.status}</Badge>,
  };
  const created: Col<Ticket> = {
    key: "created",
    label: variant === "employee" ? "Date submitted" : "Date created",
    sort: (t) => t.created,
    text: (t) => fmtDate(t.created),
    render: (t) => fmtDate(t.created),
  };
  const updated: Col<Ticket> = {
    className: "col-xl",
    key: "updated",
    label: "Last updated",
    sort: (t) => t.updated,
    text: (t) => fmtDT(t.updated),
    render: (t) => <span className="muted">{ago(t.updated)}</span>,
  };
  const sla: Col<Ticket> = {
    key: "sla",
    label: variant === "support" ? "SLA deadline" : "SLA deadline",
    sort: (t) => t.slaDeadline || "",
    text: (t) => (t.slaDeadline ? fmtDT(t.slaDeadline) : "—"),
    render: (t) => (
      <span className="cell-main">
        <SlaCell t={t} />
        <small>
          {t.slaDeadline && !["Resolved", "Closed"].includes(t.status) ? fmtDT(t.slaDeadline) : ""}
        </small>
      </span>
    ),
  };
  const assignedOn: Col<Ticket> = {
    key: "assigned",
    label: "Assigned date",
    sort: (t) => t.assignedDate || "",
    text: (t) => (t.assignedDate ? fmtDate(t.assignedDate) : "—"),
    render: (t) => (t.assignedDate ? fmtDate(t.assignedDate) : "—"),
  };

  const itgMenu = (t: Ticket): MenuItem[] => [
    {
      label: t.technician ? "Reassign" : "Assign",
      icon: UserPlus,
      onClick: () => m.assign([t]),
      hidden: !isActive(t) || ["Pending Approval"].includes(t.status),
    },
    { label: "Edit ticket", icon: Edit3, onClick: () => m.edit(t) },
    { label: "Change priority", icon: Flag, onClick: () => m.priority(t), hidden: !isActive(t) },
    {
      label: "Escalate",
      icon: Zap,
      onClick: () => m.escalate(t),
      hidden: !["Assigned", "In Progress", "Awaiting User Response"].includes(t.status),
    },
    {
      label: "Close ticket",
      icon: CheckCircle2,
      onClick: () => m.close(t),
      hidden: t.status !== "Resolved",
    },
    { label: "Delete", icon: Trash2, danger: true, onClick: () => m.deleteTicket(t) },
  ];
  const supportMenu = (t: Ticket): MenuItem[] => [
    {
      label: "Accept ticket",
      icon: Check,
      onClick: () => {
        s.acceptTicket(t.id);
        toast(`You accepted ${t.id}.`);
      },
      hidden: t.status !== "Pending Acceptance",
    },
    {
      label: "Decline assignment",
      icon: X,
      onClick: () => m.decline(t),
      hidden: t.status !== "Pending Acceptance",
    },
    {
      label: "Take ownership",
      icon: UserPlus,
      onClick: () => {
        s.claim(t.id);
        toast(`${t.id} is now assigned to you.`);
      },
      hidden: !!t.technician,
    },
    {
      label: "Start working",
      icon: Play,
      onClick: () => {
        s.setStatus(t.id, "In Progress");
        toast(`Work started on ${t.id}.`);
      },
      hidden: !["Assigned", "Reopened"].includes(t.status) || t.technician !== ME.support,
    },
    {
      label: "Request information",
      icon: MessageSquare,
      onClick: () => m.requestInfo(t),
      hidden: t.status !== "In Progress",
    },
    {
      label: "Escalate",
      icon: Zap,
      onClick: () => m.escalate(t),
      hidden: !["Assigned", "In Progress"].includes(t.status),
    },
    {
      label: "Resolve",
      icon: CheckCircle2,
      onClick: () => m.resolve(t),
      hidden: !["In Progress", "Awaiting User Response", "Escalated"].includes(t.status),
    },
  ];

  const actions: Col<Ticket> = {
    key: "actions",
    label: "Actions",
    render: (t) => (
      <div className="row-actions" onClick={(e) => e.stopPropagation()}>
        {variant === "employee" && t.status === "Draft" ? (
          <>
            <button
              className="btn btn--secondary btn--sm"
              onClick={() => go("create", { draftId: t.id })}
            >
              Edit draft
            </button>
            <button
              className="icon-btn"
              title="Delete draft"
              aria-label="Delete draft"
              onClick={() => m.deleteTicket(t)}
            >
              <Trash2 size={16} />
            </button>
          </>
        ) : (
          <>
            <button className="btn btn--secondary btn--sm" onClick={() => view(t)}>
              View
            </button>
            {variant === "pm" && t.status === "Pending Approval" && (
              <button className="btn btn--primary btn--sm" onClick={() => m.review(t)}>
                Review
              </button>
            )}
            {variant === "itg" && <ActionMenu items={itgMenu(t)} />}
            {variant === "support" && <ActionMenu items={supportMenu(t)} />}
          </>
        )}
      </div>
    ),
  };

  const colsBy = {
    employee: [idCol, subj(), group, cat, pri, created, status, updated, actions],
    pm: [idCol, emp, subj(), group, pri, status, created, actions],
    itg: [idCol, emp, dept, subj(), cat, pri, tech, appr, status, sla, created, updated, actions],
    support: [idCol, emp, dept, subj(), cat, pri, assignedOn, sla, status, actions],
  } as Record<string, Col<Ticket>[]>;

  const filters: FilterDef<Ticket>[] = [
    {
      key: "status",
      label: "Status",
      options: uniq((t) => t.status),
      match: (t, v) => t.status === v,
    },
    {
      key: "category",
      label: "Category",
      options: uniq((t) => t.category),
      match: (t, v) => t.category === v,
    },
    {
      key: "priority",
      label: "Priority",
      options: ["All", ...PRIORITIES],
      match: (t, v) => t.priority === v,
    },
    { key: "date", label: "Date", options: dateOpts, match: (t, v) => withinDays(t.created, v) },
    ...(variant === "itg"
      ? [
          {
            key: "dept",
            label: "Department",
            options: uniq((t) => t.department),
            match: (t: Ticket, v: string) => t.department === v,
          },
          {
            key: "tech",
            label: "Technician",
            options: ["All", "Unassigned", ...db.techs.map((x) => x.name)],
            match: (t: Ticket, v: string) =>
              v === "Unassigned" ? !t.technician : t.technician === v,
          },
          {
            key: "appr",
            label: "Approval",
            options: ["All", "Not Required", "Pending", "Approved", "Rejected", "Info Requested"],
            match: (t: Ticket, v: string) => t.approvalStatus === v,
          },
          {
            key: "sla",
            label: "SLA",
            options: ["All", "On track", "At risk", "Breached"],
            match: (t: Ticket, v: string) => {
              const i = slaInfo(t);
              return v === "Breached"
                ? i.breached
                : v === "At risk"
                  ? i.atRisk
                  : !i.breached && !i.atRisk;
            },
          },
        ]
      : []),
    ...(variant === "pm"
      ? [
          {
            key: "appr",
            label: "Approval",
            options: ["All", "Not Required", "Pending", "Approved", "Rejected", "Info Requested"],
            match: (t: Ticket, v: string) => t.approvalStatus === v,
          },
        ]
      : []),
  ];

  return (
    <>
      <DataTable
        rows={rows}
        cols={colsBy[variant]}
        filters={filters}
        pageSize={pageSize || 8}
        exportName={exportName}
        searchPlaceholder="Search by ticket ID, subject, employee…"
        searchText={(t) =>
          `${t.id} ${t.subject} ${t.employee} ${t.category} ${t.department} ${t.technician} ${t.status}`
        }
        onRowClick={(t) =>
          variant === "employee" && t.status === "Draft" ? go("create", { draftId: t.id }) : view(t)
        }
        defaultSort={{
          key: variant === "support" ? "sla" : "created",
          dir: variant === "support" ? "asc" : "desc",
        }}
        bulk={
          bulk
            ? [
                {
                  label: "Assign selected",
                  icon: UserPlus,
                  onClick: (ids) => m.assign(db.tickets.filter((t) => ids.includes(t.id))),
                },
              ]
            : undefined
        }
      />
      {m.node}
    </>
  );
}

/* ---------- Create ticket ---------- */
type TicketTeam = "ITG" | "CCG";
type RequestMode = "Incident Request" | "Service Request";
type CreateValues = {
  requestMode: RequestMode | "";
  incidentType: string;
  category: string;
  subcategory: string;
  subject: string;
  description: string;
  priority: Priority;
  attachments: File[];
};

const EMPTY_CREATE: CreateValues = {
  requestMode: "",
  incidentType: "",
  category: "",
  subcategory: "",
  subject: "",
  description: "",
  priority: "Medium",
  attachments: [],
};

const INCIDENT_TYPES = [
  ["Hardware Incident", "Physical device failures or malfunctions."],
  ["Software Incident", "Issues with applications or operating systems."],
  ["Network Incident", "Connectivity or network infrastructure problems."],
  [
    "Security Incident",
    "Events that threaten confidentiality, integrity, or availability of data.",
  ],
  ["Account & Access Incident", "User authentication and permission issues."],
  ["Email & Collaboration Incident", "Problems with communication platforms."],
  ["Cloud Service Incident", "Issues involving cloud services."],
  ["Server Incident", "Problems affecting servers or server applications."],
  ["Database Incident", "Database availability or performance issues."],
  ["Storage Incident", "Storage capacity or accessibility issues."],
  ["Backup & Recovery Incident", "Failures related to backup jobs or data restoration."],
  ["Performance Incident", "Systems operating slower than expected."],
  ["Telephony/VoIP Incident", "Phone system or conferencing issues."],
  ["Mobile Device Incident", "Issues affecting smartphones or tablets."],
  ["Peripheral Incident", "Problems with accessories."],
] as const;

type ServiceOption = { label: string; approval: boolean };
const ITG_SERVICES: Record<string, ServiceOption[]> = {
  Hardware: [
    { label: "Laptop Assessment", approval: false },
    { label: "Desktop Assessment", approval: false },
    { label: "Printer Connection", approval: false },
    { label: "Other Equipment Inspection", approval: false },
    { label: "Monitor / Mouse / Keyboard / Headset", approval: false },
    { label: "Request of New Asset/Equipment", approval: true },
    { label: "DMS Registration", approval: true },
  ],
  Software: [
    { label: "DCI Standard Software Installation", approval: false },
    { label: "DCI Account Update", approval: false },
    { label: "Oscar Password Reset", approval: false },
    { label: "Additional Business App Installation", approval: true },
    { label: "Other Software Installation", approval: true },
  ],
  Network: [
    { label: "BYOD WiFi Access", approval: false },
    { label: "WiFi Access", approval: false },
    { label: "LAN Connection", approval: true },
    { label: "Network Sharing Access", approval: true },
    { label: "VPN Access", approval: true },
  ],
  Microsoft: [
    { label: "Password Reset", approval: false },
    { label: "M365 Account Update", approval: false },
    { label: "OneDrive", approval: false },
    { label: "Teams", approval: false },
    { label: "Distribution List", approval: true },
  ],
  "Other Service Request": [
    { label: "Asset Transfer", approval: false },
    { label: "USB Access", approval: true },
    { label: "Biometric Access", approval: true },
    { label: "New Employee Setup", approval: true },
  ],
};

const CCG_SERVICES: Record<string, ServiceOption[]> = {
  "Unit Rates": [{ label: "Unit Rate Request", approval: false }],
  "Vendor Lists": [{ label: "Vendor List Request", approval: false }],
  "Terms of Reference": [{ label: "Terms of Reference Support", approval: false }],
  "Contract Support": [{ label: "Contract Support Request", approval: false }],
};

const teamInfo = {
  ITG: {
    name: "IT Support Group",
    description: "Hardware, software, network, Microsoft, security, and other IT services.",
    link: "Create ITG ticket",
    icon: Monitor,
  },
  CCG: {
    name: "Cost Control Group",
    description: "Unit rates, vendor lists, terms of reference, and contract support.",
    link: "Create CCG ticket",
    icon: BarChart3,
  },
} as const;

export function CreateTicket() {
  const s = useStore();
  const { db, go, toast } = s;
  const [team, setTeam] = useState<TicketTeam | null>(null);
  const [values, setValues] = useState<CreateValues>(EMPTY_CREATE);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [dragging, setDragging] = useState(false);
  const [success, setSuccess] = useState<{
    id: string;
    team: TicketTeam;
    requestType: string;
    category: string;
    subcategory: string;
    approval: boolean;
  } | null>(null);
  const fileRef = useRef<HTMLInputElement>(null);

  const catalog = team === "CCG" ? CCG_SERVICES : ITG_SERVICES;
  const selectedService = catalog[values.category]?.find(
    (item) => item.label === values.subcategory,
  );
  const needsApproval = !!selectedService?.approval;
  const readyForDetails =
    team === "ITG" && values.requestMode === "Incident Request"
      ? !!values.incidentType
      : team === "ITG" && values.requestMode === "Service Request"
        ? !!values.category && !!values.subcategory
        : team === "CCG"
          ? !!values.category && !!values.subcategory
          : false;
  const dirty =
    !!values.requestMode ||
    !!values.incidentType ||
    !!values.category ||
    !!values.subcategory ||
    !!values.subject ||
    !!values.description ||
    values.attachments.length > 0;

  const set = <K extends keyof CreateValues>(key: K, value: CreateValues[K]) => {
    setValues((current) => ({ ...current, [key]: value }));
    setErrors((current) => ({ ...current, [key]: "" }));
  };
  const chooseRequestMode = (requestMode: RequestMode) => {
    setValues((current) => ({
      ...current,
      requestMode,
      incidentType: "",
      category: "",
      subcategory: "",
    }));
    setErrors((current) => ({
      ...current,
      requestMode: "",
      incidentType: "",
      category: "",
      subcategory: "",
    }));
  };
  const chooseCategory = (category: string) => {
    setValues((current) => ({ ...current, category, subcategory: "" }));
    setErrors((current) => ({ ...current, category: "", subcategory: "" }));
  };
  const addFiles = (files: FileList | File[]) => {
    const incoming = Array.from(files);
    setValues((current) => ({
      ...current,
      attachments: [...current.attachments, ...incoming].filter(
        (file, index, all) =>
          all.findIndex((item) => item.name === file.name && item.size === file.size) === index,
      ),
    }));
  };
  const changeTeam = () => {
    if (dirty && !window.confirm("Changing the team will clear this form. Continue?")) return;
    setValues(EMPTY_CREATE);
    setErrors({});
    setTeam(null);
  };
  const validate = () => {
    const next: Record<string, string> = {};
    if (team === "ITG" && !values.requestMode) next.requestMode = "Choose a request type.";
    if (team === "ITG" && values.requestMode === "Incident Request" && !values.incidentType)
      next.incidentType = "Choose an incident type.";
    if ((team === "CCG" || values.requestMode === "Service Request") && !values.category)
      next.category = "Choose a category.";
    if (
      (team === "CCG" || values.requestMode === "Service Request") &&
      values.category &&
      !values.subcategory
    )
      next.subcategory = "Choose a subcategory.";
    if (readyForDetails) {
      if (!values.subject.trim()) next.subject = "Request title is required.";
      else if (values.subject.trim().length < 5) next.subject = "Use at least 5 characters.";
      if (!values.description.trim()) next.description = "Description is required.";
      else if (values.description.trim().length < 15)
        next.description = "Use at least 15 characters.";
    }
    setErrors(next);
    const first = Object.keys(next)[0];
    if (first) {
      requestAnimationFrame(() => {
        document.querySelector<HTMLElement>(`[data-ticket-field="${first}"]`)?.focus();
      });
    }
    return Object.keys(next).length === 0;
  };
  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    if (!team || !validate()) return;
    const incident = team === "ITG" && values.requestMode === "Incident Request";
    const requestType = incident
      ? "Incident"
      : team === "CCG"
        ? "CCG Service Request"
        : "Service Request";
    const category = incident ? "Incident" : values.category;
    const subcategory = incident ? values.incidentType : values.subcategory;
    const id = s.createTicket(
      {
        subject: values.subject.trim(),
        description: values.description.trim(),
        requestType,
        category,
        subcategory,
        department: db.profiles.employee.department,
        location: LOCATIONS[0],
        priority: values.priority,
        impact: "Medium",
        urgency: "Medium",
        attachments: values.attachments.map((file) => file.name),
        supportGroup: team === "ITG" ? "ITG SUPPORT" : "CCG SUPPORT",
        requiresApproval: needsApproval,
        justification: needsApproval ? values.description.trim() : undefined,
      },
      false,
    );
    setSuccess({ id, team, requestType, category, subcategory, approval: needsApproval });
    toast(
      needsApproval
        ? `Ticket ${id} sent to your manager for approval.`
        : `Ticket ${id} submitted successfully.`,
    );
  };

  if (success) {
    return (
      <div className="ticket-create ticket-create--success">
        <section className="ticket-success">
          <span className={cx("ticket-success__icon", `team-${success.team.toLowerCase()}`)}>
            <CheckCircle2 size={30} />
          </span>
          <p className="ticket-create__eyebrow">REQUEST SUBMITTED</p>
          <h1>Your ticket is on its way</h1>
          <p>Keep this ticket ID for future reference.</p>
          <strong className="ticket-success__id">{success.id}</strong>
          <dl className="ticket-summary">
            <div>
              <dt>Team</dt>
              <dd>
                <span className={cx("team-badge", `team-badge--${success.team.toLowerCase()}`)}>
                  {success.team}
                </span>
              </dd>
            </div>
            <div>
              <dt>Request type</dt>
              <dd>{success.requestType}</dd>
            </div>
            <div>
              <dt>Category</dt>
              <dd>{success.category}</dd>
            </div>
            <div>
              <dt>Subcategory</dt>
              <dd>{success.subcategory}</dd>
            </div>
            <div>
              <dt>Approval</dt>
              <dd>{success.approval ? "Manager Approval Required" : "No Approval Required"}</dd>
            </div>
            <div>
              <dt>Ticket status</dt>
              <dd>
                <Badge tone={success.approval ? "pending-approval" : "pending-acceptance"}>
                  {success.approval ? "Pending Approval" : "Pending Acceptance"}
                </Badge>
              </dd>
            </div>
          </dl>
          <div className="ticket-success__actions">
            <button
              className="btn btn--primary"
              onClick={() => go("ticket", { id: success.id, from: "tickets" })}
            >
              View Ticket
            </button>
            <button
              className="btn btn--secondary"
              onClick={() => {
                setSuccess(null);
                setTeam(null);
                setValues(EMPTY_CREATE);
                setErrors({});
              }}
            >
              Create Another Ticket
            </button>
          </div>
        </section>
      </div>
    );
  }

  if (!team) {
    return (
      <div className="ticket-create ticket-team-screen">
        <header className="ticket-create__header">
          <div>
            <p className="ticket-create__eyebrow">NEW SUPPORT REQUEST</p>
            <h1>Which team can help?</h1>
            <p>Choose the team that should receive and work on your ticket.</p>
          </div>
          <button className="ticket-help" onClick={() => go("kb")}>
            <CircleHelp size={16} /> Need more help?
          </button>
        </header>
        <div className="team-cards">
          {(Object.keys(teamInfo) as TicketTeam[]).map((id) => {
            const item = teamInfo[id];
            const Icon = item.icon;
            return (
              <button
                key={id}
                className={cx("team-card", `team-card--${id.toLowerCase()}`)}
                onClick={() => setTeam(id)}
              >
                <span className="team-card__icon">
                  <Icon size={25} />
                </span>
                <span className="team-card__copy">
                  <b>{item.name}</b>
                  <span>{item.description}</span>
                </span>
                <span className="team-card__link">
                  {item.link} <span aria-hidden="true">›</span>
                </span>
              </button>
            );
          })}
        </div>
        <button
          className="ticket-help-float"
          onClick={() => go("kb")}
          aria-label="Open Knowledge Base"
        >
          <CircleHelp size={22} />
        </button>
      </div>
    );
  }

  return (
    <div className={cx("ticket-create", `ticket-create--${team.toLowerCase()}`)}>
      <header className="ticket-form-head">
        <button className="back-link" onClick={changeTeam}>
          <ArrowLeft size={15} /> Back to team selection
        </button>
        <span className={cx("team-badge", `team-badge--${team.toLowerCase()}`)}>{team}</span>
        <h1>Create {team} Ticket</h1>
        <p>{teamInfo[team].description}</p>
      </header>
      <form className="ticket-form-card" onSubmit={submit} noValidate>
        {team === "ITG" ? (
          <>
            <fieldset className="ticket-fieldset">
              <legend>
                Request Type <em>*</em>
              </legend>
              <div className="request-type-options" data-ticket-field="requestMode" tabIndex={-1}>
                {(["Incident Request", "Service Request"] as RequestMode[]).map((option) => (
                  <button
                    key={option}
                    type="button"
                    className={values.requestMode === option ? "selected" : ""}
                    onClick={() => chooseRequestMode(option)}
                  >
                    <span>
                      {option === "Incident Request"
                        ? "Report an issue or outage"
                        : "Request an IT service or access"}
                    </span>
                    <b>{option}</b>
                  </button>
                ))}
              </div>
              {errors.requestMode && <small className="field__error">{errors.requestMode}</small>}
            </fieldset>
            {values.requestMode === "Incident Request" && (
              <fieldset className="ticket-fieldset">
                <legend>
                  Incident Type <em>*</em>
                </legend>
                <div className="incident-options">
                  {INCIDENT_TYPES.map(([name, description]) => (
                    <button
                      key={name}
                      type="button"
                      data-ticket-field={name === INCIDENT_TYPES[0][0] ? "incidentType" : undefined}
                      className={values.incidentType === name ? "selected" : ""}
                      onClick={() => set("incidentType", name)}
                    >
                      <span>
                        <b>{name}</b>
                        <small>{description}</small>
                      </span>
                      <i>{values.incidentType === name && <Check size={14} />}</i>
                    </button>
                  ))}
                </div>
                {errors.incidentType && (
                  <small className="field__error">{errors.incidentType}</small>
                )}
              </fieldset>
            )}
          </>
        ) : (
          <div className="ticket-form-intro">
            <BarChart3 size={18} />
            <span>
              <b>Cost Control request</b>
              <small>Select the area that best matches the support you need.</small>
            </span>
          </div>
        )}

        {(team === "CCG" || values.requestMode === "Service Request") && (
          <>
            <div className="field">
              <label htmlFor="ticket-category">
                {team === "CCG" ? "Request Category" : "Service Category"} <em>*</em>
              </label>
              <select
                id="ticket-category"
                data-ticket-field="category"
                className={errors.category ? "invalid" : ""}
                value={values.category}
                onChange={(event) => chooseCategory(event.target.value)}
              >
                <option value="">Choose a category</option>
                {Object.keys(catalog).map((category) => (
                  <option key={category}>{category}</option>
                ))}
              </select>
              {errors.category && <small className="field__error">{errors.category}</small>}
            </div>
            {values.category && (
              <fieldset className="ticket-fieldset">
                <legend>
                  Subcategory <em>*</em>
                </legend>
                <div className="subcategory-groups" data-ticket-field="subcategory" tabIndex={-1}>
                  {[false, true].map((approval) => {
                    const options = catalog[values.category].filter(
                      (item) => item.approval === approval,
                    );
                    if (!options.length) return null;
                    return (
                      <div key={String(approval)}>
                        <h3>{approval ? "Manager Approval Required" : "No Approval Needed"}</h3>
                        {options.map((item) => (
                          <button
                            key={item.label}
                            type="button"
                            className={values.subcategory === item.label ? "selected" : ""}
                            onClick={() => set("subcategory", item.label)}
                          >
                            <span>{item.label}</span>
                            <Badge tone={item.approval ? "pending-approval" : "no-approval"}>
                              {item.approval ? "Approval required" : "No approval"}
                            </Badge>
                          </button>
                        ))}
                      </div>
                    );
                  })}
                </div>
                {errors.subcategory && <small className="field__error">{errors.subcategory}</small>}
                {values.subcategory && (
                  <div
                    className={cx(
                      "approval-indicator",
                      needsApproval && "approval-indicator--required",
                    )}
                  >
                    {needsApproval ? <ShieldCheck size={18} /> : <CheckCircle2 size={18} />}
                    <span>
                      <b>{needsApproval ? "Manager Approval Required" : "No Approval Required"}</b>
                      {needsApproval && (
                        <small>This request will be sent to your manager first.</small>
                      )}
                    </span>
                  </div>
                )}
              </fieldset>
            )}
          </>
        )}

        {readyForDetails && (
          <div className="ticket-details-fields">
            <div className="field">
              <label htmlFor="ticket-subject">
                Request Title <em>*</em>
              </label>
              <input
                id="ticket-subject"
                data-ticket-field="subject"
                className={errors.subject ? "invalid" : ""}
                value={values.subject}
                onChange={(event) => set("subject", event.target.value)}
                placeholder="Briefly summarize your concern"
              />
              {errors.subject && <small className="field__error">{errors.subject}</small>}
            </div>
            <div className="field">
              <div className="field-label-row">
                <label htmlFor="ticket-description">
                  Description / Details of Concern <em>*</em>
                </label>
                <small>{values.description.length}/2000</small>
              </div>
              <textarea
                id="ticket-description"
                data-ticket-field="description"
                className={errors.description ? "invalid" : ""}
                rows={6}
                maxLength={2000}
                value={values.description}
                onChange={(event) => set("description", event.target.value)}
                placeholder="Describe what you need, what happened, and any relevant context."
              />
              {errors.description && <small className="field__error">{errors.description}</small>}
            </div>
            <fieldset className="ticket-fieldset">
              <legend>Priority</legend>
              <div className="priority-segments">
                {PRIORITIES.map((priority) => (
                  <button
                    key={priority}
                    type="button"
                    className={cx(
                      `priority-${priority.toLowerCase()}`,
                      values.priority === priority && "selected",
                    )}
                    onClick={() => set("priority", priority)}
                  >
                    {priority}
                  </button>
                ))}
              </div>
            </fieldset>
            <div className="field">
              <label>Attachment / Supporting Files</label>
              <div
                className={cx("ticket-file-drop", dragging && "dragging")}
                onDragEnter={(event) => {
                  event.preventDefault();
                  setDragging(true);
                }}
                onDragOver={(event) => event.preventDefault()}
                onDragLeave={() => setDragging(false)}
                onDrop={(event) => {
                  event.preventDefault();
                  setDragging(false);
                  addFiles(event.dataTransfer.files);
                }}
              >
                <Upload size={22} />
                <b>Drop files here or choose from your device</b>
                <small>Prototype attachments are stored by filename only.</small>
                <button
                  type="button"
                  className="btn btn--secondary btn--sm"
                  onClick={() => fileRef.current?.click()}
                >
                  Choose files
                </button>
                <input
                  ref={fileRef}
                  type="file"
                  multiple
                  hidden
                  onChange={(event) => event.target.files && addFiles(event.target.files)}
                />
              </div>
              {values.attachments.length > 0 && (
                <ul className="ticket-file-list">
                  {values.attachments.map((file, index) => (
                    <li key={`${file.name}-${file.size}`}>
                      <Paperclip size={14} />
                      <span>
                        <b>{file.name}</b>
                        <small>{Math.max(1, Math.round(file.size / 1024))} KB</small>
                      </span>
                      <button
                        type="button"
                        onClick={() =>
                          setValues((current) => ({
                            ...current,
                            attachments: current.attachments.filter(
                              (_, itemIndex) => itemIndex !== index,
                            ),
                          }))
                        }
                        aria-label={`Remove ${file.name}`}
                      >
                        <X size={15} />
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
            {values.subcategory && !values.incidentType && (
              <div className="ticket-form-summary">
                <span>
                  <b>Team</b>
                  {team}
                </span>
                <span>
                  <b>Selection</b>
                  {values.category} · {values.subcategory}
                </span>
                <span>
                  <b>Approval</b>
                  {needsApproval ? "Manager Approval Required" : "No Approval Required"}
                </span>
              </div>
            )}
          </div>
        )}
        <div className="ticket-form-actions">
          <button type="button" className="btn btn--secondary" onClick={() => go("dashboard")}>
            Cancel
          </button>
          <button type="submit" className="btn btn--primary">
            <Send size={15} /> Submit Ticket
          </button>
        </div>
      </form>
    </div>
  );
}

/* ---------- Ticket details workspace ---------- */
export function stepsFor(t: Ticket) {
  const keys = [
    "submitted",
    ...(t.requiresApproval ? ["approval"] : []),
    "assignment",
    "investigation",
    "resolution",
    "closure",
  ];
  const cur: Record<Status, string> = {
    Draft: "submitted",
    "Pending Approval": "approval",
    "Pending Acceptance": "assignment",
    Rejected: "approval",
    Open: "assignment",
    "Pending Assignment": "assignment",
    Assigned: "investigation",
    Reopened: "investigation",
    "In Progress": "investigation",
    "Awaiting User Response": "investigation",
    Escalated: "investigation",
    Resolved: "closure",
    Closed: "end",
  };
  const idx = cur[t.status] === "end" ? keys.length : keys.indexOf(cur[t.status]);
  const label: Record<string, string> = {
    submitted: "Submitted",
    approval: "Manager approval",
    assignment: "Assignment",
    investigation: "Investigation",
    resolution: "Resolution",
    closure: "Closure",
  };
  const sub: Record<string, string | undefined> = {
    approval: t.approval.by ? `${t.approvalStatus} by ${t.approval.by}` : t.approvalStatus,
    assignment:
      t.status === "Pending Acceptance"
        ? `${t.supportGroup || "ITG SUPPORT"} · Pending acceptance`
        : t.supportGroup || "Awaiting assignment",
    investigation:
      t.status === "Escalated"
        ? "Escalated"
        : t.status === "Awaiting User Response"
          ? "Awaiting employee"
          : undefined,
  };
  return keys.map((k, i) => ({
    label: label[k],
    sub: sub[k],
    state: (t.approvalStatus === "Rejected" && k === "approval"
      ? "failed"
      : i < idx
        ? "done"
        : i === idx
          ? "current"
          : "todo") as "done" | "current" | "todo" | "failed",
  }));
}

const roleLabel: Record<string, string> = {
  employee: "Employee",
  pm: "People Manager",
  itg: "IT Group Manager",
  support: "IT Support",
  system: "System",
};

export function TicketDetail() {
  const s = useStore();
  const { db, role, params, go, me, toast } = s;
  const m = useTicketModals();
  useTick();
  const [tab, setTab] = useState("conversation");
  const [text, setText] = useState("");
  const [mode, setMode] = useState<"public" | "internal">("public");
  const [err, setErr] = useState("");
  const t = db.tickets.find((x) => x.id === params.id);
  if (!role) return null;
  const back = () =>
    go(
      params.from ||
        { employee: "tickets", pm: "dept-tickets", itg: "all-tickets", support: "assigned" }[role],
    );
  if (!t)
    return (
      <Panel>
        <Empty title="Ticket not found" text="It may have been deleted." />
        <div className="center">
          <button className="btn btn--primary" onClick={back}>
            Back
          </button>
        </div>
      </Panel>
    );
  if (!canSee(role, t))
    return (
      <Panel>
        <Empty
          icon={Lock}
          title="Access restricted"
          text="You are not authorised to view records outside your assigned scope."
        />
        <div className="center">
          <button className="btn btn--primary" onClick={back}>
            Back
          </button>
        </div>
      </Panel>
    );

  const sla = slaInfo(t);
  const staff = role === "itg" || role === "support";
  const mine = t.technician === me.name;
  const msgs = t.messages.filter((x) => staff || !x.internal);
  const internal = t.messages.filter((x) => x.internal);
  const publicGroup = t.supportGroup || "ITG SUPPORT";
  const publicTimeline =
    role === "employee"
      ? t.timeline.map((event) => ({
          ...event,
          actor: db.techs.some((tech) => tech.name === event.actor) ? publicGroup : event.actor,
          text: db.techs.reduce(
            (textValue, tech) => textValue.split(tech.name).join(publicGroup),
            event.text,
          ),
        }))
      : t.timeline;
  const closedRecently = t.closedAt && Date.now() - new Date(t.closedAt).getTime() < 7 * 86400000;
  const canReopen =
    role === "employee"
      ? t.status === "Resolved" || (t.status === "Closed" && !!closedRecently)
      : role === "itg" && ["Resolved", "Closed"].includes(t.status);
  const pendingApproval = t.status === "Pending Approval";
  const workable =
    mine &&
    ["Assigned", "In Progress", "Awaiting User Response", "Escalated", "Reopened"].includes(
      t.status,
    );

  const send = () => {
    if (!text.trim()) {
      setErr("Write a message before sending.");
      return;
    }
    s.addMessage(t.id, text.trim(), staff && mode === "internal");
    toast(staff && mode === "internal" ? "Internal note added." : "Reply sent.");
    setText("");
    setErr("");
  };

  const actions: ReactNode = (
    <>
      {role === "employee" && (
        <>
          <button
            className="btn btn--secondary"
            onClick={() => document.getElementById("composer")?.focus()}
          >
            <MessageSquare size={15} /> Reply
          </button>
          {isActive(t) && (
            <button className="btn btn--secondary" onClick={() => m.upload(t)}>
              <Upload size={15} /> Upload attachment
            </button>
          )}
          {isActive(t) && (
            <button className="btn btn--secondary" onClick={() => m.addInfo(t)}>
              Add information
            </button>
          )}
          {t.status === "Resolved" && (
            <button className="btn btn--primary" onClick={() => m.confirmResolution(t)}>
              <CheckCircle2 size={15} /> Confirm resolution
            </button>
          )}
          {canReopen && (
            <button className="btn btn--secondary" onClick={() => m.reopen(t)}>
              <RotateCcw size={15} /> Request reopening
            </button>
          )}
        </>
      )}
      {role === "pm" && (
        <>
          {pendingApproval && (
            <button className="btn btn--primary" onClick={() => m.approve(t)}>
              <Check size={15} /> Approve
            </button>
          )}
          {pendingApproval && (
            <button className="btn btn--danger" onClick={() => m.reject(t)}>
              <X size={15} /> Reject
            </button>
          )}
          {pendingApproval && (
            <button className="btn btn--secondary" onClick={() => m.approvalInfo(t)}>
              Request information
            </button>
          )}
          {t.requiresApproval && (
            <button className="btn btn--secondary" onClick={() => m.approvalComment(t)}>
              Add comment
            </button>
          )}
        </>
      )}
      {role === "itg" && (
        <>
          <button className="btn btn--secondary" onClick={() => m.edit(t)}>
            <Edit3 size={15} /> Edit
          </button>
          {isActive(t) && !pendingApproval && (
            <button className="btn btn--primary" onClick={() => m.assign([t])}>
              <UserPlus size={15} /> {t.technician ? "Reassign" : "Assign"}
            </button>
          )}
          {isActive(t) && (
            <button className="btn btn--secondary" onClick={() => m.priority(t)}>
              <Flag size={15} /> Priority
            </button>
          )}
          {["Assigned", "In Progress", "Awaiting User Response"].includes(t.status) && (
            <button className="btn btn--secondary" onClick={() => m.escalate(t)}>
              <Zap size={15} /> Escalate
            </button>
          )}
          {t.status === "Escalated" && (
            <button
              className="btn btn--secondary"
              onClick={() => {
                s.deescalate(t.id, "Escalation handled by ITG Manager");
                toast("Escalation closed and returned to the technician.");
              }}
            >
              Close escalation
            </button>
          )}
          {t.status === "Resolved" && (
            <button className="btn btn--primary" onClick={() => m.close(t)}>
              <CheckCircle2 size={15} /> Close ticket
            </button>
          )}
          {canReopen && (
            <button className="btn btn--secondary" onClick={() => m.reopen(t)}>
              <RotateCcw size={15} /> Reopen
            </button>
          )}
          <ActionMenu
            items={[
              {
                label: "Change status",
                icon: RefreshCw,
                onClick: () => m.status(t),
                hidden: !isActive(t),
              },
              { label: "Upload attachment", icon: Upload, onClick: () => m.upload(t) },
              { label: "Link related ticket", icon: Link2, onClick: () => m.link(t) },
              {
                label: "Delete ticket",
                icon: Trash2,
                danger: true,
                onClick: () => m.deleteTicket(t, back),
              },
            ]}
          />
        </>
      )}
      {role === "support" && (
        <>
          {!t.technician && (
            <button
              className="btn btn--primary"
              onClick={() => {
                s.claim(t.id);
                toast(`${t.id} is now assigned to you.`);
              }}
            >
              <UserPlus size={15} /> Assign to me
            </button>
          )}
          {t.status === "Pending Acceptance" && (
            <button
              className="btn btn--primary"
              onClick={() => {
                s.acceptTicket(t.id);
                toast("Ticket accepted.");
              }}
            >
              <Check size={15} /> Accept ticket
            </button>
          )}
          {t.status === "Pending Acceptance" && (
            <button className="btn btn--secondary" onClick={() => m.decline(t)}>
              <X size={15} /> Decline
            </button>
          )}
          {workable && ["Assigned", "Reopened"].includes(t.status) && (
            <button
              className="btn btn--primary"
              onClick={() => {
                s.setStatus(t.id, "In Progress");
                toast("Work started.");
              }}
            >
              <Play size={15} /> Start working
            </button>
          )}
          {workable && (
            <button className="btn btn--secondary" onClick={() => m.status(t)}>
              <RefreshCw size={15} /> Change status
            </button>
          )}
          {workable && ["In Progress", "Awaiting User Response", "Assigned"].includes(t.status) && (
            <button className="btn btn--secondary" onClick={() => m.requestInfo(t)}>
              Request more information
            </button>
          )}
          {workable && ["Assigned", "In Progress", "Awaiting User Response"].includes(t.status) && (
            <button className="btn btn--secondary" onClick={() => m.escalate(t)}>
              <Zap size={15} /> Escalate to ITG Manager
            </button>
          )}
          {workable &&
            ["In Progress", "Awaiting User Response", "Escalated"].includes(t.status) && (
              <button className="btn btn--success" onClick={() => m.resolve(t)}>
                <CheckCircle2 size={15} /> Mark as resolved
              </button>
            )}
          {mine && (
            <button className="btn btn--secondary" onClick={() => m.upload(t)}>
              <Upload size={15} /> Upload
            </button>
          )}
        </>
      )}
    </>
  );

  const info = (
    <Panel title={role === "support" ? "Ticket information" : "Ticket details"}>
      <dl className="kv">
        <div>
          <dt>Employee</dt>
          <dd className="person">
            <Avatar name={t.employee} size={22} />
            {t.employee}
          </dd>
        </div>
        <div>
          <dt>Department</dt>
          <dd>{t.department}</dd>
        </div>
        <div>
          <dt>Support group</dt>
          <dd>
            <Badge tone={t.supportGroup === "CCG SUPPORT" ? "ccg" : "itg"}>
              {t.supportGroup === "CCG SUPPORT" ? "CCG" : "ITG"}
            </Badge>
          </dd>
        </div>
        <div>
          <dt>Location</dt>
          <dd>{t.location}</dd>
        </div>
        <div>
          <dt>Request type</dt>
          <dd>{t.requestType}</dd>
        </div>
        <div>
          <dt>Category</dt>
          <dd>
            {t.category} / {t.subcategory}
          </dd>
        </div>
        <div>
          <dt>Impact</dt>
          <dd>{t.impact}</dd>
        </div>
        <div>
          <dt>Urgency</dt>
          <dd>{t.urgency}</dd>
        </div>
        <div>
          <dt>Submitted</dt>
          <dd>{fmtDT(t.created)}</dd>
        </div>
        <div>
          <dt>Approval</dt>
          <dd>
            <Badge>{t.approvalStatus}</Badge>
          </dd>
        </div>
      </dl>
    </Panel>
  );

  const slaPanel = (
    <Panel title="SLA &amp; assignment">
      <div className={`sla-box sla-box--${sla.tone}`}>
        <span>
          {["Resolved", "Closed"].includes(t.status)
            ? "SLA result"
            : sla.breached
              ? "Resolution overdue"
              : "Time remaining"}
        </span>
        <b>{sla.label}</b>
        <small>
          {t.slaDeadline
            ? `Deadline ${fmtDT(t.slaDeadline)}`
            : t.status === "Pending Approval"
              ? "SLA starts after approval"
              : "No SLA clock"}
        </small>
      </div>
      <dl className="kv">
        <div>
          <dt>Status</dt>
          <dd>
            <Badge>{t.status}</Badge>
          </dd>
        </div>
        <div>
          <dt>Priority</dt>
          <dd>
            <Badge>{t.priority}</Badge>
          </dd>
        </div>
        <div>
          <dt>{role === "employee" || role === "pm" ? "Support group" : "Assigned staff"}</dt>
          <dd>
            {role === "employee" || role === "pm" ? (
              <Badge tone={t.supportGroup === "CCG SUPPORT" ? "ccg" : "itg"}>
                {t.supportGroup === "CCG SUPPORT" ? "CCG" : "ITG"}
              </Badge>
            ) : t.technician ? (
              <span className="person">
                <Avatar name={t.technician} size={22} />
                {t.technician}
              </span>
            ) : (
              <span className="muted">Unassigned</span>
            )}
          </dd>
        </div>
        {t.assignedDate && (
          <div>
            <dt>Assigned</dt>
            <dd>{fmtDate(t.assignedDate)}</dd>
          </div>
        )}
        {staff && t.technician && (
          <div>
            <dt>Accepted</dt>
            <dd>{t.accepted ? "Yes" : "Not yet"}</dd>
          </div>
        )}
      </dl>
    </Panel>
  );

  const escPanel = t.escalation && (
    <Panel
      title="Escalation"
      actions={
        <Badge tone={t.escalation.status === "Active" ? "escalated" : "resolved"}>
          {t.escalation.status}
        </Badge>
      }
    >
      <dl className="kv">
        <div>
          <dt>Level</dt>
          <dd>{t.escalation.level}</dd>
        </div>
        <div>
          <dt>Responsible</dt>
          <dd>{t.escalation.responsible}</dd>
        </div>
        <div>
          <dt>Escalated</dt>
          <dd>{fmtDT(t.escalation.date)}</dd>
        </div>
        <div>
          <dt>Target</dt>
          <dd>{fmtDate(t.escalation.target)}</dd>
        </div>
      </dl>
      <p className="quote">{t.escalation.reason}</p>
    </Panel>
  );

  const internalPanel = staff && (
    <Panel
      title="Internal notes"
      actions={
        <span className="lock-tag">
          <Lock size={12} /> IT only
        </span>
      }
    >
      {internal.length === 0 && <p className="muted">No internal notes yet.</p>}
      {internal.map((n) => (
        <div key={n.id} className="note">
          <b>{n.author}</b>
          <p>{n.text}</p>
          <small>{fmtDT(n.time)}</small>
        </div>
      ))}
      <button className="btn btn--secondary btn--sm btn--block" onClick={() => m.note(t)}>
        <Paperclip size={14} /> Add internal note
      </button>
    </Panel>
  );

  const relatedPanel = staff && (
    <Panel title="Related tickets">
      {t.related.length === 0 && <p className="muted">No related tickets linked.</p>}
      {t.related.map((id) => {
        const r = db.tickets.find((x) => x.id === id);
        return r ? (
          <button
            key={id}
            className="suggest"
            onClick={() => canSee(role, r) && go("ticket", { id, from: params.from || "" })}
          >
            <b>{r.id}</b>
            <span>{r.subject}</span>
            <Badge>{r.status}</Badge>
          </button>
        ) : null;
      })}
      <button className="btn btn--secondary btn--sm btn--block" onClick={() => m.link(t)}>
        <Link2 size={14} /> Link ticket
      </button>
    </Panel>
  );

  const resolutionPanel = t.resolution && (
    <Panel
      title="Resolution details"
      actions={
        t.csat ? (
          <span className="csat">
            CSAT <Rating value={t.csat} />
          </span>
        ) : undefined
      }
    >
      <dl className="kv kv--2">
        <div>
          <dt>Root cause</dt>
          <dd>{t.resolution.rootCause}</dd>
        </div>
        <div>
          <dt>Resolution category</dt>
          <dd>{t.resolution.category}</dd>
        </div>
        <div>
          <dt>Time spent</dt>
          <dd>{t.resolution.timeSpent}</dd>
        </div>
        <div>
          <dt>Resolved by</dt>
          <dd>{role === "employee" ? publicGroup : t.resolution.resolvedBy}</dd>
        </div>
        <div>
          <dt>Resolution date</dt>
          <dd>{fmtDate(t.resolution.date)}</dd>
        </div>
      </dl>
      <h4 className="sub-title">Resolution description</h4>
      <p>{t.resolution.description}</p>
      {staff && (
        <>
          <h4 className="sub-title">Troubleshooting performed</h4>
          <p>{t.resolution.troubleshooting}</p>
        </>
      )}
      {t.csatComment && <p className="quote">“{t.csatComment}”</p>}
    </Panel>
  );

  const center = (
    <>
      {t.status === "Pending Acceptance" && (
        <div className="banner banner--acceptance">
          <Clock size={16} />
          <div>
            <b>Pending acceptance by {t.supportGroup || "the support group"}</b>
            <p>
              Respond within 30 min. If there is no response, the ticket will be reassigned
              automatically.
            </p>
          </div>
        </div>
      )}
      <Panel title="Problem description">
        <p className="prose">{t.description}</p>
        {t.justification && t.justification !== t.description && (
          <>
            <h4 className="sub-title">Business justification</h4>
            <p className="quote">{t.justification}</p>
          </>
        )}
        <h4 className="sub-title">Attachments</h4>
        <div className="attach-list">
          {t.attachments.length === 0 && <span className="muted">No attachments.</span>}
          {t.attachments.map((a, i) => (
            <button
              key={a + i}
              className="attach"
              onClick={() => toast(`Downloading ${a} (simulated).`, "info")}
            >
              <Paperclip size={13} /> {a}
            </button>
          ))}
        </div>
      </Panel>
      {t.approvalStatus === "Rejected" && (
        <div className="banner banner--danger">
          <X size={16} />
          <div>
            <b>Request rejected by {t.approval.by}</b>
            <p>{t.approval.comment}</p>
          </div>
        </div>
      )}
      {t.status === "Awaiting User Response" && role === "employee" && (
        <div className="banner banner--warn">
          <MessageSquare size={16} />
          <div>
            <b>IT Support is waiting for your reply</b>
            <p>Please reply below or use “Add information”.</p>
          </div>
        </div>
      )}
      {t.approvalStatus === "Info Requested" && role === "employee" && (
        <div className="banner banner--warn">
          <MessageSquare size={16} />
          <div>
            <b>Your People Manager needs more information</b>
            <p>Use “Add information” to respond so approval can continue.</p>
          </div>
        </div>
      )}
      {t.status === "Resolved" && role === "employee" && (
        <div className="banner banner--success">
          <CheckCircle2 size={16} />
          <div>
            <b>Your ticket was resolved</b>
            <p>Confirm the solution to close it, or request reopening if the issue persists.</p>
          </div>
        </div>
      )}
      <Panel flush>
        <Tabs
          active={tab}
          onChange={setTab}
          tabs={[
            { id: "conversation", label: "Conversation", count: msgs.length },
            { id: "timeline", label: "Activity timeline", count: t.timeline.length },
            ...(t.requiresApproval ? [{ id: "approval", label: "Approval" }] : []),
            ...(t.resolution ? [{ id: "resolution", label: "Resolution" }] : []),
          ]}
        />
        <div className="panel__body">
          {tab === "conversation" && (
            <>
              <div className="thread">
                {msgs.map((x) => {
                  const author =
                    role === "employee" && ["support", "itg"].includes(x.role)
                      ? publicGroup
                      : x.author;
                  return (
                    <div
                      key={x.id}
                      className={cx("msg", `msg--${x.role}`, x.internal && "msg--internal")}
                    >
                      <Avatar name={author} size={32} />
                      <div>
                        <header>
                          <b>{author}</b>
                          <Badge tone={x.role === "employee" ? "neutral" : "active"}>
                            {roleLabel[x.role]}
                          </Badge>
                          {x.internal && (
                            <span className="lock-tag">
                              <Lock size={11} /> Internal note
                            </span>
                          )}
                          <time>{fmtDT(x.time)}</time>
                        </header>
                        <p>{x.text}</p>
                      </div>
                    </div>
                  );
                })}
              </div>
              {role !== "pm" ? (
                <div className={cx("composer", mode === "internal" && "composer--internal")}>
                  {staff && (
                    <div className="composer__mode">
                      <button
                        className={mode === "public" ? "on" : ""}
                        onClick={() => setMode("public")}
                      >
                        Reply to employee
                      </button>
                      <button
                        className={mode === "internal" ? "on" : ""}
                        onClick={() => setMode("internal")}
                      >
                        <Lock size={12} /> Internal note
                      </button>
                    </div>
                  )}
                  <textarea
                    id="composer"
                    rows={3}
                    value={text}
                    placeholder={
                      mode === "internal"
                        ? "Private note for IT personnel only…"
                        : role === "employee"
                          ? "Write a reply to IT Support…"
                          : "Write a reply visible to the employee…"
                    }
                    onChange={(e) => {
                      setText(e.target.value);
                      setErr("");
                    }}
                  />
                  {err && <small className="field__error">{err}</small>}
                  <div className="composer__foot">
                    <button className="btn btn--ghost btn--sm" onClick={() => m.upload(t)}>
                      <Paperclip size={14} /> Attach
                    </button>
                    <button className="btn btn--primary btn--sm" onClick={send}>
                      <Send size={14} /> {mode === "internal" ? "Add note" : "Send reply"}
                    </button>
                  </div>
                </div>
              ) : (
                <p className="muted">
                  People Managers can review the conversation. Use approval actions to respond to
                  the employee.
                </p>
              )}
            </>
          )}
          {tab === "timeline" && <Timeline events={publicTimeline} />}
          {tab === "approval" && (
            <>
              <Stepper
                steps={stepsFor(t).filter((x) =>
                  ["Submitted", "Manager approval", "Assignment"].includes(x.label),
                )}
              />
              {t.approval.by && (
                <p className="quote">
                  <b>{t.approval.by}</b> · {t.approval.date && fmtDT(t.approval.date)}
                  <br />
                  {t.approval.comment}
                </p>
              )}
              {t.approval.comments.map((c, i) => (
                <p key={i} className="quote">
                  <b>{c.by}:</b> {c.text}
                </p>
              ))}
              {role === "itg" && pendingApproval && (
                <button
                  className="btn btn--secondary btn--sm"
                  onClick={() => {
                    s.sendReminder(t.id);
                    toast("Reminder sent to the People Manager.");
                  }}
                >
                  Send reminder to {t.pm}
                </button>
              )}
            </>
          )}
          {tab === "resolution" && resolutionPanel}
        </div>
      </Panel>
    </>
  );

  return (
    <>
      <button className="back-link" onClick={back}>
        <ArrowLeft size={15} /> Back
      </button>
      <div className="ticket-head">
        <div>
          <div className="ticket-head__badges">
            <b className="mono">{t.id}</b>
            <Badge>{t.status}</Badge>
            <Badge>{t.priority}</Badge>
            {t.majorIncident && <Badge tone="critical">Major incident</Badge>}
          </div>
          <h1>{t.subject}</h1>
          <p>
            Submitted by {t.employee} · {fmtDT(t.created)} · Updated {ago(t.updated)}
          </p>
        </div>
        <div className="ticket-head__actions">{actions}</div>
      </div>
      <Panel className="progress-panel">
        <Stepper steps={stepsFor(t)} />
      </Panel>
      {role === "support" && !t.technician ? null : role === "support" && !mine ? (
        <div className="banner banner--warn">
          <Lock size={16} />
          <div>
            <b>Read-only</b>
            <p>This ticket is assigned to {t.technician}.</p>
          </div>
        </div>
      ) : null}
      <div className={cx("workspace", role === "support" && "workspace--3")}>
        {role === "support" && <aside className="workspace__side">{info}</aside>}
        <div className="workspace__main">{center}</div>
        <aside className="workspace__side">
          {slaPanel}
          {role !== "support" && info}
          {escPanel}
          {internalPanel}
          {relatedPanel}
        </aside>
      </div>
      {m.node}
    </>
  );
}

export const FROM = {
  employee: "tickets",
  pm: "dept-tickets",
  itg: "all-tickets",
  support: "assigned",
} as const;
export function useOpen() {
  const { go, role } = useStore();
  return (id: string, from?: string) =>
    go("ticket", { id, from: from || FROM[role || "employee"] });
}
