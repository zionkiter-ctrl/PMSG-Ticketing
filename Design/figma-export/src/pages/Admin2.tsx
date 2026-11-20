import { useMemo, useState } from "react";
import { Archive, BookOpen, Bell, CheckCircle2, Database, Download, Eye, Pencil, Plus, Power, RotateCcw, Save, Send, ShieldCheck, Trash2, Users, Wrench } from "lucide-react";
import { useStore, type ListKey } from "../store";
import { ActionMenu, Avatar, Badge, BarChart, Col, Confirm, DataTable, Donut, Empty, Field, FormFields, FormModal, HBars, LineChart, Modal, PageHeader, Panel, ReportTable, StatCard, StatGrid, Tabs, Toggle, useForm } from "../ui";
import { PRIORITIES } from "./Tickets";
import { ago, download, fmtDT, fmtDate, isActive, pad, slaInfo, toCSV } from "../lib";
import { DEPT_NAMES, MODULES, PERMS, MONTHLY, SKILLS } from "../seed";
import type { Role, Ticket } from "../types";

/* ---------- generic master-data CRUD page ---------- */
type CrudProps<T extends { id: string; status: string }> = {
  eyebrow?: string;
  title: string;
  desc: string;
  noun: string;
  listKey: ListKey;
  rows: T[];
  cols: Col<T>[];
  fields: Field[];
  prefix: string;
  toItem: (v: Record<string, any>, id: string, old?: T) => T;
  toForm?: (r: T) => Record<string, any>;
  stats?: React.ReactNode;
  filters?: any[];
  guardDelete?: (r: T) => string | undefined;
  search: (r: T) => string;
  statusField?: boolean;
};

function Crud<T extends { id: string; status: string }>(p: CrudProps<T>) {
  const s = useStore();
  const [edit, setEdit] = useState<T | "new" | null>(null);
  const [del, setDel] = useState<T | null>(null);
  const cols: Col<T>[] = [
    ...p.cols,
    { key: "actions", label: "Actions", render: (r) => (
      <div onClick={(e) => e.stopPropagation()}><ActionMenu items={[
        { label: "Edit", icon: Pencil, onClick: () => setEdit(r) },
        { label: r.status === "Inactive" ? "Activate" : "Deactivate", icon: Power, onClick: () => { s.upsert(p.listKey, { ...r, status: r.status === "Inactive" ? "Active" : "Inactive" }, p.noun); s.toast(`${p.noun} ${r.status === "Inactive" ? "activated" : "deactivated"}.`); } },
        { label: "Delete", icon: Trash2, danger: true, onClick: () => { const m = p.guardDelete?.(r); if (m) s.toast(m, "error"); else setDel(r); } },
      ]} /></div>
    ) },
  ];
  return (
    <>
      <PageHeader eyebrow={p.eyebrow} title={p.title} desc={p.desc} actions={<button className="btn btn--primary" onClick={() => setEdit("new")}><Plus size={16} /> Add {p.noun.toLowerCase()}</button>} />
      {p.stats}
      <DataTable rows={p.rows} cols={cols} exportName={p.title.toLowerCase().replace(/\W+/g, "-")} searchText={p.search} filters={[{ key: "st", label: "Status", options: ["All", "Active", "Inactive"], match: (r: T, v: string) => r.status === v }, ...(p.filters || [])]} onRowClick={(r) => setEdit(r)} />
      {edit && (
        <FormModal
          title={edit === "new" ? `Add ${p.noun.toLowerCase()}` : `Edit ${p.noun.toLowerCase()}`}
          size="lg"
          fields={p.fields.map((f) => ({ ...f, validate: f.validate ? (v: any, a: any) => f.validate!(v, { ...a, __id: edit === "new" ? "" : edit.id }) : undefined }))}
          initial={edit === "new" ? { status: "Active" } : p.toForm ? p.toForm(edit) : (edit as any)}
          submitLabel={edit === "new" ? `Add ${p.noun.toLowerCase()}` : "Save changes"}
          onSubmit={(v) => {
            const id = edit === "new" ? `${p.prefix}-${pad(p.rows.length + 1 + Math.floor(Math.random() * 50), 3)}` : edit.id;
            s.upsert(p.listKey, p.toItem(v, id, edit === "new" ? undefined : edit), p.noun);
            s.toast(`${p.noun} ${edit === "new" ? "added" : "updated"} successfully.`);
          }}
          onClose={() => setEdit(null)}
        />
      )}
      {del && <Confirm danger title={`Delete ${p.noun.toLowerCase()}?`} message={`"${(del as any).name || (del as any).title || del.id}" will be permanently removed. This action is recorded in the audit log.`} confirmLabel="Delete" onConfirm={() => { s.remove(p.listKey, del.id, p.noun); s.toast(`${p.noun} deleted.`); setDel(null); }} onClose={() => setDel(null)} />}
    </>
  );
}

const statusBadge = (r: { status: string }) => <Badge tone={r.status === "Active" || r.status === "Published" ? "approved" : "closed"}>{r.status}</Badge>;
const personCols = (extra: Col<any>[] = []): Col<any>[] => [
  { key: "name", label: "Name", sort: (r) => r.name, text: (r) => r.name, render: (r) => <span className="person"><Avatar name={r.name} size={30} /><span className="cell-main">{r.name}<small>{r.email}</small></span></span> },
  { key: "title", label: "Job title", sort: (r) => r.title, render: (r) => r.title },
  { key: "dept", label: "Department", sort: (r) => r.department, render: (r) => r.department },
  ...extra,
  { key: "status", label: "Status", sort: (r) => r.status, text: (r) => r.status, render: statusBadge },
];
const personFields = (s: ReturnType<typeof useStore>, all: { id: string; email: string }[]): Field[] => [
  { name: "name", label: "Full name", required: true, minLength: 3 },
  { name: "email", label: "Email address", type: "email", required: true, validate: (v, a) => (all.some((x) => x.email.toLowerCase() === String(v).toLowerCase() && x.id !== a.__id) ? "This email address is already in use." : undefined) },
  { name: "phone", label: "Phone number", type: "tel", required: true },
  { name: "title", label: "Job title", required: true },
  { name: "department", label: "Department", type: "select", options: s.db.departments.map((d) => d.name), required: true },
  { name: "status", label: "Status", type: "select", options: ["Active", "Inactive"], required: true },
];
const tickets = (s: ReturnType<typeof useStore>) => s.db.tickets.filter((t) => t.status !== "Draft");

export function EmployeesPage() {
  const s = useStore();
  const all = [...s.db.employees, ...s.db.pms, ...s.db.techs];
  const rows = s.db.employees;
  return <Crud eyebrow="User management" title="Employees" desc="Manage employee accounts that can submit tickets." noun="Employee" listKey="employees" prefix="EMP" rows={rows} cols={personCols([{ key: "tix", label: "Tickets", sort: (r) => tickets(s).filter((t) => t.employee === r.name).length, text: (r) => String(tickets(s).filter((t) => t.employee === r.name).length), render: (r) => tickets(s).filter((t) => t.employee === r.name).length }])} fields={personFields(s, all)} search={(r) => `${r.name} ${r.email} ${r.department} ${r.title}`} toItem={(v, id, old) => ({ ...(old || { joined: new Date().toISOString() }), id, name: v.name, email: v.email, phone: v.phone, title: v.title, department: v.department, status: v.status })} filters={[{ key: "dp", label: "Department", options: ["All", ...DEPT_NAMES], match: (r: any, v: string) => r.department === v }]} guardDelete={(r) => (tickets(s).some((t) => t.employee === r.name && isActive(t)) ? "This employee has active tickets. Deactivate the account instead." : undefined)} stats={<StatGrid cols={3}><StatCard label="Employees" value={rows.length} icon={Users} /><StatCard label="Active" value={rows.filter((r) => r.status === "Active").length} icon={CheckCircle2} tone="green" /><StatCard label="Inactive" value={rows.filter((r) => r.status === "Inactive").length} icon={Power} tone="amber" /></StatGrid>} />;
}

