import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import {
  Activity,
  AlertOctagon,
  AlertTriangle,
  Bell,
  BellRing,
  BookOpen,
  Building2,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  CircleHelp,
  ClipboardCheck,
  ClipboardList,
  Clock,
  Database,
  Eye,
  FilePlus2,
  FileSearch,
  FileText,
  FolderTree,
  Gauge,
  GitBranch,
  History,
  Inbox,
  KeyRound,
  LayoutDashboard,
  Layers,
  ListChecks,
  LogOut,
  Menu,
  MessageCircle,
  Radar,
  ScrollText,
  Search,
  Settings,
  ShieldCheck,
  SlidersHorizontal,
  Ticket,
  TicketCheck,
  Timer,
  TrendingUp,
  User,
  UserCog,
  Users,
  UsersRound,
  Wrench,
  X,
  Zap,
  type LucideIcon,
} from "lucide-react";
import { canSee, useStore, type DB } from "./store";
import type { Role } from "./types";
import { Avatar, ToastHost, useExclusive } from "./ui";
import { ago, cx, isActive } from "./lib";
import { ME, UNITS } from "./seed";

type NavItem = { id: string; label: string; icon: LucideIcon };
type NavSection = { title?: string; items: NavItem[] };

export const NAV: Record<Role, NavSection[]> = {
  employee: [
    {
      items: [
        { id: "dashboard", label: "Dashboard", icon: LayoutDashboard },
        { id: "tickets", label: "My Tickets", icon: TicketCheck },
        { id: "create", label: "Create New Ticket", icon: FilePlus2 },
        { id: "requests", label: "My Service Requests", icon: ClipboardList },
        { id: "kb", label: "Knowledge Base", icon: BookOpen },
        { id: "messages", label: "Messages", icon: MessageCircle },
        { id: "profile", label: "My Profile", icon: User },
        { id: "help", label: "Help & Support", icon: CircleHelp },
        { id: "logout", label: "Logout", icon: LogOut },
      ],
    },
  ],
  pm: [
    {
      items: [
        { id: "dashboard", label: "Dashboard", icon: LayoutDashboard },
        { id: "dept-tickets", label: "Department Tickets", icon: TicketCheck },
        { id: "approvals", label: "Pending Approvals", icon: ClipboardCheck },
        { id: "employee-requests", label: "Employee Requests", icon: UsersRound },
        { id: "monitoring", label: "Department Monitoring", icon: Activity },
        { id: "tracking", label: "Ticket Tracking", icon: Radar },
        { id: "reports", label: "Department Reports", icon: FileText },
        { id: "kb", label: "Knowledge Base", icon: BookOpen },
        { id: "messages", label: "Messages", icon: MessageCircle },
        { id: "profile", label: "My Profile", icon: User },
        { id: "logout", label: "Logout", icon: LogOut },
      ],
    },
  ],
  itg: [
    {
      title: "Overview",
      items: [
        { id: "dashboard", label: "Dashboard", icon: LayoutDashboard },
        { id: "all-tickets", label: "All Tickets", icon: Ticket },
        { id: "queue", label: "Ticket Queue", icon: Layers },
        { id: "unassigned", label: "Unassigned Tickets", icon: Inbox },
      ],
    },
    {
      title: "Ticket Management",
      items: [
        { id: "assignment", label: "Ticket Assignment", icon: UserCog },
        { id: "escalation", label: "Ticket Escalation", icon: Zap },
        { id: "approvals", label: "Ticket Approvals", icon: ClipboardCheck },
        { id: "sla-monitoring", label: "SLA Monitoring", icon: Timer },
        { id: "major-incidents", label: "Major Incidents", icon: AlertOctagon },
        { id: "service-requests", label: "Service Requests", icon: ClipboardList },
        { id: "history", label: "Ticket History", icon: History },
      ],
    },
    {
      title: "Users & Organization",
      items: [
        { id: "employees", label: "Employee Management", icon: Users },
        { id: "pms", label: "People Manager Management", icon: UsersRound },
        { id: "techs", label: "IT Support Team Management", icon: Wrench },
        { id: "departments", label: "Department Management", icon: Building2 },
        { id: "roles", label: "Roles & Permissions", icon: KeyRound },
      ],
    },
    {
      title: "Service Management",
      items: [
        { id: "catalog", label: "Service Catalog", icon: ListChecks },
        { id: "categories", label: "Categories & Subcategories", icon: FolderTree },
        { id: "priority", label: "Priority & Impact Settings", icon: SlidersHorizontal },
        { id: "sla-policies", label: "SLA Policies", icon: Clock },
        { id: "kb-admin", label: "Knowledge Base Management", icon: BookOpen },
      ],
    },
    {
      title: "Reports & Analytics",
      items: [
        { id: "reports", label: "Reports & Analytics", icon: TrendingUp },
        { id: "tech-performance", label: "Technician Performance", icon: Gauge },
        { id: "dept-performance", label: "Department Performance", icon: GitBranch },
        { id: "resolution-reports", label: "Ticket Resolution Reports", icon: CheckCircle2 },
        { id: "audit", label: "Audit Logs", icon: ScrollText },
      ],
    },
    {
      title: "System Administration",
      items: [
        { id: "notification-mgmt", label: "Notification Management", icon: BellRing },
        { id: "settings", label: "System Settings", icon: Settings },
        { id: "backup", label: "Backup & Maintenance", icon: Database },
        { id: "messages", label: "Messages", icon: MessageCircle },
        { id: "profile", label: "My Profile", icon: User },
        { id: "logout", label: "Logout", icon: LogOut },
      ],
    },
  ],
  support: [
    {
      items: [
        { id: "dashboard", label: "Dashboard", icon: LayoutDashboard },
        { id: "assigned", label: "My Assigned Tickets", icon: TicketCheck },
        { id: "available", label: "Available Tickets", icon: Inbox },
        { id: "in-progress", label: "In Progress", icon: Activity },
        { id: "awaiting", label: "Awaiting User Response", icon: Clock },
        { id: "escalated", label: "Escalated Tickets", icon: Zap },
        { id: "resolved", label: "Resolved Tickets", icon: CheckCircle2 },
        { id: "history", label: "Ticket History", icon: History },
        { id: "kb", label: "Knowledge Base", icon: BookOpen },
        { id: "performance", label: "My Performance", icon: Gauge },
        { id: "messages", label: "Messages", icon: MessageCircle },
        { id: "profile", label: "My Profile", icon: User },
        { id: "logout", label: "Logout", icon: LogOut },
      ],
    },
  ],
};

