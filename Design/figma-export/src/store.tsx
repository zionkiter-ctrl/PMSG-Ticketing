import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import type {
  Unit,
  Article,
  AuditLog,
  Backup,
  Category,
  Department,
  Message,
  Notice,
  Permissions,
  Person,
  Priority,
  Profile,
  Role,
  Service,
  Settings,
  SlaPolicy,
  Status,
  Tech,
  Template,
  Ticket,
} from "./types";
import {
  APPROVAL_TYPES,
  ME,
  ME_DEPT,
  TICKET_COUNTER,
  seedArticles,
  seedAudit,
  seedBackups,
  seedCategories,
  seedDepartments,
  seedEmployees,
  seedNotices,
  seedPMs,
  seedPermissions,
  seedProfiles,
  seedServices,
  seedSettings,
  seedSla,
  seedTechs,
  seedTemplates,
  seedTickets,
} from "./seed";
import { isoIn, nowIso, pad, uid } from "./lib";

export type DB = {
  tickets: Ticket[];
  notices: Notice[];
  audit: AuditLog[];
  employees: Person[];
  pms: Person[];
  techs: Tech[];
  departments: Department[];
  services: Service[];
  categories: Category[];
  articles: Article[];
  sla: SlaPolicy[];
  templates: Template[];
  backups: Backup[];
  settings: Settings;
  permissions: Permissions;
  profiles: Record<Role, Profile>;
  counter: number;
};

export type ListKey =
  | "employees"
  | "pms"
  | "techs"
  | "departments"
  | "services"
  | "categories"
  | "articles"
  | "sla"
  | "templates"
  | "backups";

type Toast = { id: string; msg: string; tone: "success" | "error" | "info" };

const initial = (): DB => ({
  tickets: seedTickets.map((t, i) => ({ ...t, unit: ["CCG", "TSG", "IMS"][i % 3] })),
  notices: seedNotices,
  audit: seedAudit,
  employees: seedEmployees,
  pms: seedPMs,
  techs: seedTechs,
  departments: seedDepartments,
  services: seedServices,
  categories: seedCategories,
  articles: seedArticles,
  sla: seedSla,
  templates: seedTemplates,
  backups: seedBackups,
  settings: seedSettings,
  permissions: seedPermissions,
  profiles: seedProfiles,
  counter: TICKET_COUNTER,
});

/** Which tickets each role is authorised to see. */
export function canSee(role: Role, t: Ticket) {
  if (role === "itg") return t.status !== "Draft";
  if (role === "employee") return t.employee === ME.employee;
  if (role === "pm") return t.department === ME_DEPT && t.status !== "Draft";
  return (
    t.technician === ME.support ||
    t.status === "Pending Acceptance" ||
    (!t.technician && ["Open", "Pending Assignment"].includes(t.status))
  );
}

export function slaHours(db: DB, priority: Priority, category: string) {
  const specific = db.sla.find(
    (s) => s.status === "Active" && s.priority === priority && s.category === category,
  );
  const general = db.sla.find(
    (s) => s.status === "Active" && s.priority === priority && s.category === "All categories",
  );
  return (specific || general)?.resolution ?? 24;
}