export function PMsPage() {
  const s = useStore();
  const all = [...s.db.employees, ...s.db.pms, ...s.db.techs];
  const rows = s.db.pms;
  return <Crud eyebrow="User management" title="People managers" desc="Each People Manager approves requests for their assigned department." noun="People manager" listKey="pms" prefix="PM" rows={rows} cols={personCols([{ key: "ap", label: "Pending approvals", sort: (r) => tickets(s).filter((t) => t.pm === r.name && t.status === "Pending Approval").length, text: (r) => String(tickets(s).filter((t) => t.pm === r.name && t.status === "Pending Approval").length), render: (r) => tickets(s).filter((t) => t.pm === r.name && t.status === "Pending Approval").length }])} fields={personFields(s, all).map((f) => (f.name === "department" ? { ...f, validate: (v: any, a: any) => (s.db.pms.some((x) => x.department === v && x.id !== a.__id && x.status === "Active" && a.status === "Active") ? "This department already has an active People Manager." : undefined) } : f))} search={(r) => `${r.name} ${r.email} ${r.department}`} toItem={(v, id, old) => ({ ...(old || { joined: new Date().toISOString() }), id, name: v.name, email: v.email, phone: v.phone, title: v.title, department: v.department, status: v.status })} guardDelete={(r) => (tickets(s).some((t) => t.pm === r.name && t.status === "Pending Approval") ? "Reassign this manager's pending approvals before deleting." : undefined)} stats={<StatGrid cols={3}><StatCard label="People managers" value={rows.length} icon={Users} /><StatCard label="Departments covered" value={new Set(rows.filter((r) => r.status === "Active").map((r) => r.department)).size} icon={ShieldCheck} tone="green" /><StatCard label="Awaiting approvals" value={tickets(s).filter((t) => t.status === "Pending Approval").length} icon={Bell} tone="amber" /></StatGrid>} />;
}

export function TechsPage() {
  const s = useStore();
  const all = [...s.db.employees, ...s.db.pms, ...s.db.techs];
  const rows = s.db.techs;
  const load = (n: string) => s.db.tickets.filter((t) => t.technician === n && isActive(t)).length;
  return <Crud eyebrow="User management" title="IT support team" desc="Manage technicians, skills, categories and availability." noun="Technician" listKey="techs" prefix="TECH" rows={rows} cols={personCols([
    { key: "skills", label: "Skills", text: (r) => r.skills.join(", "), render: (r) => <span className="chips-inline">{r.skills.map((x: string) => <i key={x}>{x}</i>)}</span> },
    { key: "av", label: "Availability", sort: (r) => r.availability, render: (r) => <Badge tone={r.availability === "Available" ? "approved" : r.availability === "Busy" ? "pending" : "closed"}>{r.availability}</Badge> },
    { key: "load", label: "Active tickets", sort: (r) => load(r.name), text: (r) => String(load(r.name)), render: (r) => load(r.name) },
  ])} fields={[...personFields(s, all).slice(0, 5), { name: "skills", label: "Skills", type: "chips", options: SKILLS, required: true }, { name: "categories", label: "Assigned categories", type: "chips", options: s.db.categories.map((c) => c.name), required: true }, { name: "availability", label: "Availability", type: "select", options: ["Available", "Busy", "Away"], required: true }, personFields(s, all)[5]]} search={(r: any) => `${r.name} ${r.email} ${r.skills.join(" ")}`} toItem={(v, id, old) => ({ ...(old || { joined: new Date().toISOString() }), id, name: v.name, email: v.email, phone: v.phone, title: v.title, department: v.department || "Information Technology", status: v.status, skills: v.skills, categories: v.categories, availability: v.availability } as any)} toForm={(r: any) => r} guardDelete={(r: any) => (load(r.name) ? `${r.name} has ${load(r.name)} active ticket(s). Reassign them first.` : undefined)} stats={<StatGrid cols={4}><StatCard label="Technicians" value={rows.length} icon={Wrench} /><StatCard label="Available" value={rows.filter((r) => r.availability === "Available").length} icon={CheckCircle2} tone="green" /><StatCard label="Busy" value={rows.filter((r) => r.availability === "Busy").length} icon={Bell} tone="amber" /><StatCard label="Away" value={rows.filter((r) => r.availability === "Away").length} icon={Power} tone="violet" /></StatGrid>} />;
}

export function DepartmentsPage() {
  const s = useStore();
  const rows = s.db.departments;
  return <Crud eyebrow="User management" title="Departments" desc="Departments determine People Manager approval scope." noun="Department" listKey="departments" prefix="DEP" rows={rows} cols={[
    { key: "code", label: "Code", sort: (r) => r.code, render: (r) => <b className="mono">{r.code}</b> },
    { key: "name", label: "Department", sort: (r) => r.name, render: (r) => r.name },
    { key: "head", label: "Department head", sort: (r) => r.head, render: (r) => r.head },
    { key: "pm", label: "People manager", sort: (r) => r.pm, render: (r) => r.pm },
    { key: "loc", label: "Location", sort: (r) => r.location, render: (r) => r.location },
    { key: "emp", label: "Employees", sort: (r) => s.db.employees.filter((e) => e.department === r.name).length, text: (r) => String(s.db.employees.filter((e) => e.department === r.name).length), render: (r) => s.db.employees.filter((e) => e.department === r.name).length },
    { key: "status", label: "Status", sort: (r) => r.status, render: statusBadge },
  ]} fields={[
    { name: "name", label: "Department name", required: true, validate: (v, a) => (s.db.departments.some((d) => d.name.toLowerCase() === String(v).toLowerCase() && d.id !== a.__id) ? "A department with this name exists." : undefined) },
    { name: "code", label: "Code", required: true, minLength: 2, validate: (v, a) => (s.db.departments.some((d) => d.code.toLowerCase() === String(v).toLowerCase() && d.id !== a.__id) ? "Code already in use." : undefined) },
    { name: "head", label: "Department head", required: true },
    { name: "pm", label: "People manager", type: "select", options: s.db.pms.map((p) => p.name), required: true },
    { name: "location", label: "Location", required: true },
    { name: "status", label: "Status", type: "select", options: ["Active", "Inactive"], required: true },
  ]} search={(r) => `${r.name} ${r.code} ${r.head} ${r.pm}`} toItem={(v, id) => ({ id, name: v.name, code: String(v.code).toUpperCase(), head: v.head, pm: v.pm, location: v.location, status: v.status })} guardDelete={(r) => (s.db.employees.some((e) => e.department === r.name) ? "Move or remove this department's employees first." : undefined)} stats={<StatGrid cols={3}><StatCard label="Departments" value={rows.length} icon={Database} /><StatCard label="Active" value={rows.filter((r) => r.status === "Active").length} icon={CheckCircle2} tone="green" /><StatCard label="Total employees" value={s.db.employees.length} icon={Users} tone="violet" /></StatGrid>} />;
}