export const PORTAL: Record<Role, string> = {
  employee: "Employee Portal",
  pm: "People Manager Console",
  itg: "ITG Administration",
  support: "IT Support Workspace",
};

function badgeFor(role: Role, id: string, db: DB): number {
  const mine = db.tickets.filter((t) => canSee(role, t));
  const unread = db.notices.filter((n) => n.role === role && !n.read).length;
  if (id === "notifications") return unread;
  if (id === "approvals") return mine.filter((t) => t.status === "Pending Approval").length;
  if (role === "itg" && id === "unassigned")
    return mine.filter((t) => !t.technician && ["Open", "Pending Assignment"].includes(t.status))
      .length;
  if (role === "itg" && id === "escalation")
    return mine.filter((t) => t.status === "Escalated").length;
  if (role === "support" && id === "available")
    return db.tickets.filter(
      (t) => !t.technician && ["Open", "Pending Assignment"].includes(t.status),
    ).length;
  if (role === "support" && id === "escalated")
    return mine.filter((t) => t.status === "Escalated").length;
  return 0;
}

function Sidebar() {
  const {
    role,
    page,
    params,
    go,
    logout,
    collapsed,
    setCollapsed,
    mobileOpen,
    setMobileOpen,
    db,
    unit,
  } = useStore();
  const [closed, setClosed] = useState<Record<string, boolean>>({});
  const hoverTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  useExclusive(mobileOpen, () => setMobileOpen(false));
  useEffect(
    () => () => {
      if (hoverTimer.current) clearTimeout(hoverTimer.current);
    },
    [],
  );
  if (!role) return null;
  const activeId = page === "ticket" ? params.from : page;
  const canHover = () =>
    window.matchMedia("(min-width: 1025px) and (hover: hover) and (pointer: fine)").matches;
  const expandOnHover = () => {
    if (!canHover()) return;
    if (hoverTimer.current) clearTimeout(hoverTimer.current);
    hoverTimer.current = setTimeout(() => setCollapsed(false), 150);
  };
  const collapseOnLeave = () => {
    if (!canHover()) return;
    if (hoverTimer.current) clearTimeout(hoverTimer.current);
    hoverTimer.current = null;
    setCollapsed(true);
  };

  return (
    <>
      <aside
        className={cx("sidebar", collapsed && "sidebar--collapsed", mobileOpen && "sidebar--open")}
        aria-label="Main navigation"
        onMouseEnter={expandOnHover}
        onMouseLeave={collapseOnLeave}
      >
        <div className="sidebar__brand">
          <div className="brand-mark" aria-hidden="true">
            P
          </div>
          <div className="brand-text">
            <b>PMSG</b>
            <span>TICKETING SYSTEM</span>
          </div>
          <button
            className="sidebar__close"
            onClick={() => setMobileOpen(false)}
            aria-label="Close menu"
          >
            <X size={18} />
          </button>
        </div>
        <div className="sidebar__role">
          {unit && (
            <em className="unit-badge" title={UNITS[unit].short}>
              <i />
              {unit} · {UNITS[unit].theme}
            </em>
          )}
          <span>{PORTAL[role]}</span>
          <small>
            {role === "itg"
              ? "Full administration"
              : role === "pm"
                ? "Department scope"
                : role === "support"
                  ? "Assigned work"
                  : "Self-service"}
          </small>
        </div>
        <nav>
          {NAV[role].map((sec, si) => {
            const shut = !!sec.title && closed[sec.title];
            return (
              <div key={si} className={cx("nav-group", shut && "nav-group--closed")}>
                {sec.title && (
                  <>
                    <button
                      className="nav-group__title"
                      onClick={() => setClosed({ ...closed, [sec.title!]: !closed[sec.title!] })}
                      aria-expanded={!shut}
                    >
                      {sec.title}
                      <ChevronDown size={13} />
                    </button>
                    <hr className="nav-sep" />
                  </>
                )}
                <div className="nav-items">
                  {sec.items.map((it) => {
                    const badge = badgeFor(role, it.id, db);
                    const active = activeId === it.id || (it.id === "create" && page === "create");
                    return (
                      <button
                        key={it.id}
                        className={cx(
                          "nav-item",
                          active && "active",
                          it.id === "logout" && "nav-item--logout",
                        )}
                        onClick={() => (it.id === "logout" ? logout() : go(it.id))}
                        aria-label={it.label}
                        aria-current={active ? "page" : undefined}
                      >
                        <it.icon size={18} />
                        <span className="nav-label">{it.label}</span>
                        {badge > 0 && <i className="nav-badge">{badge}</i>}
                      </button>
                    );
                  })}
                </div>
              </div>
            );
          })}
        </nav>
      </aside>
      {mobileOpen && (
        <button
          className="drawer-overlay"
          aria-label="Close menu"
          onClick={() => setMobileOpen(false)}
        />
      )}
    </>
  );
}

