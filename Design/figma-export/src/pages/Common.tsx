import { useState } from "react";
import {
  Bell,
  BookOpen,
  Check,
  CheckCheck,
  Eye,
  MessageCircle,
  Plus,
  Search,
  Send,
  ThumbsUp,
  Trash2,
} from "lucide-react";
import { useStore, canSee } from "../store";
import {
  Avatar,
  Badge,
  Empty,
  FormFields,
  FormModal,
  Modal,
  PageHeader,
  Panel,
  StatCard,
  StatGrid,
  Tabs,
  Toggle,
  useForm,
  type Field,
} from "../ui";
import { ago, cx, fmtDate, fmtDT } from "../lib";
import { kindIcon, noticeTitle } from "../shell";
import { FROM } from "./Tickets";

export function NotificationsPage() {
  const { db, role, markRead, markAllRead, dismissNotice, go, toast } = useStore();
  const [tab, setTab] = useState("all");
  if (!role) return null;
  const all = db.notices
    .filter((n) => n.role === role)
    .sort((a, b) => b.time.localeCompare(a.time));
  const list = tab === "unread" ? all.filter((n) => !n.read) : all;
  const unread = all.filter((n) => !n.read).length;
  const open = (id: string, tid?: string) => {
    markRead(id);
    const t = tid ? db.tickets.find((x) => x.id === tid) : undefined;
    if (t && canSee(role, t))
      go(
        t.status === "Draft" ? "create" : "ticket",
        t.status === "Draft" ? { draftId: t.id } : { id: t.id, from: FROM[role] },
      );
  };
  return (
    <>
      <PageHeader
        eyebrow="Activity center"
        title="Notifications"
        desc="Ticket updates, approvals, assignments, SLA warnings and resolutions."
        actions={
          <button
            className="btn btn--secondary"
            disabled={unread === 0}
            onClick={() => {
              markAllRead(role);
              toast("All notifications marked as read.");
            }}
          >
            <Check size={15} /> Mark all as read
          </button>
        }
      />
      <Panel flush>
        <Tabs
          active={tab}
          onChange={setTab}
          tabs={[
            { id: "all", label: "All", count: all.length },
            { id: "unread", label: "Unread", count: unread },
          ]}
        />
        {list.length === 0 && (
          <Empty
            icon={Bell}
            title="You're all caught up"
            text="New notifications will appear here."
          />
        )}
        <ul className="notice-list">
          {list.map((n) => {
            const Icon = kindIcon(n.kind);
            return (
              <li key={n.id} className={cx("notification-row", !n.read && "unread")}>
                <button className="notice-list__main" onClick={() => open(n.id, n.ticketId)}>
                  <span className="notice-icon">
                    <Icon size={16} />
                  </span>
                  <span>
                    <b>{noticeTitle(n.kind)}</b>
                    <span>{n.text}</span>
                    <small>
                      {n.ticketId ? `${n.ticketId} · ` : ""}
                      {ago(n.time)}
                    </small>
                  </span>
                  {!n.read && <i className="unread-dot" aria-label="Unread" />}
                </button>
                <div className="notification-row__actions">
                  {!n.read && (
                    <button className="btn btn--ghost btn--sm" onClick={() => markRead(n.id)}>
                      <Check size={14} /> Mark as Read
                    </button>
                  )}
                  <button className="btn btn--ghost btn--sm" onClick={() => dismissNotice(n.id)}>
                    <Trash2 size={14} /> Delete
                  </button>
                </div>
              </li>
            );
          })}
        </ul>
      </Panel>
    </>
  );
}

type ChatMessage = {
  id: string;
  text: string;
  time: string;
  sent: boolean;
  delivered?: boolean;
};