/* ---------- roles & permissions ---------- */
const ROLES: { id: Role; label: string }[] = [{ id: "employee", label: "Employee" }, { id: "pm", label: "People Manager" }, { id: "itg", label: "IT Group Manager" }, { id: "support", label: "IT Support Team" }];
export function RolesPage() {
  const s = useStore();
  const [role, setRole] = useState<Role>("employee");
  const [draft, setDraft] = useState(() => JSON.parse(JSON.stringify(s.db.permissions)));
  const changes = useMemo(() => { let n = 0; ROLES.forEach((r) => MODULES.forEach((m) => PERMS.forEach((p) => { if (draft[r.id][m][p] !== s.db.permissions[r.id][m][p]) n++; }))); return n; }, [draft, s.db.permissions]);
  const [confirm, setConfirm] = useState(false);
  const counts: Record<Role, number> = { employee: s.db.employees.length, pm: s.db.pms.length, itg: 1, support: s.db.techs.length };
  return (
    <>
      <PageHeader eyebrow="User management" title="Roles & permissions" desc="Review and adjust what each portal role can do. Changes are audited." actions={<><button className="btn btn--ghost" disabled={!changes} onClick={() => setDraft(JSON.parse(JSON.stringify(s.db.permissions)))}><RotateCcw size={16} /> Discard</button><button className="btn btn--primary" disabled={!changes} onClick={() => setConfirm(true)}><Save size={16} /> Save {changes ? `${changes} change${changes > 1 ? "s" : ""}` : "changes"}</button></>} />
      <StatGrid>{ROLES.map((r) => <StatCard key={r.id} label={r.label} value={counts[r.id]} detail="Users" icon={ShieldCheck} tone={["blue", "violet", "green", "cyan"][ROLES.indexOf(r)]} onClick={() => setRole(r.id)} />)}</StatGrid>
      <Panel flush>
        <Tabs active={role} onChange={(v) => setRole(v as Role)} tabs={ROLES.map((r) => ({ id: r.id, label: r.label }))} />
        <div className="table-scroll"><table className="plain-table perm-table"><thead><tr><th>Module</th>{PERMS.map((p) => <th key={p} className="cap">{p}</th>)}</tr></thead><tbody>
          {MODULES.map((m) => (
            <tr key={m}><td><b>{m}</b></td>{PERMS.map((p) => {
              const changed = draft[role][m][p] !== s.db.permissions[role][m][p];
              return <td key={p} className={changed ? "perm--changed" : ""}><input type="checkbox" checked={draft[role][m][p]} aria-label={`${m} ${p}`} disabled={role === "itg" && m === "System Settings" && p === "manage"} onChange={(e) => setDraft({ ...draft, [role]: { ...draft[role], [m]: { ...draft[role][m], [p]: e.target.checked } } })} /></td>;
            })}</tr>
          ))}
        </tbody></table></div>
      </Panel>
      {confirm && <Confirm title="Save permission changes?" message={`${changes} permission change(s) will apply immediately to the affected roles and will be written to the audit log.`} confirmLabel="Save changes" onConfirm={() => { s.setPermissions(draft, changes); s.toast("Permissions updated."); setConfirm(false); }} onClose={() => setConfirm(false)} />}
    </>
  );
}

/* ---------- service catalog / categories ---------- */
export function CatalogPage() {
  const s = useStore();
  const rows = s.db.services;
  return <Crud eyebrow="Service management" title="Service catalog" desc="Services employees can request, with SLA targets and approval requirements." noun="Service" listKey="services" prefix="SVC" rows={rows} cols={[
    { key: "name", label: "Service", sort: (r) => r.name, render: (r) => <span className="cell-main">{r.name}<small className="clamp">{r.description}</small></span>, text: (r) => r.name },
    { key: "cat", label: "Category", sort: (r) => r.category, render: (r) => r.category },
    { key: "sla", label: "SLA", sort: (r) => r.sla, render: (r) => r.sla },
    { key: "ap", label: "Approval", sort: (r) => r.approval, render: (r) => <Badge tone={r.approval === "Required" ? "pending" : "closed"}>{r.approval}</Badge> },
    { key: "status", label: "Status", sort: (r) => r.status, render: statusBadge },
  ]} fields={[
    { name: "name", label: "Service name", required: true, validate: (v, a) => (s.db.services.some((x) => x.name.toLowerCase() === String(v).toLowerCase() && x.id !== a.__id) ? "Service already exists." : undefined) },
    { name: "category", label: "Category", type: "select", options: s.db.categories.map((c) => c.name), required: true },
    { name: "description", label: "Description", type: "textarea", required: true, minLength: 10, full: true },
    { name: "sla", label: "SLA target", required: true, placeholder: "e.g. 1 business day" },
    { name: "approval", label: "Approval", type: "select", options: ["Required", "Not required"], required: true },
    { name: "status", label: "Status", type: "select", options: ["Active", "Inactive"], required: true },
  ]} search={(r) => `${r.name} ${r.category} ${r.description}`} toItem={(v, id) => ({ id, name: v.name, category: v.category, description: v.description, sla: v.sla, approval: v.approval, status: v.status })} filters={[{ key: "ap", label: "Approval", options: ["All", "Required", "Not required"], match: (r: any, v: string) => r.approval === v }]} stats={<StatGrid cols={3}><StatCard label="Services" value={rows.length} icon={Database} /><StatCard label="Require approval" value={rows.filter((r) => r.approval === "Required").length} icon={ShieldCheck} tone="amber" /><StatCard label="Active" value={rows.filter((r) => r.status === "Active").length} icon={CheckCircle2} tone="green" /></StatGrid>} />;
}

export function CategoriesPage() {
  const s = useStore();
  const rows = s.db.categories;
  return <Crud eyebrow="Service management" title="Ticket categories" desc="Categories and subcategories used when classifying tickets." noun="Category" listKey="categories" prefix="CAT" rows={rows} cols={[
    { key: "name", label: "Category", sort: (r) => r.name, render: (r) => <b>{r.name}</b> },
    { key: "sub", label: "Subcategories", text: (r) => r.subcategories.join(", "), render: (r) => <span className="chips-inline">{r.subcategories.map((x) => <i key={x}>{x}</i>)}</span> },
    { key: "n", label: "Tickets", sort: (r) => tickets(s).filter((t) => t.category === r.name).length, text: (r) => String(tickets(s).filter((t) => t.category === r.name).length), render: (r) => tickets(s).filter((t) => t.category === r.name).length },
    { key: "status", label: "Status", sort: (r) => r.status, render: statusBadge },
  ]} fields={[
    { name: "name", label: "Category name", required: true, validate: (v, a) => (s.db.categories.some((x) => x.name.toLowerCase() === String(v).toLowerCase() && x.id !== a.__id) ? "Category already exists." : undefined) },
    { name: "status", label: "Status", type: "select", options: ["Active", "Inactive"], required: true },
    { name: "subs", label: "Subcategories (one per line)", type: "textarea", required: true, rows: 5, full: true },
  ]} toForm={(r) => ({ ...r, subs: r.subcategories.join("\n") })} search={(r) => `${r.name} ${r.subcategories.join(" ")}`} toItem={(v, id) => ({ id, name: v.name, status: v.status, subcategories: String(v.subs).split("\n").map((x) => x.trim()).filter(Boolean) })} guardDelete={(r) => (tickets(s).some((t) => t.category === r.name) ? "Tickets use this category. Deactivate it instead." : undefined)} stats={<StatGrid cols={3}><StatCard label="Categories" value={rows.length} icon={Database} /><StatCard label="Subcategories" value={rows.reduce((a, c) => a + c.subcategories.length, 0)} icon={BookOpen} tone="violet" /><StatCard label="Active" value={rows.filter((r) => r.status === "Active").length} icon={CheckCircle2} tone="green" /></StatGrid>} />;
}