const kindIcon = (k: string): LucideIcon =>
  (
    {
      approval: ClipboardCheck,
      sla: AlertTriangle,
      escalation: Zap,
      major: AlertOctagon,
      kb: BookOpen,
      assigned: Wrench,
      resolved: CheckCircle2,
      assignment: Inbox,
    } as Record<string, LucideIcon>
  )[k] || Bell;
export { kindIcon };

export const noticeTitle = (kind: string) =>
  (
    {
      approval: "Approval required",
      assigned: "New ticket assigned",
      assignment: "Assignment update",
      resolved: "Ticket resolved",
      escalation: "Escalation update",
      submitted: "Ticket submitted",
      ticket: "Ticket update",
      info: "System update",
    } as Record<string, string>
  )[kind] || "Notification";

function Topbar() {
  const s = useStore();
  const {
    role,
    db,
    page,
    params,
    go,
    me,
    setMobileOpen,
    markRead,
    markAllRead,
    dismissNotice,
    logout,
    unit,
  } = s;
  const [q, setQ] = useState("");
  const [focus, setFocus] = useState(false);
  const [bell, setBell] = useState(false);
  const [prof, setProf] = useState(false);
  useExclusive(bell, () => setBell(false));
  useExclusive(prof, () => setProf(false));
  useExclusive(focus && q.trim().length >= 2, () => setFocus(false));
  const results = useMemo(() => {
    if (!role || q.trim().length < 2) return { tickets: [], kb: [] };
    const k = q.toLowerCase();
    return {
      tickets: db.tickets
        .filter(
          (t) =>
            canSee(role, t) &&
            `${t.id} ${t.subject} ${t.employee} ${t.category}`.toLowerCase().includes(k),
        )
        .slice(0, 5),
      kb: db.articles
        .filter((a) => a.status === "Published" && a.title.toLowerCase().includes(k))
        .slice(0, 2),
    };
  }, [q, db.tickets, db.articles, role]);
  if (!role) return null;
  const notices = db.notices
    .filter((n) => n.role === role)
    .sort((a, b) => b.time.localeCompare(a.time));
  const unread = notices.filter((n) => !n.read).length;
  const label = NAV[role]
    .flatMap((x) => x.items)
    .find((i) => i.id === (page === "ticket" ? params.from : page))?.label;
  const crumb =
    page === "ticket"
      ? "Ticket details"
      : page === "create"
        ? "Create New Ticket"
        : page === "notifications"
          ? "Notifications"
          : label || "Dashboard";
  const open = (id: string) => {
    const t = db.tickets.find((x) => x.id === id);
    if (t && canSee(role, t))
      go(
        t.status === "Draft" ? "create" : "ticket",
        t.status === "Draft"
          ? { draftId: id }
          : {
              id,
              from: {
                employee: "tickets",
                pm: "dept-tickets",
                itg: "all-tickets",
                support: "assigned",
              }[role],
            },
      );
  };
  return (
    <header className="topbar">
      <button
        className="icon-btn topbar__menu"
        onClick={() => setMobileOpen(true)}
        aria-label="Open menu"
      >
        <Menu size={20} />
      </button>
      {unit && (
        <span className="unit-chip" title={UNITS[unit].short}>
          <i />
          {unit}
          <small>{UNITS[unit].short}</small>
        </span>
      )}
      <nav className="crumbs" aria-label="Breadcrumb">
        <span>{PORTAL[role]}</span>
        <ChevronRight size={13} />
        <b>{crumb}</b>
      </nav>
      <div className="gsearch">
        <Search size={16} />
        <input
          value={q}
          placeholder="Search tickets, employees, categories, articles…"
          onChange={(e) => setQ(e.target.value)}
          onFocus={() => setFocus(true)}
          onBlur={() => setFocus(false)}
          onKeyDown={(e) => {
            if (e.key === "Escape") setQ("");
            if (e.key === "Enter" && results.tickets[0]) {
              open(results.tickets[0].id);
              setQ("");
            }
          }}
          aria-label="Global search"
        />
        {q && (
          <button onClick={() => setQ("")} aria-label="Clear search">
            <X size={14} />
          </button>
        )}
        {focus && q.trim().length >= 2 && (
          <div className="gsearch__results" onMouseDown={(e) => e.preventDefault()}>
            {results.tickets.length === 0 && results.kb.length === 0 && (
              <p className="gsearch__empty">No accessible results for “{q}”.</p>
            )}
            {results.tickets.map((t) => (
              <button
                key={t.id}
                onClick={() => {
                  open(t.id);
                  setQ("");
                }}
              >
                <Ticket size={15} />
                <span>
                  <b>{t.subject}</b>
                  <small>
                    {t.id} · {t.employee} · {t.status}
                  </small>
                </span>
              </button>
            ))}
            {results.kb.map((a) => (
              <button
                key={a.id}
                onClick={() => {
                  go("kb");
                  setQ("");
                }}
              >
                <BookOpen size={15} />
                <span>
                  <b>{a.title}</b>
                  <small>Knowledge base · {a.category}</small>
                </span>
              </button>
            ))}
          </div>
        )}
      </div>
      <div className="topbar__right">
        <div className="pop-wrap">
          <button
            className="icon-btn icon-btn--bordered"
            onClick={() => {
              setBell(!bell);
              setProf(false);
            }}
            aria-label={`Notifications, ${unread} unread`}
          >
            <Bell size={18} />
            {unread > 0 && <i className="dot-count">{unread}</i>}
          </button>
          {bell && (
            <>
              <div className="menu-catcher" onClick={() => setBell(false)} />
              <div className="popover popover--wide">
                <header className="notice-popover__head">
                  <b>Notifications</b>
                  <span>
                    <button
                      className="link-btn"
                      onClick={() => {
                        setBell(false);
                        go("notifications");
                      }}
                    >
                      Maximize
                    </button>
                    <button className="link-btn" onClick={() => markAllRead(role)}>
                      Mark all as read
                    </button>
                  </span>
                </header>
                {notices.length === 0 && (
                  <div className="notice-popover__empty">
                    <CheckCircle2 size={22} />
                    <b>You're all caught up</b>
                  </div>
                )}
                {notices.slice(0, 5).map((n) => {
                  const Icon = kindIcon(n.kind);
                  return (
                    <div key={n.id} className={cx("notice-panel-item", !n.read && "unread")}>
                      <button
                        className="notice-panel-item__main"
                        onClick={() => {
                          markRead(n.id);
                          setBell(false);
                          n.ticketId ? open(n.ticketId) : go("notifications");
                        }}
                      >
                        <span className="notice-icon">
                          <Icon size={15} />
                        </span>
                        <span>
                          <b>{noticeTitle(n.kind)}</b>
                          <span>{n.text}</span>
                          <small>{ago(n.time)}</small>
                        </span>
                      </button>
                      <div className="notice-panel-item__actions">
                        {!n.read && <button onClick={() => markRead(n.id)}>Mark as Read</button>}
                        <button onClick={() => dismissNotice(n.id)}>Delete</button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </>
          )}
        </div>
        <div className="pop-wrap">
          <button
            className="profile-btn"
            onClick={() => {
              setProf(!prof);
              setBell(false);
            }}
            aria-label="Account menu"
          >
            <Avatar name={me.name} size={34} />
            <span>
              <b>{me.name}</b>
              <small>{me.title}</small>
            </span>
            <ChevronDown size={14} />
          </button>
          {prof && (
            <>
              <div className="menu-catcher" onClick={() => setProf(false)} />
              <div className="popover">
                <header className="popover__user">
                  <Avatar name={me.name} size={38} />
                  <span>
                    <b>{me.name}</b>
                    <small>{me.email}</small>
                  </span>
                </header>
                <button
                  className="popover__item"
                  onClick={() => {
                    setProf(false);
                    go("profile");
                  }}
                >
                  <User size={15} /> My profile
                </button>
                <button
                  className="popover__item"
                  onClick={() => {
                    setProf(false);
                    go("notifications");
                  }}
                >
                  <Bell size={15} /> Notifications
                </button>
                <button
                  className="popover__item danger"
                  onClick={() => {
                    setProf(false);
                    logout();
                  }}
                >
                  <LogOut size={15} /> Sign out
                </button>
              </div>
            </>
          )}
        </div>
      </div>
    </header>
  );
}

export function Shell({ children }: { children: ReactNode }) {
  const { collapsed } = useStore();
  return (
    <div className={cx("app", collapsed && "app--collapsed")}>
      <Sidebar />
      <div className="app-main">
        <Topbar />
        <main className="content">{children}</main>
      </div>
      <ToastHost />
    </div>
  );
}