export function MessagingPage() {
  const { db, role, me, toast } = useStore();
  const contacts =
    role === "employee"
      ? db.techs
      : role === "support"
        ? db.employees
        : role === "pm"
          ? db.employees.filter((person) => person.department === me.department)
          : [...db.techs, ...db.pms];
  const [active, setActive] = useState(contacts[0]?.id || "");
  const [text, setText] = useState("");
  const [threads, setThreads] = useState<Record<string, ChatMessage[]>>(() =>
    Object.fromEntries(
      contacts.map((contact, index) => [
        contact.id,
        [
          {
            id: `welcome-${contact.id}`,
            text:
              index % 2
                ? "Hello. Let me know if you need an update on your request."
                : "Hi, I’m available if you need help with an active ticket.",
            time: new Date(Date.now() - (index + 1) * 22 * 60000).toISOString(),
            sent: false,
          },
        ],
      ]),
    ),
  );
  const contact = contacts.find((person) => person.id === active) || contacts[0];
  if (!contact) {
    return (
      <>
        <PageHeader eyebrow="Communication" title="Messages" />
        <Panel>
          <Empty icon={MessageCircle} title="No contacts available" />
        </Panel>
      </>
    );
  }
  const messages = threads[contact.id] || [];
  const send = () => {
    if (!text.trim()) return;
    setThreads((current) => ({
      ...current,
      [contact.id]: [
        ...(current[contact.id] || []),
        {
          id: `msg-${Date.now()}`,
          text: text.trim(),
          time: new Date().toISOString(),
          sent: true,
          delivered: true,
        },
      ],
    }));
    setText("");
    toast("Message sent.");
  };
  return (
    <>
      <PageHeader
        eyebrow="Communication"
        title="Messages"
        desc="Keep ticket-related conversations with employees and support teams in one place."
      />
      <div className="messaging">
        <aside className="message-contacts">
          <header>Contacts</header>
          {contacts.map((person, index) => (
            <button
              key={person.id}
              className={cx(active === person.id && "active")}
              onClick={() => setActive(person.id)}
            >
              <span className="contact-avatar">
                <Avatar name={person.name} size={38} />
                <i className={index % 4 === 3 ? "away" : ""} />
              </span>
              <span>
                <b>{person.name}</b>
                <small>{index % 4 === 3 ? "Away" : "Online"}</small>
              </span>
            </button>
          ))}
        </aside>
        <section className="message-conversation">
          <header>
            <span className="contact-avatar">
              <Avatar name={contact.name} size={40} />
              <i />
            </span>
            <span>
              <b>{contact.name}</b>
              <small>Online</small>
            </span>
          </header>
          <div className="message-history">
            {messages.map((message) => (
              <div key={message.id} className={cx("message-bubble", message.sent && "sent")}>
                <p>{message.text}</p>
                <small>
                  {fmtDT(message.time)}
                  {message.sent && message.delivered && (
                    <>
                      {" "}
                      <CheckCheck size={12} /> Delivered
                    </>
                  )}
                </small>
              </div>
            ))}
          </div>
          <footer>
            <textarea
              rows={2}
              value={text}
              onChange={(event) => setText(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === "Enter" && !event.shiftKey) {
                  event.preventDefault();
                  send();
                }
              }}
              placeholder={`Message ${contact.name}`}
            />
            <button className="btn btn--primary" disabled={!text.trim()} onClick={send}>
              <Send size={15} /> Send
            </button>
          </footer>
        </section>
      </div>
    </>
  );
}