/* ---------- priority / impact ---------- */
export function PriorityPage() {
  const s = useStore();
  const lv = ["High", "Medium", "Low"];
  const [matrix, setMatrix] = useState<Record<string, string>>({ ...s.db.settings.impactMatrix });
  const [notes, setNotes] = useState<Record<string, string>>({ ...s.db.settings.priorityNotes });
  const [def, setDef] = useState<string>(s.db.settings.defaultPriority);
  const [allow, setAllow] = useState<boolean>(s.db.settings.allowEmployeePriority);
  const dirty = JSON.stringify(matrix) !== JSON.stringify(s.db.settings.impactMatrix) || JSON.stringify(notes) !== JSON.stringify(s.db.settings.priorityNotes) || def !== s.db.settings.defaultPriority || allow !== s.db.settings.allowEmployeePriority;
  return (
    <>
      <PageHeader eyebrow="Service management" title="Priority & impact settings" desc="Priority is derived from impact and urgency when employees submit tickets." actions={<button className="btn btn--primary" disabled={!dirty} onClick={() => { if (notes && Object.values(notes).some((n) => n.trim().length < 5)) return s.toast("Each priority needs a description.", "error"); s.updateSettings({ impactMatrix: matrix, priorityNotes: notes, defaultPriority: def, allowEmployeePriority: allow }, "Priority & impact"); s.toast("Priority settings saved."); }}><Save size={16} /> Save settings</button>} />
      <div className="grid-2">
        <Panel title="Impact × urgency matrix" desc="Choose the resulting priority for each combination.">
          <table className="plain-table matrix"><thead><tr><th>Impact ↓ / Urgency →</th>{lv.map((u) => <th key={u}>{u}</th>)}</tr></thead><tbody>
            {lv.map((i) => <tr key={i}><td><b>{i}</b></td>{lv.map((u) => <td key={u}><select className="select-inline" value={matrix[`${i}-${u}`]} onChange={(e) => setMatrix({ ...matrix, [`${i}-${u}`]: e.target.value })} aria-label={`Impact ${i} urgency ${u}`}>{PRIORITIES.map((p) => <option key={p}>{p}</option>)}</select></td>)}</tr>)}
          </tbody></table>
        </Panel>
        <Panel title="Defaults">
          <label className="field"><span>Default priority</span><select className="input" value={def} onChange={(e) => setDef(e.target.value)}>{PRIORITIES.map((p) => <option key={p}>{p}</option>)}</select></label>
          <Toggle checked={allow} onChange={setAllow} label="Let employees see the suggested priority on the ticket form" />
        </Panel>
      </div>
      <Panel title="Priority definitions">
        <div className="pri-grid">{PRIORITIES.map((p) => <div key={p}><Badge>{p}</Badge><textarea className="input" rows={3} value={notes[p]} onChange={(e) => setNotes({ ...notes, [p]: e.target.value })} aria-label={`${p} definition`} /></div>)}</div>
      </Panel>
    </>
  );
}

/* ---------- SLA policies ---------- */
export function SlaPoliciesPage() {
  const s = useStore();
  const rows = s.db.sla;
  return <Crud eyebrow="Service management" title="SLA policies" desc="First-response and resolution targets by priority and category." noun="SLA policy" listKey="sla" prefix="SLA" rows={rows} cols={[
    { key: "name", label: "Policy", sort: (r) => r.name, render: (r) => <b>{r.name}</b> },
    { key: "pri", label: "Priority", sort: (r) => PRIORITIES.indexOf(r.priority), text: (r) => r.priority, render: (r) => <Badge>{r.priority}</Badge> },
    { key: "cat", label: "Category", sort: (r) => r.category, render: (r) => r.category },
    { key: "fr", label: "First response", sort: (r) => r.firstResponse, text: (r) => `${r.firstResponse} min`, render: (r) => `${r.firstResponse} min` },
    { key: "res", label: "Resolution", sort: (r) => r.resolution, text: (r) => `${r.resolution} h`, render: (r) => `${r.resolution} h` },
    { key: "status", label: "Status", sort: (r) => r.status, render: statusBadge },
  ]} fields={[
    { name: "name", label: "Policy name", required: true },
    { name: "priority", label: "Priority", type: "select", options: PRIORITIES, required: true },
    { name: "category", label: "Category", type: "select", options: ["All categories", ...s.db.categories.map((c) => c.name)], required: true },
    { name: "status", label: "Status", type: "select", options: ["Active", "Inactive"], required: true },
    { name: "firstResponse", label: "First response (minutes)", type: "number", min: 1, required: true },
    { name: "resolution", label: "Resolution (hours)", type: "number", min: 1, required: true, validate: (v, a) => (Number(v) * 60 <= Number(a.firstResponse) ? "Resolution target must be longer than first response." : undefined) },
  ]} search={(r) => `${r.name} ${r.priority} ${r.category}`} toItem={(v, id) => ({ id, name: v.name, priority: v.priority, category: v.category, status: v.status, firstResponse: Number(v.firstResponse), resolution: Number(v.resolution) })} filters={[{ key: "pri", label: "Priority", options: ["All", ...PRIORITIES], match: (r: any, v: string) => r.priority === v }]} stats={<StatGrid cols={3}><StatCard label="Policies" value={rows.length} icon={ShieldCheck} /><StatCard label="Active" value={rows.filter((r) => r.status === "Active").length} icon={CheckCircle2} tone="green" /><StatCard label="Critical resolution target" value={`${rows.find((r) => r.priority === "Critical")?.resolution ?? "—"} h`} icon={Bell} tone="red" /></StatGrid>} />;
}

/* ---------- knowledge base admin ---------- */
export function KbAdmin() {
  const s = useStore();
  const [tab, setTab] = useState("All");
  const [edit, setEdit] = useState<any>(null);
  const [view, setView] = useState<any>(null);
  const [del, setDel] = useState<any>(null);
  const all = s.db.articles;
  const rows = tab === "All" ? all : all.filter((a) => a.status === tab);
  const cats = s.db.categories.map((c) => c.name).concat("Other IT Concerns");
  const setSt = (a: any, status: string) => { s.upsert("articles", { ...a, status, updated: new Date().toISOString() }, "Knowledge article"); s.toast(`"${a.title}" is now ${status.toLowerCase()}.`); };
  const cols: Col<any>[] = [
    { key: "title", label: "Article", sort: (a) => a.title, text: (a) => a.title, render: (a) => <span className="cell-main">{a.title}<small>{a.category} · by {a.author}</small></span> },
    { key: "status", label: "Status", sort: (a) => a.status, render: (a) => <Badge tone={a.status === "Published" ? "approved" : a.status === "Draft" ? "closed" : "pending"}>{a.status}</Badge> },
    { key: "views", label: "Views", sort: (a) => a.views, render: (a) => a.views },
    { key: "helpful", label: "Helpful", sort: (a) => a.helpful, render: (a) => a.helpful },
    { key: "upd", label: "Updated", sort: (a) => a.updated, text: (a) => fmtDate(a.updated), render: (a) => fmtDate(a.updated) },
    { key: "actions", label: "Actions", render: (a) => <div onClick={(e) => e.stopPropagation()}><ActionMenu items={[
      { label: "Preview", icon: Eye, onClick: () => setView(a) },
      { label: "Edit", icon: Pencil, onClick: () => setEdit(a) },
      { label: "Approve & publish", icon: CheckCircle2, hidden: a.status === "Published", onClick: () => setSt(a, "Published") },
      { label: "Unpublish", icon: Archive, hidden: a.status !== "Published", onClick: () => setSt(a, "Draft") },
      { label: "Delete", icon: Trash2, danger: true, onClick: () => setDel(a) },
    ]} /></div> },
  ];
  return (
    <>
      <PageHeader eyebrow="Knowledge" title="Knowledge base management" desc="Create, review, approve and publish self-service articles." actions={<button className="btn btn--primary" onClick={() => setEdit("new")}><Plus size={16} /> New article</button>} />
      <StatGrid cols={4}><StatCard label="Articles" value={all.length} icon={BookOpen} /><StatCard label="Published" value={all.filter((a) => a.status === "Published").length} icon={CheckCircle2} tone="green" /><StatCard label="Pending review" value={all.filter((a) => a.status === "Pending Review").length} icon={Bell} tone="amber" /><StatCard label="Total views" value={all.reduce((x, a) => x + a.views, 0)} icon={Eye} tone="violet" /></StatGrid>
      <Tabs active={tab} onChange={setTab} tabs={["All", "Published", "Pending Review", "Draft"].map((t) => ({ id: t, label: t, count: t === "All" ? all.length : all.filter((a) => a.status === t).length }))} />
      <DataTable rows={rows} cols={cols} exportName="knowledge-articles" searchText={(a) => `${a.title} ${a.category} ${a.author}`} onRowClick={(a) => setView(a)} filters={[{ key: "cat", label: "Category", options: ["All", ...cats], match: (a, v) => a.category === v }]} />
      {edit && <FormModal title={edit === "new" ? "New article" : "Edit article"} size="lg" fields={[{ name: "title", label: "Title", required: true, minLength: 8, full: true }, { name: "category", label: "Category", type: "select", options: cats, required: true }, { name: "status", label: "Status", type: "select", options: ["Published", "Draft", "Pending Review"], required: true }, { name: "body", label: "Content", type: "textarea", rows: 8, required: true, minLength: 20, full: true }]} initial={edit === "new" ? { status: "Draft", category: cats[0] } : edit} onSubmit={(v) => { const id = edit === "new" ? `KB-${pad(all.length + 1 + Math.floor(Math.random() * 40), 3)}` : edit.id; s.upsert("articles", { ...(edit === "new" ? { views: 0, helpful: 0, author: s.me.name } : edit), ...v, id, updated: new Date().toISOString() }, "Knowledge article"); s.toast("Article saved."); }} onClose={() => setEdit(null)} />}
      {view && <Modal title={view.title} subtitle={`${view.category} · ${view.status}`} onClose={() => setView(null)} size="lg"><p className="prewrap">{view.body}</p></Modal>}
      {del && <Confirm danger title="Delete article?" message={`"${del.title}" will be removed from the knowledge base.`} confirmLabel="Delete" onConfirm={() => { s.remove("articles", del.id, "Knowledge article"); s.toast("Article deleted."); setDel(null); }} onClose={() => setDel(null)} />}
    </>
  );
}