const formatId = (fmt: string, n: number) =>
  fmt
    .replace("{YYYY}", String(new Date().getFullYear()))
    .replace(/\{(#+)\}/, (_, h: string) => pad(n, h.length));

const relevant = (role: Role, t: Ticket) =>
  role === "itg" ||
  (role === "employee" && t.employee === ME.employee) ||
  (role === "pm" && t.department === ME_DEPT) ||
  (role === "support" && t.technician === ME.support);

export const TRANSITIONS: Record<Status, Status[]> = {
  Draft: ["Open", "Pending Approval"],
  Open: ["Pending Assignment", "Assigned"],
  "Pending Approval": ["Pending Acceptance", "Pending Assignment", "Rejected", "Closed"],
  "Pending Acceptance": ["In Progress", "Pending Assignment"],
  Rejected: [],
  "Pending Assignment": ["Assigned"],
  Assigned: ["In Progress", "Escalated"],
  "In Progress": ["Awaiting User Response", "Escalated", "Resolved"],
  "Awaiting User Response": ["In Progress", "Resolved"],
  Escalated: ["In Progress", "Assigned", "Resolved"],
  Resolved: ["Closed", "Reopened"],
  Closed: ["Reopened"],
  Reopened: ["Assigned", "In Progress"],
};

type Opts = {
  event: string;
  action?: string;
  prev?: string;
  next?: string;
  notify?: [Role, string, string?][];
  message?: { text: string; internal?: boolean; kind?: string };
};

export type Store = ReturnType<typeof useProvideStore>;
const Ctx = createContext<Store>(null as unknown as Store);
export const useStore = () => useContext(Ctx);

function useProvideStore() {
  const [db, setDb] = useState<DB>(initial);
  const [role, setRole] = useState<Role | null>(null);
  const [unit, setUnit] = useState<Unit | null>(null);
  const [page, setPage] = useState("dashboard");
  const [params, setParams] = useState<Record<string, string>>({});
  const [collapsed, setCollapsed] = useState(true);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [toasts, setToasts] = useState<Toast[]>([]);

  const me = role
    ? { ...db.profiles[role], role }
    : {
        name: "System",
        title: "",
        email: "",
        phone: "",
        department: "",
        prefs: {},
        role: "itg" as Role,
      };

  const toast = (msg: string, tone: Toast["tone"] = "success") => {
    const id = uid();
    setToasts((t) => [...t, { id, msg, tone }]);
    setTimeout(() => setToasts((t) => t.filter((x) => x.id !== id)), 4200);
  };
  const dismissToast = (id: string) => setToasts((t) => t.filter((x) => x.id !== id));

  useEffect(() => {
    document.body.style.overflow = mobileOpen ? "hidden" : "";
  }, [mobileOpen]);

  useEffect(() => {
    const timer = window.setInterval(() => {
      db.tickets
        .filter(
          (ticket) =>
            ticket.status === "Pending Acceptance" &&
            !!ticket.acceptanceDeadline &&
            new Date(ticket.acceptanceDeadline).getTime() <= Date.now(),
        )
        .forEach((ticket) => declineAssignment(ticket.id, "No response", "", true));
    }, 15000);
    return () => window.clearInterval(timer);
  }, [db.tickets]);

  function go(p: string, ps: Record<string, string> = {}) {
    window.dispatchEvent(new CustomEvent("pmsg:overlay", { detail: null }));
    setPage(p);
    setParams(ps);
    setMobileOpen(false);
    window.scrollTo({ top: 0 });
  }
  function login(r: Role, u: Unit = "ITG") {
    setRole(r);
    setUnit(u);
    go("dashboard");
    toast(`Signed in as ${db.profiles[r].name}`, "success");
  }
  function logout() {
    setRole(null);
    setUnit(null);
    setPage("dashboard");
    setParams({});
  }

  const mkAudit = (
    action: string,
    record: string,
    prev = "—",
    next = "—",
    user = me.name,
  ): AuditLog => ({
    id: `AUD-${uid().toUpperCase()}`,
    time: nowIso(),
    user,
    action,
    record,
    prev,
    next,
    ip: "10.20.4.37",
  });
  const mkNotice = (r: Role, text: string, ticketId?: string, kind = "info"): Notice => ({
    id: uid(),
    role: r,
    text,
    time: nowIso(),
    read: false,
    ticketId,
    kind,
  });

  const assignmentCategory = (t: Ticket) => {
    const raw = t.category === "Incident" ? t.subcategory.replace(/ Incident$/, "") : t.category;
    if (raw === "Microsoft") return "Software";
    if (raw === "Account & Access") return "Account Access";
    if (raw === "Email & Collaboration") return "Email";
    if (["Cloud Service", "Server", "Database", "Backup & Recovery", "Performance"].includes(raw))
      return "System/Application";
    if (["Storage", "Mobile Device", "Peripheral"].includes(raw)) return "Hardware";
    if (raw === "Other Service Request")
      return t.subcategory === "Asset Transfer" ? "Hardware" : "Account Access";
    return raw;
  };

  const candidatesFor = (t: Ticket, d: DB, excluded: string[] = []) => {
    const group = t.supportGroup === "CCG SUPPORT" ? "CCG" : "ITG";
    const category = assignmentCategory(t).toLowerCase();
    const activeStatuses: Status[] = [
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
    return d.techs
      .filter(
        (tech) =>
          tech.status === "Active" &&
          tech.availability !== "Away" &&
          (tech.supportGroup || "ITG") === group &&
          !excluded.includes(tech.name),
      )
      .map((tech) => {
        const categoryMatch = tech.categories.some(
          (item) =>
            item.toLowerCase() === category ||
            category.includes(item.toLowerCase()) ||
            item.toLowerCase().includes(category),
        );
        const skillMatch = tech.skills.some((skill) =>
          `${t.category} ${t.subcategory}`
            .toLowerCase()
            .includes(skill.toLowerCase().split(" ")[0]),
        );
        const load = d.tickets.filter(
          (ticket) => ticket.technician === tech.name && activeStatuses.includes(ticket.status),
        ).length;
        return {
          tech,
          score:
            (categoryMatch ? 100 : 0) +
            (skillMatch ? 20 : 0) +
            (tech.availability === "Available" ? 10 : 0) -
            load,
        };
      })
      .sort((a, b) => b.score - a.score || a.tech.name.localeCompare(b.tech.name));
  };

  const assignAutomatically = (
    id: string,
    excluded: string[] = [],
    reason = "Ready for assignment",
  ) => {
    setDb((d) => {
      const ticket = d.tickets.find((item) => item.id === id);
      if (!ticket) return d;
      const next = candidatesFor(ticket, d, excluded)[0]?.tech;
      const time = nowIso();
      if (!next) {
        const queued: Ticket = {
          ...ticket,
          technician: "",
          assignedPosition: undefined,
          acceptanceDeadline: undefined,
          declinedAssignees: excluded,
          accepted: false,
          status: "Pending Assignment",
          updated: time,
          timeline: [
            ...ticket.timeline,
            {
              time,
              actor: "System",
              text: `${reason}. No other suitable staff available; returned to the manual assignment queue.`,
            },
          ],
        };
        return {
          ...d,
          tickets: d.tickets.map((item) => (item.id === id ? queued : item)),
          notices: [
            mkNotice(
              "itg",
              `${id} needs manual reassignment because no suitable staff are available.`,
              id,
              "assignment",
            ),
            ...d.notices,
          ],
        };
      }
      const position = next.position || next.title;
      const assigned: Ticket = {
        ...ticket,
        technician: next.name,
        assignedPosition: position,
        assignedDate: time,
        acceptanceDeadline: new Date(Date.now() + 30 * 60000).toISOString(),
        declinedAssignees: excluded,
        accepted: false,
        status: "Pending Acceptance",
        updated: time,
        slaDeadline: ticket.slaDeadline || deadlineFor(ticket.priority, ticket.category),
        timeline: [
          ...ticket.timeline,
          {
            time,
            actor: "System",
            text: `${reason}. Auto-assigned to ${position}; awaiting acceptance.`,
          },
        ],
      };
      return {
        ...d,
        tickets: d.tickets.map((item) => (item.id === id ? assigned : item)),
        notices: [
          mkNotice("support", `New ticket assigned: ${id}. Respond within 30 min.`, id, "assigned"),
          mkNotice(
            "employee",
            `${id} was routed to ${ticket.supportGroup || "ITG SUPPORT"} and is pending acceptance.`,
            id,
            "assignment",
          ),
          ...d.notices,
        ],
        audit: [mkAudit("Ticket auto-assigned", id, "Queue", position), ...d.audit],
      };
    });
  };

  /** Single choke-point that mutates a ticket, then records timeline, audit and notifications. */
  function patch(id: string, change: Partial<Ticket> | ((t: Ticket) => Partial<Ticket>), o: Opts) {
    setDb((d) => {
      const t = d.tickets.find((x) => x.id === id);
      if (!t) return d;
      const time = nowIso();
      const delta = typeof change === "function" ? change(t) : change;
      const messages = o.message
        ? [
            ...(delta.messages || t.messages),
            {
              id: uid(),
              author: me.name,
              role: (role === "itg" ? "itg" : role || "system") as Message["role"],
              time,
              ...o.message,
            },
          ]
        : delta.messages || t.messages;
      const next: Ticket = {
        ...t,
        ...delta,
        messages,
        updated: time,
        timeline: [...t.timeline, { time, actor: me.name, text: o.event }],
      };
      const notices = (o.notify || [])
        .filter(([r]) => relevant(r, next) || r === "itg")
        .map(([r, text, tid]) => mkNotice(r, text, tid ?? id, "ticket"));
      return {
        ...d,
        tickets: d.tickets.map((x) => (x.id === id ? next : x)),
        notices: [...notices, ...d.notices],
        audit: o.action ? [mkAudit(o.action, id, o.prev, o.next), ...d.audit] : d.audit,
      };
    });
  }

  const deadlineFor = (priority: Priority, category: string) =>
    isoIn(slaHours(db, priority, category));

  function createTicket(v: Record<string, any>, draft: boolean, draftId?: string) {
    const needs =
      typeof v.requiresApproval === "boolean"
        ? v.requiresApproval
        : APPROVAL_TYPES.includes(v.requestType);
    const id = draftId || formatId(db.settings.ticketFormat, db.counter);
    const dept = db.departments.find((x) => x.name === v.department);
    const priority: Priority = db.settings.allowEmployeePriority
      ? v.priority
      : (db.settings.impactMatrix[`${v.impact}-${v.urgency}`] as Priority) ||
        db.settings.defaultPriority;
    const time = nowIso();
    const status: Status = draft ? "Draft" : needs ? "Pending Approval" : "Pending Assignment";
    const ticket: Ticket = {
      id,
      subject: v.subject,
      description: v.description,
      requestType: v.requestType,
      category: v.category,
      subcategory: v.subcategory || "—",
      department: v.department,
      unit: v.supportGroup === "CCG SUPPORT" ? "CCG" : "ITG",
      supportGroup: v.supportGroup || undefined,
      location: v.location,
      priority,
      impact: v.impact,
      urgency: v.urgency,
      employee: me.name,
      pm: dept?.pm || ME.pm,
      requiresApproval: needs,
      approvalStatus: needs ? (draft ? "Not Required" : "Pending") : "Not Required",
      approval: { comments: [] },
      justification: needs ? v.justification : undefined,
      technician: "",
      status,
      created: time,
      updated: time,
      slaDeadline: draft || needs ? null : deadlineFor(priority, v.category),
      messages: [{ id: uid(), author: me.name, role: "employee", text: v.description, time }],
      timeline: draft
        ? [{ time, actor: me.name, text: "Draft saved" }]
        : [
            { time, actor: me.name, text: "Ticket created and submitted" },
            {
              time,
              actor: "System",
              text: `Ticket ID ${id} generated and classified as ${v.requestType} / ${v.category}`,
            },
            {
              time,
              actor: "System",
              text: needs
                ? `Approval required. Sent to People Manager ${dept?.pm || ME.pm}`
                : v.supportGroup === "CCG SUPPORT"
                  ? "No approval required. Routed to the CCG Support queue"
                  : "No approval required. Routed to the IT Group Manager queue",
            },
          ],
      attachments: v.attachments || [],
      related: [],
    };
    setDb((d) => {
      const exists = d.tickets.some((x) => x.id === id);
      const notices: Notice[] = draft
        ? []
        : [
            mkNotice("employee", `Your ticket ${id} was submitted successfully.`, id, "submitted"),
            needs
              ? mkNotice("pm", `Approval needed: ${v.subject} from ${me.name}.`, id, "approval")
              : mkNotice("employee", `${id} is ready for automatic assignment.`, id, "assignment"),
          ];
      return {
        ...d,
        counter: exists ? d.counter : d.counter + 1,
        tickets: exists ? d.tickets.map((x) => (x.id === id ? ticket : x)) : [ticket, ...d.tickets],
        notices: [...notices, ...d.notices],
        audit: [mkAudit(draft ? "Draft saved" : "Ticket created", id, "—", status), ...d.audit],
      };
    });
    if (!draft && !needs) window.setTimeout(() => assignAutomatically(id), 0);
    return id;
  }

  function deleteTicket(id: string) {
    setDb((d) => ({
      ...d,
      tickets: d.tickets.filter((t) => t.id !== id),
      audit: [mkAudit("Ticket deleted", id), ...d.audit],
    }));
  }

  const addMessage = (id: string, text: string, internal = false) =>
    patch(
      id,
      {},
      {
        event: internal ? "Internal note added" : "Reply sent",
        message: { text, internal },
        action: internal ? "Internal note added" : undefined,
        notify: internal
          ? []
          : role === "employee"
            ? [
                ["support", `Employee replied on ${id}.`],
                ["itg", `Employee replied on ${id}.`],
              ]
            : [["employee", `${me.name} replied to your ticket ${id}.`]],
      },
    );

  const addAttachment = (id: string, names: string[]) =>
    patch(id, (t) => ({ attachments: [...t.attachments, ...names] }), {
      event: `Uploaded attachment: ${names.join(", ")}`,
    });

  function approve(id: string, comment: string) {
    patch(
      id,
      (t) => ({
        approvalStatus: "Approved",
        approval: { ...t.approval, by: me.name, date: nowIso(), comment },
        status: "Pending Assignment",
        slaDeadline: deadlineFor(t.priority, t.category),
      }),
      {
        event: `Request approved by ${me.name}${comment ? `: ${comment}` : ""}`,
        action: "Approval granted",
        prev: "Pending",
        next: "Approved",
        notify: [
          ["employee", `Your request ${id} was approved and sent to IT.`],
          ["itg", `Ticket ${id} was approved and is ready for assignment.`],
        ],
      },
    );
    window.setTimeout(
      () => assignAutomatically(id, [], "Manager approved; ready for assignment"),
      0,
    );
  }
  function reject(id: string, reason: string) {
    patch(
      id,
      (t) => ({
        approvalStatus: "Rejected",
        approval: { ...t.approval, by: me.name, date: nowIso(), comment: reason },
        status: "Closed",
        closedAt: nowIso(),
      }),
      {
        event: `Request rejected by ${me.name}: ${reason}`,
        action: "Approval rejected",
        prev: "Pending",
        next: "Closed",
        notify: [["employee", `Your request ${id} was rejected: ${reason}`]],
      },
    );
  }
  const requestApprovalInfo = (id: string, text: string) =>
    patch(
      id,
      { approvalStatus: "Info Requested" },
      {
        event: `${me.name} requested more information`,
        message: { text, kind: "approval-info" },
        action: "Approval information requested",
        notify: [["employee", `${me.name} needs more information on ${id}.`]],
      },
    );
  const addApprovalComment = (id: string, text: string) =>
    patch(
      id,
      (t) => ({
        approval: {
          ...t.approval,
          comments: [...t.approval.comments, { by: me.name, time: nowIso(), text }],
        },
      }),
      { event: `Approval comment added by ${me.name}`, action: "Approval comment added" },
    );
  const provideInfo = (id: string, text: string) =>
    patch(
      id,
      (t) => ({
        approvalStatus:
          t.requiresApproval && t.status === "Pending Approval" ? "Pending" : t.approvalStatus,
        status: t.status === "Awaiting User Response" ? "In Progress" : t.status,
      }),
      {
        event: "Employee provided additional information",
        message: { text, kind: "info-provided" },
        notify: [
          ["pm", `${me.name} added information to ${id}.`],
          ["support", `${me.name} provided the requested information on ${id}.`],
        ],
      },
    );

  function assign(id: string, technician: string, notes: string, priority?: Priority) {
    const tech = db.techs.find((item) => item.name === technician);
    patch(
      id,
      (t) => ({
        technician,
        assignedPosition: tech?.position || tech?.title || "Support Specialist",
        status: "Pending Acceptance",
        accepted: false,
        assignedDate: nowIso(),
        acceptanceDeadline: new Date(Date.now() + 30 * 60000).toISOString(),
        priority: priority || t.priority,
        slaDeadline: t.slaDeadline || deadlineFor(priority || t.priority, t.category),
      }),
      {
        event: `Assigned to ${tech?.position || "Support Specialist"}; awaiting acceptance${notes ? ` (${notes})` : ""}`,
        action: "Ticket assigned",
        prev: "Unassigned",
        next: tech?.position || "Support Specialist",
        notify: [
          ["support", `New ticket assigned: ${id}. Respond within 30 min.`],
          [
            "employee",
            `Your ticket ${id} was assigned within ${db.tickets.find((item) => item.id === id)?.supportGroup || "ITG SUPPORT"}.`,
          ],
        ],
      },
    );
  }
  const reassign = (
    id: string,
    technician: string,
    notes: string,
    from: string,
    priority?: Priority,
  ) => {
    assign(id, technician, notes, priority);
    setDb((d) => ({
      ...d,
      audit: [mkAudit("Ticket reassigned", id, from || "Unassigned", technician), ...d.audit],
    }));
  };
  const claim = (id: string) =>
    patch(
      id,
      (t) => ({
        technician: me.name,
        assignedPosition: me.title || "Support Specialist",
        status: "In Progress",
        accepted: true,
        assignedDate: nowIso(),
        slaDeadline: t.slaDeadline || deadlineFor(t.priority, t.category),
      }),
      {
        event: `${db.tickets.find((item) => item.id === id)?.supportGroup || "Support group"} took ownership and started work`,
        action: "Ticket claimed",
        prev: "Unassigned",
        next: me.name,
        notify: [
          [
            "employee",
            `Your ticket ${id} was accepted by ${db.tickets.find((item) => item.id === id)?.supportGroup || "the support group"} and is now in progress.`,
          ],
          ["itg", `${me.name} claimed ticket ${id}.`],
        ],
      },
    );
  const acceptTicket = (id: string) =>
    patch(
      id,
      { accepted: true, status: "In Progress", acceptanceDeadline: undefined },
      {
        event: "Assignment accepted; work started",
        action: "Ticket accepted",
        prev: "Pending Acceptance",
        next: "In Progress",
        notify: [
          ["itg", `${id} was accepted and is now in progress.`],
          [
            "employee",
            `${id} was accepted by ${db.tickets.find((item) => item.id === id)?.supportGroup || "the support group"} and is now in progress.`,
          ],
        ],
      },
    );

  function declineAssignment(id: string, reason: string, note = "", timedOut = false) {
    const ticket = db.tickets.find((item) => item.id === id);
    if (!ticket || ticket.status !== "Pending Acceptance") return;
    const declined = [...(ticket.declinedAssignees || []), ticket.technician].filter(Boolean);
    patch(
      id,
      {
        technician: "",
        assignedPosition: undefined,
        acceptanceDeadline: undefined,
        declinedAssignees: declined,
        accepted: false,
        status: "Pending Assignment",
      },
      {
        event: `${timedOut ? "Assignment timed out" : "Assignment declined"} by ${ticket.assignedPosition || "support staff"}: ${reason}${note ? ` — ${note}` : ""}`,
        action: timedOut ? "Assignment timed out" : "Assignment declined",
        prev: ticket.assignedPosition || "Assigned staff",
        next: "Reassignment",
        notify: [
          [
            "itg",
            `${id} was ${timedOut ? "timed out" : "declined"} (${reason}) and is being reassigned.`,
          ],
          [
            "employee",
            `${id} is being reassigned within ${ticket.supportGroup || "the support group"}.`,
          ],
        ],
      },
    );
    window.setTimeout(
      () =>
        assignAutomatically(
          id,
          declined,
          timedOut ? "No response within 30 minutes" : `Previous assignment declined: ${reason}`,
        ),
      0,
    );
  }

  const changePriority = (id: string, priority: Priority, reason: string) =>
    patch(
      id,
      (t) => ({
        priority,
        slaDeadline:
          t.slaDeadline && !["Resolved", "Closed"].includes(t.status)
            ? new Date(
                new Date(t.created).getTime() + slaHours(db, priority, t.category) * 3600000,
              ).toISOString()
            : t.slaDeadline,
      }),
      {
        event: `Priority changed to ${priority}${reason ? `: ${reason}` : ""}`,
        action: "Priority changed",
        prev: "—",
        next: priority,
        notify: [
          ["employee", `Priority of ${id} changed to ${priority}.`],
          ["support", `Priority of ${id} changed to ${priority}.`],
        ],
      },
    );

  const setStatus = (id: string, status: Status, note = "") =>
    patch(id, (t) => ({ status, accepted: status === "In Progress" ? true : t.accepted }), {
      event: `Status changed to ${status}${note ? `: ${note}` : ""}`,
      action: "Status changed",
      prev: db.tickets.find((t) => t.id === id)?.status,
      next: status,
      notify: [["employee", `Status of ${id} changed to ${status}.`]],
      message:
        note && status === "Awaiting User Response"
          ? { text: note, kind: "info-request" }
          : undefined,
    });

  const requestInfo = (id: string, text: string) =>
    patch(
      id,
      { status: "Awaiting User Response" },
      {
        event: "Requested additional information from employee",
        action: "Status changed",
        prev: db.tickets.find((t) => t.id === id)?.status,
        next: "Awaiting User Response",
        message: { text, kind: "info-request" },
        notify: [["employee", `IT Support requested more information on ${id}.`]],
      },
    );

  const escalate = (
    id: string,
    v: { level: string; reason: string; responsible: string; target: string },
  ) =>
    patch(
      id,
      (t) => ({
        status: "Escalated",
        escalation: {
          level: v.level,
          reason: v.reason,
          responsible: v.responsible,
          date: nowIso(),
          target: new Date(v.target).toISOString(),
          status: "Active",
          history: [
            ...(t.escalation?.history || []),
            {
              time: nowIso(),
              text: `Escalated by ${me.name} to ${v.level} (${v.responsible}): ${v.reason}`,
            },
          ],
        },
      }),
      {
        event: `Escalated to ${v.level} (${v.responsible})`,
        action: "Ticket escalated",
        prev: db.tickets.find((t) => t.id === id)?.status,
        next: "Escalated",
        notify: [
          ["itg", `Escalation: ${id} escalated to ${v.level}.`],
          ["employee", `Your ticket ${id} was escalated for specialist attention.`],
        ],
      },
    );
  const deescalate = (id: string, note: string, returnTo: Status = "In Progress") =>
    patch(
      id,
      (t) => ({
        status: returnTo,
        escalation: t.escalation
          ? {
              ...t.escalation,
              status: "Resolved",
              history: [
                ...t.escalation.history,
                { time: nowIso(), text: `Escalation closed by ${me.name}: ${note}` },
              ],
            }
          : undefined,
      }),
      {
        event: `Escalation closed: ${note}`,
        action: "Escalation closed",
        prev: "Escalated",
        next: returnTo,
        notify: [["support", `Escalation on ${id} was closed and returned to you.`]],
      },
    );

  const resolve = (id: string, v: Record<string, any>) =>
    patch(
      id,
      {
        status: "Resolved",
        resolvedAt: nowIso(),
        resolution: {
          rootCause: v.rootCause,
          category: v.category,
          description: v.description,
          troubleshooting: v.troubleshooting,
          timeSpent: v.timeSpent,
          resolvedBy: me.name,
          date: new Date(v.date).toISOString(),
        },
      },
      {
        event: `Ticket resolved. Root cause: ${v.rootCause}`,
        action: "Ticket resolved",
        prev: db.tickets.find((t) => t.id === id)?.status,
        next: "Resolved",
        message: { text: `Resolved: ${v.description}`, kind: "resolution" },
        notify: [
          ["employee", `Your ticket ${id} was resolved. Please confirm the solution.`],
          ["itg", `${me.name} resolved ${id}.`],
        ],
      },
    );

  const confirmResolution = (id: string, rating: number, comment: string) =>
    patch(
      id,
      { status: "Closed", closedAt: nowIso(), csat: rating, csatComment: comment },
      {
        event: `Resolution confirmed. CSAT ${rating}/5. Ticket closed`,
        action: "Ticket closed",
        prev: "Resolved",
        next: "Closed",
        notify: [
          ["support", `${me.name} confirmed the resolution of ${id} (CSAT ${rating}/5).`],
          ["itg", `Ticket ${id} closed with CSAT ${rating}/5.`],
        ],
      },
    );

  const reopen = (id: string, reason: string) =>
    patch(
      id,
      (t) => ({
        status: "Reopened",
        resolvedAt: undefined,
        closedAt: undefined,
        accepted: false,
        slaDeadline: isoIn(Math.max(4, slaHours(db, t.priority, t.category) / 2)),
      }),
      {
        event: `Ticket reopened: ${reason}`,
        action: "Ticket reopened",
        prev: db.tickets.find((t) => t.id === id)?.status,
        next: "Reopened",
        message: { text: `Reopening reason: ${reason}`, kind: "reopen" },
        notify: [
          ["itg", `Ticket ${id} was reopened.`],
          ["support", `Ticket ${id} was reopened: ${reason}`],
        ],
      },
    );

  const closeTicket = (id: string, note: string) =>
    patch(
      id,
      { status: "Closed", closedAt: nowIso() },
      {
        event: `Ticket closed by ${me.name}${note ? `: ${note}` : ""}`,
        action: "Ticket closed",
        prev: db.tickets.find((t) => t.id === id)?.status,
        next: "Closed",
        notify: [["employee", `Your ticket ${id} was closed.`]],
      },
    );

  const editTicket = (id: string, v: Partial<Ticket>) =>
    patch(id, v, {
      event: `Ticket details edited by ${me.name}`,
      action: "Ticket edited",
      next: "Details updated",
    });
  const declareMajor = (id: string, mode: "declare" | "update" | "close", text: string) =>
    patch(
      id,
      (t) => ({
        majorIncident: mode !== "close",
        majorUpdates: [...(t.majorUpdates || []), { time: nowIso(), text }],
      }),
      {
        event:
          mode === "declare"
            ? `Declared as major incident: ${text}`
            : mode === "update"
              ? `Major incident update: ${text}`
              : `Major incident closed: ${text}`,
        action:
          mode === "declare"
            ? "Major incident declared"
            : mode === "update"
              ? "Major incident update"
              : "Major incident closed",
        notify: mode === "declare" ? [["support", `Major incident declared on ${id}.`]] : [],
      },
    );
  const linkRelated = (id: string, other: string) => {
    patch(id, (t) => ({ related: Array.from(new Set([...t.related, other])) }), {
      event: `Linked related ticket ${other}`,
    });
    patch(other, (t) => ({ related: Array.from(new Set([...t.related, id])) }), {
      event: `Linked related ticket ${id}`,
    });
  };
  const sendReminder = (id: string) =>
    patch(
      id,
      {},
      {
        event: `Approval reminder sent to People Manager by ${me.name}`,
        action: "Approval reminder sent",
        notify: [["pm", `Reminder: ${id} is waiting for your approval.`]],
      },
    );

  function upsert<K extends ListKey>(
    key: K,
    item: { id: string } & Record<string, any>,
    label: string,
  ) {
    setDb((d) => {
      const list = d[key] as unknown as ({ id: string } & Record<string, any>)[];
      const old = list.find((x) => x.id === item.id);
      const next = old ? list.map((x) => (x.id === item.id ? item : x)) : [item, ...list];
      const name = item.name || item.title || item.event || item.id;
      return {
        ...d,
        [key]: next,
        audit: [
          mkAudit(
            `${old ? "Updated" : "Created"} ${label}`,
            `${item.id} ${name}`,
            old ? (old.status ?? "Previous values") : "—",
            old && old.status !== item.status
              ? item.status
              : old
                ? "Updated values"
                : (item.status ?? "Created"),
          ),
          ...d.audit,
        ],
      };
    });
  }
  function remove<K extends ListKey>(key: K, id: string, label: string) {
    setDb((d) => ({
      ...d,
      [key]: (d[key] as unknown as { id: string }[]).filter((x) => x.id !== id),
      audit: [mkAudit(`Deleted ${label}`, id), ...d.audit],
    }));
  }
  const updateSettings = (v: Settings, label: string) =>
    setDb((d) => ({
      ...d,
      settings: { ...d.settings, ...v },
      audit: [
        mkAudit("System settings updated", label, "Previous values", "Updated values"),
        ...d.audit,
      ],
    }));
  const setPermissions = (p: Permissions, changes: number) =>
    setDb((d) => ({
      ...d,
      permissions: p,
      audit: [
        mkAudit(
          "Permissions changed",
          "Roles & Permissions",
          "Previous matrix",
          `${changes} change(s) saved`,
        ),
        ...d.audit,
      ],
    }));
  const updateProfile = (r: Role, v: Partial<Profile>) =>
    setDb((d) => ({ ...d, profiles: { ...d.profiles, [r]: { ...d.profiles[r], ...v } } }));
  const addNotice = (r: Role, text: string, kind = "info", ticketId?: string) =>
    setDb((d) => ({ ...d, notices: [mkNotice(r, text, ticketId, kind), ...d.notices] }));
  const markRead = (id: string) =>
    setDb((d) => ({
      ...d,
      notices: d.notices.map((n) => (n.id === id ? { ...n, read: true } : n)),
    }));
  const markAllRead = (r: Role) =>
    setDb((d) => ({
      ...d,
      notices: d.notices.map((n) => (n.role === r ? { ...n, read: true } : n)),
    }));
  const dismissNotice = (id: string) =>
    setDb((d) => ({ ...d, notices: d.notices.filter((n) => n.id !== id) }));
  const logAudit = (action: string, record: string, prev?: string, next?: string) =>
    setDb((d) => ({ ...d, audit: [mkAudit(action, record, prev, next), ...d.audit] }));
  const addArticle = (v: Partial<Article>) =>
    setDb((d) => ({
      ...d,
      articles: [
        {
          id: `KB-${pad(d.articles.length + 1, 3)}`,
          title: v.title || "",
          category: v.category || "Other IT Concerns",
          body: v.body || "",
          author: me.name,
          status: role === "itg" ? "Published" : "Pending Review",
          views: 0,
          helpful: 0,
          updated: nowIso(),
        },
        ...d.articles,
      ],
      notices:
        role === "support"
          ? [
              mkNotice(
                "itg",
                `${me.name} suggested a knowledge article: ${v.title}.`,
                undefined,
                "kb",
              ),
              ...d.notices,
            ]
          : d.notices,
      audit: [mkAudit("Knowledge article suggested", v.title || ""), ...d.audit],
    }));
  const voteArticle = (id: string) =>
    setDb((d) => ({
      ...d,
      articles: d.articles.map((a) => (a.id === id ? { ...a, helpful: a.helpful + 1 } : a)),
    }));
  const viewArticle = (id: string) =>
    setDb((d) => ({
      ...d,
      articles: d.articles.map((a) => (a.id === id ? { ...a, views: a.views + 1 } : a)),
    }));

  // The shared support prototype is scoped to its selected group; other roles retain their
  // existing authorization rules through canSee and their page-level selectors.
  const view: DB = useMemo(() => {
    if (role !== "support") return db;
    const group = unit === "CCG" ? "CCG SUPPORT" : "ITG SUPPORT";
    const tickets = db.tickets.filter((ticket) => (ticket.supportGroup || "ITG SUPPORT") === group);
    const visibleIds = new Set(tickets.map((ticket) => ticket.id));
    return {
      ...db,
      tickets,
      notices: db.notices.filter(
        (notice) =>
          notice.role !== "support" || !notice.ticketId || visibleIds.has(notice.ticketId),
      ),
    };
  }, [db, role, unit]);
  return {
    db: view,
    setDb,
    role,
    unit,
    me,
    page,
    params,
    go,
    login,
    logout,
    collapsed,
    setCollapsed,
    mobileOpen,
    setMobileOpen,
    toasts,
    toast,
    dismissToast,
    createTicket,
    deleteTicket,
    addMessage,
    addAttachment,
    approve,
    reject,
    requestApprovalInfo,
    addApprovalComment,
    provideInfo,
    assign,
    reassign,
    claim,
    acceptTicket,
    declineAssignment,
    changePriority,
    setStatus,
    requestInfo,
    escalate,
    deescalate,
    resolve,
    confirmResolution,
    reopen,
    closeTicket,
    editTicket,
    declareMajor,
    linkRelated,
    sendReminder,
    upsert,
    remove,
    updateSettings,
    setPermissions,
    updateProfile,
    addNotice,
    markRead,
    markAllRead,
    dismissNotice,
    logAudit,
    addArticle,
    voteArticle,
    viewArticle,
  };
}

export function StoreProvider({ children }: { children: ReactNode }) {
  const store = useProvideStore();
  return <Ctx.Provider value={store}>{children}</Ctx.Provider>;
}