export function KnowledgeBase() {
  const s = useStore();
  const { db, role, go, toast } = s;
  const [q, setQ] = useState("");
  const [cat, setCat] = useState("All");
  const [open, setOpen] = useState<string | null>(null);
  const [voted, setVoted] = useState<Set<string>>(new Set());
  const [suggest, setSuggest] = useState(false);
  const published = db.articles.filter((a) => a.status === "Published");
  const cats = ["All", ...Array.from(new Set(published.map((a) => a.category)))];
  const list = published.filter(
    (a) =>
      (cat === "All" || a.category === cat) &&
      `${a.title} ${a.body} ${a.category}`.toLowerCase().includes(q.toLowerCase()),
  );
  const art = db.articles.find((a) => a.id === open);
  const mine = db.articles.filter((a) => a.author === s.me.name && a.status !== "Published");
  return (
    <>
      <PageHeader
        eyebrow="Self-service center"
        title="Knowledge base"
        desc="Find troubleshooting guides and how-to articles before raising a ticket."
        actions={
          role === "support" && (
            <button className="btn btn--primary" onClick={() => setSuggest(true)}>
              <Plus size={15} /> Suggest article
            </button>
          )
        }
      />
      <div className="kb-search">
        <Search size={18} />
        <input
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Search for an issue, application or error message…"
          aria-label="Search knowledge base"
        />
        {q && (
          <button className="btn btn--ghost btn--sm" onClick={() => setQ("")}>
            Clear
          </button>
        )}
      </div>
      <div className="chips">
        {cats.map((c) => (
          <button key={c} className={cx(cat === c && "on")} onClick={() => setCat(c)}>
            {c}
          </button>
        ))}
      </div>
      {role === "support" && mine.length > 0 && (
        <Panel title="Your suggested articles" desc="Awaiting review by the IT Group Manager.">
          {mine.map((a) => (
            <div key={a.id} className="line-item">
              <BookOpen size={15} />
              <span>{a.title}</span>
              <Badge>{a.status}</Badge>
            </div>
          ))}
        </Panel>
      )}
      {list.length === 0 ? (
        <Panel>
          <Empty
            title="No articles match your search"
            text="Try different keywords or create a ticket."
          />
          {role === "employee" && (
            <div className="center">
              <button className="btn btn--primary" onClick={() => go("create")}>
                Create a ticket
              </button>
            </div>
          )}
        </Panel>
      ) : (
        <div className="article-grid">
          {list.map((a) => (
            <button
              key={a.id}
              className="article-card"
              onClick={() => {
                setOpen(a.id);
                s.viewArticle(a.id);
              }}
            >
              <Badge tone="neutral">{a.category}</Badge>
              <b>{a.title}</b>
              <p>{a.body.split("\n")[0].slice(0, 90)}…</p>
              <small>
                <Eye size={12} /> {a.views.toLocaleString()} views · <ThumbsUp size={12} />{" "}
                {a.helpful}
              </small>
            </button>
          ))}
        </div>
      )}
      {art && (
        <Modal
          title={art.title}
          subtitle={`${art.category} · Updated ${fmtDate(art.updated)} by ${art.author}`}
          size="lg"
          onClose={() => setOpen(null)}
          footer={
            <>
              <button
                className="btn btn--secondary"
                disabled={voted.has(art.id)}
                onClick={() => {
                  s.voteArticle(art.id);
                  setVoted(new Set(voted).add(art.id));
                  toast("Thanks for your feedback.");
                }}
              >
                <ThumbsUp size={15} /> {voted.has(art.id) ? "Marked helpful" : "This was helpful"}
              </button>
              {role === "employee" && (
                <button
                  className="btn btn--primary"
                  onClick={() => {
                    setOpen(null);
                    go("create");
                  }}
                >
                  Still need help? Create ticket
                </button>
              )}
            </>
          }
        >
          <ol className="steps-list">
            {art.body.split("\n").map((l, i) => (
              <li key={i}>{l.replace(/^\d+\.\s*/, "")}</li>
            ))}
          </ol>
        </Modal>
      )}
      {suggest && (
        <FormModal
          title="Suggest knowledge article"
          subtitle="Turn a resolved case into reusable guidance. The IT Group Manager reviews it before publishing."
          size="lg"
          fields={[
            { name: "title", label: "Article title", required: true, minLength: 8 },
            {
              name: "category",
              label: "Category",
              type: "select",
              options: db.categories.map((c) => c.name),
              required: true,
            },
            {
              name: "body",
              label: "Steps / solution (one step per line)",
              type: "textarea",
              rows: 6,
              required: true,
              minLength: 20,
            },
          ]}
          submitLabel="Submit for review"
          onSubmit={(v) => {
            s.addArticle(v);
            toast("Article submitted for review.");
          }}
          onClose={() => setSuggest(false)}
        />
      )}
    </>
  );
}