/* ---------- reports ---------- */
const hrs = (a?: string, b?: string) => (a && b ? (new Date(b).getTime() - new Date(a).getTime()) / 3600000 : 0);
const avg = (xs: number[]) => (xs.length ? xs.reduce((a, b) => a + b, 0) / xs.length : 0);
const pct = (n: number, d: number) => (d ? Math.round((n / d) * 100) : 0);
const uniq = <T,>(xs: T[]) => Array.from(new Set(xs));

export function ReportsPage() {
  const s = useStore();
  const [tab, setTab] = useState("summary");
  const [range, setRange] = useState("All time");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const days = { "Last 7 days": 7, "Last 30 days": 30, "Last 90 days": 90 } as Record<string, number>;
  const all = tickets(s).filter((t) => {
    const c = new Date(t.created).getTime();
    if (range === "Custom") return (!from || c >= new Date(from).getTime()) && (!to || c <= new Date(to).getTime() + 86400000);
    return range === "All time" || c >= Date.now() - days[range] * 86400000;
  });
  const by = (f: (t: Ticket) => string, labels?: string[]) => (labels || uniq(all.map(f))).map((k) => { const ts = all.filter((t) => f(t) === k); return [k, ts.length, ts.filter(isActive).length, ts.filter((t) => !isActive(t)).length, `${pct(ts.filter((t) => !isActive(t)).length, ts.length)}%`] as (string | number)[]; });
  const H = ["Group", "Total", "Active", "Resolved / closed", "Resolution rate"];
  const sla = all.filter((t) => t.slaDeadline);
  const rowsFor: Record<string, (string | number)[][]> = {
    summary: all.map((t) => [t.id, t.subject, t.department, t.category, t.priority, t.status, t.technician || "—", fmtDate(t.created)]),
    dept: by((t) => t.department), cat: by((t) => t.category), pri: by((t) => t.priority, PRIORITIES), status: by((t) => t.status),
  };
  const heads: Record<string, string[]> = { summary: ["Ticket", "Subject", "Department", "Category", "Priority", "Status", "Technician", "Created"], dept: H, cat: H, pri: H, status: H };
  const resolved = all.filter((t) => t.resolvedAt);
  return (
    <>
      <PageHeader eyebrow="Reports & analytics" title="Reports" desc="Operational reports for the selected period. Export any table as CSV, Excel or PDF." />
      <div className="report-filters">
        <label>Period<select className="select-inline" value={range} onChange={(e) => setRange(e.target.value)}>{["All time", "Last 7 days", "Last 30 days", "Last 90 days", "Custom"].map((r) => <option key={r}>{r}</option>)}</select></label>
        {range === "Custom" && <><label>From<input type="date" className="select-inline" value={from} onChange={(e) => setFrom(e.target.value)} /></label><label>To<input type="date" className="select-inline" min={from} value={to} onChange={(e) => setTo(e.target.value)} /></label></>}
      </div>
      <StatGrid>
        <StatCard label="Tickets in period" value={all.length} icon={Database} />
        <StatCard label="Resolution rate" value={`${pct(all.filter((t) => !isActive(t)).length, all.length)}%`} icon={CheckCircle2} tone="green" />
        <StatCard label="SLA compliance" value={`${pct(sla.filter((t) => !slaInfo(t).breached).length, sla.length)}%`} icon={ShieldCheck} tone="cyan" />
        <StatCard label="Avg resolution" value={`${avg(resolved.map((t) => hrs(t.created, t.resolvedAt))).toFixed(1)} h`} icon={Bell} tone="violet" />
      </StatGrid>
      <div className="grid-2">
        <Panel title="Created vs resolved"><LineChart labels={MONTHLY.labels} series={[{ name: "Created", color: "#2563eb", values: MONTHLY.created }, { name: "Resolved", color: "#16a34a", values: MONTHLY.resolved }]} /></Panel>
        <Panel title="Tickets by department"><HBars data={by((t) => t.department).map((r) => ({ label: String(r[0]), value: Number(r[1]) }))} /></Panel>
      </div>
      <Panel flush>
        <Tabs active={tab} onChange={setTab} tabs={[{ id: "summary", label: "Ticket summary" }, { id: "dept", label: "By department" }, { id: "cat", label: "By category" }, { id: "pri", label: "By priority" }, { id: "status", label: "By status" }]} />
        <ReportTable key={tab + range + from + to} name={`report-${tab}`} headers={heads[tab]} rows={rowsFor[tab]} />
      </Panel>
    </>
  );
}

export function TechPerformance() {
  const s = useStore();
  const rows = s.db.techs.map((t) => {
    const mine = tickets(s).filter((x) => x.technician === t.name);
    const done = mine.filter((x) => x.resolvedAt);
    const rated = mine.filter((x) => x.csat);
    const sl = mine.filter((x) => x.slaDeadline);
    return { id: t.id, name: t.name, assigned: mine.length, active: mine.filter(isActive).length, resolved: done.length, avg: avg(done.map((x) => hrs(x.created, x.resolvedAt))), sla: pct(sl.filter((x) => !slaInfo(x).breached).length, sl.length), csat: avg(rated.map((x) => x.csat!)), reopened: mine.filter((x) => x.status === "Reopened").length };
  });
  const cols: Col<(typeof rows)[0]>[] = [
    { key: "name", label: "Technician", sort: (r) => r.name, text: (r) => r.name, render: (r) => <span className="person"><Avatar name={r.name} size={28} />{r.name}</span> },
    { key: "assigned", label: "Assigned", sort: (r) => r.assigned, render: (r) => r.assigned },
    { key: "active", label: "Active", sort: (r) => r.active, render: (r) => r.active },
    { key: "resolved", label: "Resolved", sort: (r) => r.resolved, render: (r) => r.resolved },
    { key: "avg", label: "Avg resolution (h)", sort: (r) => r.avg, text: (r) => r.avg.toFixed(1), render: (r) => r.avg.toFixed(1) },
    { key: "sla", label: "SLA compliance", sort: (r) => r.sla, text: (r) => `${r.sla}%`, render: (r) => `${r.sla}%` },
    { key: "csat", label: "CSAT", sort: (r) => r.csat, text: (r) => r.csat.toFixed(1), render: (r) => (r.csat ? `${r.csat.toFixed(1)} / 5` : "—") },
    { key: "re", label: "Reopened", sort: (r) => r.reopened, render: (r) => r.reopened },
  ];
  return (
    <>
      <PageHeader eyebrow="Reports & analytics" title="Technician performance" desc="Workload, resolution speed, SLA compliance and customer satisfaction per technician." />
      <div className="grid-3">
        <Panel title="Resolved tickets"><BarChart labels={rows.map((r) => r.name.split(" ")[0])} series={[{ name: "Resolved", color: "#16a34a", values: rows.map((r) => r.resolved) }, { name: "Active", color: "#2563eb", values: rows.map((r) => r.active) }]} height={200} /></Panel>
        <Panel title="SLA compliance"><HBars max={100} suffix="%" data={rows.map((r) => ({ label: r.name, value: r.sla, color: r.sla >= 90 ? "#16a34a" : r.sla >= 70 ? "#f59e0b" : "#dc2626" }))} /></Panel>
        <Panel title="Average resolution (hours)"><HBars data={rows.map((r) => ({ label: r.name, value: Math.round(r.avg * 10) / 10 }))} /></Panel>
      </div>
      <DataTable rows={rows} cols={cols} exportName="technician-performance" searchText={(r) => r.name} />
    </>
  );
}

export function DeptPerformance() {
  const s = useStore();
  const rows = s.db.departments.map((d) => {
    const ts = tickets(s).filter((t) => t.department === d.name);
    const sl = ts.filter((t) => t.slaDeadline);
    const done = ts.filter((t) => t.resolvedAt);
    return { id: d.id, name: d.name, pm: d.pm, total: ts.length, active: ts.filter(isActive).length, approvals: ts.filter((t) => t.status === "Pending Approval").length, rate: pct(ts.filter((t) => !isActive(t)).length, ts.length), sla: pct(sl.filter((t) => !slaInfo(t).breached).length, sl.length), avg: avg(done.map((t) => hrs(t.created, t.resolvedAt))) };
  });
  const cols: Col<(typeof rows)[0]>[] = [
    { key: "name", label: "Department", sort: (r) => r.name, render: (r) => <b>{r.name}</b> },
    { key: "pm", label: "People manager", sort: (r) => r.pm, render: (r) => r.pm },
    { key: "total", label: "Tickets", sort: (r) => r.total, render: (r) => r.total },
    { key: "active", label: "Active", sort: (r) => r.active, render: (r) => r.active },
    { key: "ap", label: "Pending approval", sort: (r) => r.approvals, render: (r) => r.approvals },
    { key: "rate", label: "Resolution rate", sort: (r) => r.rate, text: (r) => `${r.rate}%`, render: (r) => `${r.rate}%` },
    { key: "sla", label: "SLA compliance", sort: (r) => r.sla, text: (r) => `${r.sla}%`, render: (r) => `${r.sla}%` },
    { key: "avg", label: "Avg resolution (h)", sort: (r) => r.avg, text: (r) => r.avg.toFixed(1), render: (r) => r.avg.toFixed(1) },
  ];
  return (
    <>
      <PageHeader eyebrow="Reports & analytics" title="Department performance" desc="Ticket demand and service outcomes by department." />
      <div className="grid-2">
        <Panel title="Ticket volume by department"><BarChart labels={rows.map((r) => r.name.split(" ")[0])} series={[{ name: "Total", color: "#2563eb", values: rows.map((r) => r.total) }, { name: "Active", color: "#f59e0b", values: rows.map((r) => r.active) }]} height={210} /></Panel>
        <Panel title="Resolution rate"><HBars max={100} suffix="%" data={rows.map((r) => ({ label: r.name, value: r.rate }))} /></Panel>
      </div>
      <DataTable rows={rows} cols={cols} exportName="department-performance" searchText={(r) => `${r.name} ${r.pm}`} />
    </>
  );
}

export function ResolutionReports() {
  const s = useStore();
  const res = tickets(s).filter((t) => t.resolution);
  const roots = Object.entries(res.reduce<Record<string, number>>((a, t) => ({ ...a, [t.resolution!.rootCause]: (a[t.resolution!.rootCause] || 0) + 1 }), {}));
  const catRows = uniq(res.map((t) => t.category)).map((c) => { const ts = res.filter((t) => t.category === c); return { label: c, value: Math.round(avg(ts.map((t) => hrs(t.created, t.resolvedAt))) * 10) / 10 }; });
  const cols: Col<Ticket>[] = [
    { key: "id", label: "Ticket", sort: (t) => t.id, render: (t) => <b className="mono">{t.id}</b> },
    { key: "subj", label: "Subject", sort: (t) => t.subject, render: (t) => <span className="clamp">{t.subject}</span> },
    { key: "cat", label: "Category", sort: (t) => t.category, render: (t) => t.category },
    { key: "root", label: "Root cause", sort: (t) => t.resolution!.rootCause, text: (t) => t.resolution!.rootCause, render: (t) => t.resolution!.rootCause },
    { key: "sol", label: "Solution", text: (t) => t.resolution!.description, render: (t) => <span className="clamp">{t.resolution!.description}</span> },
    { key: "tech", label: "Resolved by", sort: (t) => t.technician, render: (t) => t.technician },
    { key: "time", label: "Time to resolve (h)", sort: (t) => hrs(t.created, t.resolvedAt), text: (t) => hrs(t.created, t.resolvedAt).toFixed(1), render: (t) => hrs(t.created, t.resolvedAt).toFixed(1) },
    { key: "csat", label: "CSAT", sort: (t) => t.csat || 0, text: (t) => (t.csat ? String(t.csat) : "—"), render: (t) => (t.csat ? `${t.csat}/5` : "—") },
  ];
  return (
    <>
      <PageHeader eyebrow="Reports & analytics" title="Resolution reports" desc="Documented solutions, root causes and time to resolve." />
      <StatGrid cols={3}><StatCard label="Documented resolutions" value={res.length} icon={CheckCircle2} tone="green" /><StatCard label="Avg time to resolve" value={`${avg(res.map((t) => hrs(t.created, t.resolvedAt))).toFixed(1)} h`} icon={Bell} tone="violet" /><StatCard label="Avg satisfaction" value={`${avg(res.filter((t) => t.csat).map((t) => t.csat!)).toFixed(1)} / 5`} icon={ShieldCheck} tone="cyan" /></StatGrid>
      <div className="grid-2">
        <Panel title="Root causes"><Donut center={res.length} data={roots.map(([name, value]) => ({ name, value }))} /></Panel>
        <Panel title="Average resolution by category (h)"><HBars data={catRows} /></Panel>
      </div>
      <DataTable rows={res} cols={cols} exportName="resolution-report" searchText={(t) => `${t.id} ${t.subject} ${t.resolution!.rootCause} ${t.resolution!.description}`} filters={[{ key: "rc", label: "Root cause", options: ["All", ...roots.map((r) => r[0])], match: (t, v) => t.resolution!.rootCause === v }, { key: "cat", label: "Category", options: ["All", ...uniq(res.map((t) => t.category))], match: (t, v) => t.category === v }]} />
    </>
  );
}

/* ---------- audit ---------- */
export function AuditPage() {
  const s = useStore();
  const a = s.db.audit;
  const [view, setView] = useState<(typeof a)[0] | null>(null);
  const cols: Col<(typeof a)[0]>[] = [
    { key: "time", label: "Timestamp", sort: (r) => r.time, text: (r) => fmtDT(r.time), render: (r) => fmtDT(r.time) },
    { key: "user", label: "User", sort: (r) => r.user, render: (r) => r.user },
    { key: "action", label: "Action", sort: (r) => r.action, render: (r) => <b>{r.action}</b> },
    { key: "rec", label: "Record", sort: (r) => r.record, render: (r) => <span className="clamp">{r.record}</span> },
    { key: "prev", label: "Previous", text: (r) => r.prev || "—", render: (r) => r.prev || "—" },
    { key: "next", label: "New", text: (r) => r.next || "—", render: (r) => r.next || "—" },
    { key: "ip", label: "IP", sort: (r) => r.ip, render: (r) => <span className="mono">{r.ip}</span> },
  ];
  return (
    <>
      <PageHeader eyebrow="Administration" title="Audit logs" desc="Immutable record of workflow, configuration and access events." />
      <StatGrid cols={3}><StatCard label="Events recorded" value={a.length} icon={Database} /><StatCard label="Last 24 hours" value={a.filter((r) => Date.now() - new Date(r.time).getTime() < 86400000).length} icon={Bell} tone="cyan" /><StatCard label="Distinct users" value={uniq(a.map((r) => r.user)).length} icon={Users} tone="violet" /></StatGrid>
      <DataTable rows={a} cols={cols} pageSize={10} exportName="audit-log" searchText={(r) => `${r.user} ${r.action} ${r.record} ${r.prev} ${r.next}`} onRowClick={setView} defaultSort={{ key: "time", dir: "desc" }} filters={[{ key: "u", label: "User", options: ["All", ...uniq(a.map((r) => r.user))], match: (r, v) => r.user === v }, { key: "act", label: "Action", options: ["All", ...uniq(a.map((r) => r.action))], match: (r, v) => r.action === v }]} />
      {view && <Modal title={view.action} subtitle={fmtDT(view.time)} onClose={() => setView(null)}><dl className="kv kv--2"><div><dt>User</dt><dd>{view.user}</dd></div><div><dt>IP address</dt><dd className="mono">{view.ip}</dd></div><div><dt>Record</dt><dd>{view.record}</dd></div><div><dt>Event ID</dt><dd className="mono">{view.id}</dd></div><div><dt>Previous value</dt><dd>{view.prev || "—"}</dd></div><div><dt>New value</dt><dd>{view.next || "—"}</dd></div></dl></Modal>}
    </>
  );
}