export function ProfilePage() {
  const s = useStore();
  const { db, role, me, updateProfile, toast } = s;
  if (!role) return null;
  const p = db.profiles[role];
  const mineAudit = db.audit.filter((a) => a.user === p.name).slice(0, 5);
  const mineTickets = db.tickets.filter((t) => canSee(role, t));
  const infoFields: Field[] = [
    { name: "name", label: "Full name", required: true },
    { name: "title", label: "Job title", required: true },
    { name: "email", label: "Work email", type: "email", required: true },
    { name: "phone", label: "Phone", type: "tel", required: true, minLength: 7 },
  ];
  const info = useForm(infoFields, p);
  const pwFields: Field[] = [
    { name: "current", label: "Current password", type: "password", required: true },
    {
      name: "next",
      label: "New password",
      type: "password",
      required: true,
      minLength: db.settings.passwordMinLength,
      help: `At least ${db.settings.passwordMinLength} characters.`,
      validate: (v, a) =>
        v === a.current ? "New password must differ from the current one." : undefined,
    },
    {
      name: "confirm",
      label: "Confirm new password",
      type: "password",
      required: true,
      validate: (v, a) => (v !== a.next ? "Passwords do not match." : undefined),
    },
  ];
  const pw = useForm(pwFields);
  const pref = (k: string, v: boolean) => {
    updateProfile(role, { prefs: { ...p.prefs, [k]: v } });
    toast("Preference saved.");
  };
  return (
    <>
      <PageHeader
        eyebrow="Account"
        title="My profile"
        desc="Manage your personal details, password and notification preferences."
      />
      <div className="profile-layout">
        <Panel>
          <div className="profile-card">
            <Avatar name={p.name} size={72} />
            <h2>{p.name}</h2>
            <p>{p.title}</p>
            <Badge tone="active">
              {role === "employee"
                ? "Employee"
                : role === "pm"
                  ? "People Manager"
                  : role === "itg"
                    ? "IT Group Manager"
                    : "IT Support"}
            </Badge>
            <dl className="kv">
              <div>
                <dt>Department</dt>
                <dd>{p.department}</dd>
              </div>
              <div>
                <dt>Email</dt>
                <dd>{p.email}</dd>
              </div>
              <div>
                <dt>Phone</dt>
                <dd>{p.phone}</dd>
              </div>
              <div>
                <dt>Tickets in scope</dt>
                <dd>{mineTickets.length}</dd>
              </div>
            </dl>
          </div>
        </Panel>
        <div className="stack">
          <Panel title="Personal information">
            <FormFields fields={infoFields} form={info} />
            <div className="form-actions">
              <button
                className="btn btn--primary"
                onClick={() => {
                  if (info.validate()) {
                    updateProfile(role, {
                      name: info.values.name,
                      title: info.values.title,
                      email: info.values.email,
                      phone: info.values.phone,
                    });
                    toast("Profile updated.");
                  }
                }}
              >
                Save changes
              </button>
            </div>
          </Panel>
          <Panel title="Change password">
            <FormFields fields={pwFields} form={pw} />
            <div className="form-actions">
              <button
                className="btn btn--primary"
                onClick={() => {
                  if (pw.validate()) {
                    toast("Password changed successfully.");
                    pw.setValues({ current: "", next: "", confirm: "" });
                  }
                }}
              >
                Update password
              </button>
            </div>
          </Panel>
          <Panel title="Notification preferences">
            <div className="pref-list">
              <Toggle
                checked={!!p.prefs.inApp}
                onChange={(v) => pref("inApp", v)}
                label="In-system notifications for ticket activity"
              />
              <Toggle
                checked={!!p.prefs.email}
                onChange={(v) => pref("email", v)}
                label="Email notifications for approvals and assignments"
              />
              <Toggle
                checked={!!p.prefs.digest}
                onChange={(v) => pref("digest", v)}
                label="Daily summary digest"
              />
            </div>
          </Panel>
          <Panel title="Recent account activity">
            {mineAudit.length === 0 ? (
              <p className="muted">No recent activity recorded.</p>
            ) : (
              mineAudit.map((a) => (
                <div key={a.id} className="line-item">
                  <span>
                    {a.action}
                    <small>{a.record}</small>
                  </span>
                  <small>{fmtDT(a.time)}</small>
                </div>
              ))
            )}
          </Panel>
        </div>
      </div>
    </>
  );
}

export { StatCard, StatGrid };