/* ---------- notification management ---------- */
export function NotificationMgmt() {
  const s = useStore();
  const [edit, setEdit] = useState<any>(null);
  const [prev, setPrev] = useState<any>(null);
  const [ann, setAnn] = useState(false);
  const t = s.db.templates;
  const sample = (x: string) => x.replace(/\{ticket_id\}/g, "PMSG-2026-00042").replace(/\{employee\}/g, "Mia Santos").replace(/\{subject\}/g, "VPN disconnects hourly").replace(/\{technician\}/g, "Adrian Cruz").replace(/\{[a-z_]+\}/g, "…");
  const toggle = (r: any, k: "inApp" | "email") => { s.upsert("templates", { ...r, [k]: !r[k] }, "Notification template"); s.toast(`${k === "email" ? "Email" : "In-app"} delivery ${r[k] ? "disabled" : "enabled"} for "${r.event}".`); };
  const cols: Col<any>[] = [
    { key: "ev", label: "Event", sort: (r) => r.event, render: (r) => <b>{r.event}</b> },
    { key: "rc", label: "Recipients", sort: (r) => r.recipients, render: (r) => r.recipients },
    { key: "sub", label: "Subject", render: (r) => <span className="clamp">{r.subject}</span>, text: (r) => r.subject },
    { key: "in", label: "In-app", render: (r) => <span onClick={(e) => e.stopPropagation()}><Toggle checked={r.inApp} onChange={() => toggle(r, "inApp")} label="" /></span>, text: (r) => (r.inApp ? "On" : "Off") },
    { key: "em", label: "Email", render: (r) => <span onClick={(e) => e.stopPropagation()}><Toggle checked={r.email} onChange={() => toggle(r, "email")} label="" /></span>, text: (r) => (r.email ? "On" : "Off") },
    { key: "st", label: "Status", sort: (r) => r.status, render: statusBadge },
    { key: "actions", label: "Actions", render: (r) => <div onClick={(e) => e.stopPropagation()}><ActionMenu items={[{ label: "Edit template", icon: Pencil, onClick: () => setEdit(r) }, { label: "Preview", icon: Eye, onClick: () => setPrev(r) }, { label: r.status === "Active" ? "Deactivate" : "Activate", icon: Power, onClick: () => s.upsert("templates", { ...r, status: r.status === "Active" ? "Inactive" : "Active" }, "Notification template") }]} /></div> },
  ];
  return (
    <>
      <PageHeader eyebrow="Administration" title="Notification management" desc="Control which events notify users and edit message templates." actions={<button className="btn btn--primary" onClick={() => setAnn(true)}><Send size={16} /> Send announcement</button>} />
      <StatGrid cols={3}><StatCard label="Templates" value={t.length} icon={Bell} /><StatCard label="Email enabled" value={t.filter((x) => x.email).length} icon={Send} tone="cyan" /><StatCard label="Active" value={t.filter((x) => x.status === "Active").length} icon={CheckCircle2} tone="green" /></StatGrid>
      <DataTable rows={t} cols={cols} exportName="notification-templates" searchText={(r) => `${r.event} ${r.recipients} ${r.subject}`} onRowClick={setPrev} />
      {edit && <FormModal title="Edit template" subtitle={edit.event} size="lg" intro={<p className="muted">Available variables: {"{ticket_id} {employee} {subject} {technician} {reason} {message}"}</p>} fields={[{ name: "subject", label: "Subject", required: true, minLength: 5, full: true }, { name: "body", label: "Message body", type: "textarea", rows: 5, required: true, minLength: 10, full: true }]} initial={edit} onSubmit={(v) => { s.upsert("templates", { ...edit, ...v }, "Notification template"); s.toast("Template saved."); }} onClose={() => setEdit(null)} />}
      {prev && <Modal title="Template preview" subtitle={prev.event} onClose={() => setPrev(null)}><div className="mini-card"><b>{sample(prev.subject)}</b><p>{sample(prev.body)}</p></div><p className="muted">Recipients: {prev.recipients}</p></Modal>}
      {ann && <FormModal title="Send announcement" subtitle="Delivered to the selected portals' notification centers." fields={[{ name: "roles", label: "Audience", type: "chips", options: ROLES.map((r) => r.label), required: true }, { name: "text", label: "Message", type: "textarea", required: true, minLength: 10, full: true }]} initial={{ roles: ROLES.map((r) => r.label) }} submitLabel="Send" onSubmit={(v) => { const ids = ROLES.filter((r) => v.roles.includes(r.label)); ids.forEach((r) => s.addNotice(r.id, v.text, "info")); s.logAudit("Announcement sent", ids.map((r) => r.label).join(", "), "—", v.text.slice(0, 60)); s.toast(`Announcement sent to ${ids.length} portal(s).`); }} onClose={() => setAnn(false)} />}
    </>
  );
}

/* ---------- system settings ---------- */
export function SettingsPage() {
  const s = useStore();
  const [tab, setTab] = useState("general");
  const sets: Record<string, Field[]> = {
    general: [
      { name: "systemName", label: "System name", required: true },
      { name: "timezone", label: "Time zone", type: "select", options: ["Asia/Manila (GMT+8)", "UTC (GMT+0)", "America/New_York (GMT-5)", "Europe/London (GMT+0)"] },
      { name: "language", label: "Language", type: "select", options: ["English", "Filipino"] },
      { name: "dateFormat", label: "Date format", type: "select", options: ["MMM DD, YYYY", "DD/MM/YYYY", "YYYY-MM-DD"] },
    ],
    company: [
      { name: "companyName", label: "Company name", required: true },
      { name: "companyEmail", label: "Service desk email", type: "email", required: true },
      { name: "companyPhone", label: "Phone", type: "tel", required: true },
      { name: "companyAddress", label: "Address", full: true, required: true },
      { name: "logoUrl", label: "Logo URL", full: true, placeholder: "https://…", validate: (v) => (v && !/^https?:\/\//.test(v) ? "Enter a valid http(s) URL." : undefined) },
    ],
    ticket: [
      { name: "ticketFormat", label: "Ticket ID format", required: true, validate: (v) => (!/\{#+\}/.test(v) ? "Format must contain a sequence such as {#####}." : undefined), help: "Tokens: {YYYY}, {#####}" },
      { name: "defaultPriority", label: "Default priority", type: "select", options: PRIORITIES },
      { name: "defaultStatus", label: "Default status", type: "select", options: ["Open", "Pending Assignment"] },
      { name: "autoCloseDays", label: "Auto-close resolved tickets after (days)", type: "number", min: 1, required: true },
    ],
    notifications: [
      { name: "emailNotifications", label: "Email notifications", type: "checkbox" },
      { name: "inAppNotifications", label: "In-app notifications", type: "checkbox" },
      { name: "dailyDigest", label: "Daily digest email", type: "checkbox" },
    ],
    security: [
      { name: "passwordMinLength", label: "Minimum password length", type: "number", min: 8, required: true },
      { name: "lockoutAttempts", label: "Lock account after failed attempts", type: "number", min: 3, required: true },
      { name: "sessionTimeout", label: "Session timeout (minutes)", type: "number", min: 5, required: true },
      { name: "concurrentSessions", label: "Concurrent sessions per user", type: "number", min: 1, required: true },
      { name: "rememberDays", label: "Remember me (days)", type: "number", min: 1, required: true },
      { name: "ipAllowlist", label: "IP allowlist (CIDR)", full: true },
      { name: "requireMfa", label: "Require multi-factor authentication", type: "checkbox" },
    ],
  };
  const labels: Record<string, string> = { general: "General", company: "Company", ticket: "Ticket", notifications: "Notifications", security: "Security" };
  return (
    <>
      <PageHeader eyebrow="Administration" title="System settings" desc="Global configuration. Changes are written to the audit log." />
      <Tabs active={tab} onChange={setTab} tabs={Object.keys(sets).map((k) => ({ id: k, label: labels[k] }))} />
      <SettingsForm key={tab} fields={sets[tab]} label={labels[tab]} />
    </>
  );
}
function SettingsForm({ fields, label }: { fields: Field[]; label: string }) {
  const s = useStore();
  const form = useForm(fields, s.db.settings);
  return (
    <Panel title={`${label} settings`}>
      <FormFields fields={fields} form={form} />
      <div className="form-actions"><button className="btn btn--ghost" onClick={() => { form.setValues({ ...s.db.settings }); form.setErrors({}); }}>Reset</button><button className="btn btn--primary" onClick={() => { if (!form.validate()) return s.toast("Please correct the highlighted fields.", "error"); const out: Record<string, any> = {}; fields.forEach((f) => (out[f.name] = f.type === "number" ? Number(form.values[f.name]) : form.values[f.name])); s.updateSettings(out, `${label} settings`); s.toast(`${label} settings saved.`); }}><Save size={15} /> Save settings</button></div>
    </Panel>
  );
}

/* ---------- backup & maintenance ---------- */
export function BackupPage() {
  const s = useStore();
  const [running, setRunning] = useState(false);
  const [restore, setRestore] = useState<any>(null);
  const [maint, setMaint] = useState(false);
  const st = s.db.settings;
  const fields: Field[] = [
    { name: "backupFrequency", label: "Frequency", type: "select", options: ["Hourly", "Daily", "Weekly"] },
    { name: "backupTime", label: "Start time", type: "time", required: true },
    { name: "backupRetention", label: "Retention (days)", type: "number", min: 1, required: true },
    { name: "backupLocation", label: "Storage location", type: "select", options: ["Secure offsite storage", "Local datacenter", "Cloud archive"] },
  ];
  const form = useForm(fields, st);
  const mf: Field[] = [{ name: "maintenanceMessage", label: "Message shown to users", type: "textarea", required: true, minLength: 10, full: true }];
  const mform = useForm(mf, st);
  const run = () => {
    setRunning(true);
    s.toast("Backup started…", "info");
    setTimeout(() => {
      const n = 149 + s.db.backups.length - 4;
      s.upsert("backups", { id: `BKP-0${n}`, time: new Date().toISOString(), size: `${(2.85 + Math.random() * 0.05).toFixed(2)} GB`, type: "Manual", status: "Completed" }, "Backup");
      setRunning(false);
      s.toast("Backup completed successfully.");
    }, 1800);
  };
  const cols: Col<any>[] = [
    { key: "id", label: "Backup", sort: (r) => r.id, render: (r) => <b className="mono">{r.id}</b> },
    { key: "time", label: "Created", sort: (r) => r.time, text: (r) => fmtDT(r.time), render: (r) => fmtDT(r.time) },
    { key: "type", label: "Type", sort: (r) => r.type, render: (r) => r.type },
    { key: "size", label: "Size", render: (r) => r.size },
    { key: "st", label: "Status", render: (r) => <Badge tone="approved">{r.status}</Badge>, text: (r) => r.status },
    { key: "actions", label: "Actions", render: (r) => <div className="row-actions" onClick={(e) => e.stopPropagation()}><button className="btn btn--secondary btn--sm" onClick={() => { download(`${r.id}.csv`, "text/csv;charset=utf-8", toCSV(["Backup", "Created", "Type", "Size", "Status"], [[r.id, r.time, r.type, r.size, r.status]])); s.toast(`${r.id} manifest downloaded.`); }}><Download size={14} /> Download</button><button className="btn btn--ghost btn--sm" onClick={() => setRestore(r)}><RotateCcw size={14} /> Restore</button></div> },
  ];
  return (
    <>
      <PageHeader eyebrow="Administration" title="Backup & maintenance" desc="Protect ticket data and control planned downtime." actions={<button className="btn btn--primary" disabled={running} onClick={run}><Database size={16} /> {running ? "Backing up…" : "Run backup now"}</button>} />
      <StatGrid cols={4}><StatCard label="Last backup" value={s.db.backups.length ? ago(s.db.backups[0].time) : "—"} icon={Database} tone="green" /><StatCard label="Backups stored" value={s.db.backups.length} icon={Archive} /><StatCard label="Schedule" value={`${st.backupFrequency} ${st.backupTime}`} icon={Bell} tone="cyan" /><StatCard label="Maintenance mode" value={st.maintenanceMode ? "On" : "Off"} icon={Wrench} tone={st.maintenanceMode ? "red" : "green"} /></StatGrid>
      <div className="grid-2">
        <Panel title="Backup schedule"><FormFields fields={fields} form={form} /><div className="form-actions"><button className="btn btn--primary" onClick={() => { if (form.validate()) { s.updateSettings(Object.fromEntries(fields.map((f) => [f.name, f.type === "number" ? Number(form.values[f.name]) : form.values[f.name]])), "Backup schedule"); s.toast("Backup schedule saved."); } }}>Save schedule</button></div></Panel>
        <Panel title="Maintenance mode" desc="Blocks non-admin users with a notice while enabled.">
          <Toggle checked={!!st.maintenanceMode} onChange={() => setMaint(true)} label={st.maintenanceMode ? "Maintenance mode is ON" : "Maintenance mode is OFF"} />
          <FormFields fields={mf} form={mform} />
          <div className="form-actions"><button className="btn btn--secondary" onClick={() => { if (mform.validate()) { s.updateSettings({ maintenanceMessage: mform.values.maintenanceMessage }, "Maintenance message"); s.toast("Maintenance message saved."); } }}>Save message</button></div>
        </Panel>
      </div>
      <h3 className="section-title">Backup history</h3>
      <DataTable rows={s.db.backups} cols={cols} exportName="backups" searchText={(r) => `${r.id} ${r.type}`} defaultSort={{ key: "time", dir: "desc" }} />
      {restore && <Confirm danger title={`Restore ${restore.id}?`} message="Restoring replaces current data with this backup point. This is a simulated restore and is recorded in the audit log." confirmLabel="Restore backup" onConfirm={() => { s.logAudit("Backup restored", restore.id, "Current data", `Restored ${fmtDT(restore.time)}`); s.toast(`${restore.id} restored successfully.`); setRestore(null); }} onClose={() => setRestore(null)} />}
      {maint && <Confirm danger={!st.maintenanceMode} title={st.maintenanceMode ? "Disable maintenance mode?" : "Enable maintenance mode?"} message={st.maintenanceMode ? "The system will return to normal operation." : "Users will see the maintenance message. This simulation keeps your ITG session active."} confirmLabel={st.maintenanceMode ? "Disable" : "Enable"} onConfirm={() => { s.updateSettings({ maintenanceMode: !st.maintenanceMode }, "Maintenance mode"); s.toast(`Maintenance mode ${st.maintenanceMode ? "disabled" : "enabled"}.`, "info"); setMaint(false); }} onClose={() => setMaint(false)} />}
    </>
  );
}
