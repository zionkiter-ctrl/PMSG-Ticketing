import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Check,
  ChevronLeft,
  ChevronRight,
  CircleAlert,
  Download,
  FileSpreadsheet,
  FileText,
  Filter,
  Inbox,
  MoreHorizontal,
  Paperclip,
  Search,
  Star,
  X,
  type LucideIcon,
} from "lucide-react";
import { cx, download, initials, slug, toCSV, toXLS } from "./lib";
import { useStore } from "./store";

/** Global overlay rule: only one dropdown/panel is open at a time; Esc, opening another
 *  overlay, or navigating (store.go broadcasts a null owner) closes it. */
export const OVERLAY_EVENT = "pmsg:overlay";
export function useExclusive(open: boolean, close: () => void) {
  const id = useRef({}).current;
  const closeRef = useRef(close);
  closeRef.current = close;
  useEffect(() => {
    if (!open) return;
    window.dispatchEvent(new CustomEvent(OVERLAY_EVENT, { detail: id }));
    const other = (e: Event) => (e as CustomEvent).detail !== id && closeRef.current();
    const key = (e: KeyboardEvent) => e.key === "Escape" && closeRef.current();
    window.addEventListener(OVERLAY_EVENT, other);
    window.addEventListener("keydown", key);
    return () => {
      window.removeEventListener(OVERLAY_EVENT, other);
      window.removeEventListener("keydown", key);
    };
  }, [open, id]);
}

/* ---------- Basic display ---------- */
export function Badge({ children, tone }: { children: ReactNode; tone?: string }) {
  return <span className={`badge badge--${tone || slug(children)}`}>{children}</span>;
}

export function Avatar({ name, size = 32 }: { name: string; size?: number }) {
  const hue = (name.charCodeAt(0) * 7 + name.length * 23) % 360;
  return (
    <span
      className="avatar"
      style={{
        width: size,
        height: size,
        fontSize: size * 0.36,
        background: `hsl(${hue} 55% 92%)`,
        color: `hsl(${hue} 55% 30%)`,
      }}
    >
      {name === "Unassigned" || !name ? "–" : initials(name)}
    </span>
  );
}

export function PageHeader({
  eyebrow,
  title,
  desc,
  actions,
}: {
  eyebrow?: string;
  title: string;
  desc?: string;
  actions?: ReactNode;
}) {
  return (
    <div className="page-header">
      <div>
        {eyebrow && <p className="eyebrow">{eyebrow}</p>}
        <h1>{title}</h1>
        {desc && <span>{desc}</span>}
      </div>
      {actions && <div className="page-header__actions">{actions}</div>}
    </div>
  );
}

export function Panel({
  title,
  desc,
  actions,
  children,
  flush,
  className,
}: {
  title?: string;
  desc?: string;
  actions?: ReactNode;
  children: ReactNode;
  flush?: boolean;
  className?: string;
}) {
  return (
    <section className={cx("panel", className)}>
      {(title || actions) && (
        <div className="panel__head">
          <div>
            {title && <h2>{title}</h2>}
            {desc && <p>{desc}</p>}
          </div>
          {actions && <div className="panel__actions">{actions}</div>}
        </div>
      )}
      <div className={flush ? "" : "panel__body"}>{children}</div>
    </section>
  );
}

export function StatCard({
  label,
  value,
  detail,
  icon: Icon,
  tone = "blue",
  onClick,
}: {
  label: string;
  value: string | number;
  detail?: string;
  icon: LucideIcon;
  tone?: string;
  onClick?: () => void;
}) {
  const Tag = onClick ? "button" : "div";
  return (
    <Tag className={cx("stat", onClick && "stat--click")} onClick={onClick}>
      <span className={`stat__icon stat__icon--${tone}`}>
        <Icon size={18} />
      </span>
      <span className="stat__body">
        <b>{value}</b>
        <span>{label}</span>
        {detail && <small>{detail}</small>}
      </span>
    </Tag>
  );
}

export function StatGrid({
  children,
  cols = 4,
  className,
}: {
  children: ReactNode;
  cols?: number;
  className?: string;
}) {
  return <div className={cx("stat-grid", `stat-grid--${cols}`, className)}>{children}</div>;
}

export function Empty({
  title,
  text,
  icon: Icon = Inbox,
}: {
  title: string;
  text?: string;
  icon?: LucideIcon;
}) {
  return (
    <div className="empty">
      <Icon size={28} />
      <b>{title}</b>
      {text && <span>{text}</span>}
    </div>
  );
}

export function Tabs({
  tabs,
  active,
  onChange,
}: {
  tabs: { id: string; label: string; count?: number }[];
  active: string;
  onChange: (id: string) => void;
}) {
  return (
    <div className="tabs" role="tablist">
      {tabs.map((t) => (
        <button
          key={t.id}
          role="tab"
          aria-selected={active === t.id}
          className={active === t.id ? "active" : ""}
          onClick={() => onChange(t.id)}
        >
          {t.label}
          {t.count !== undefined && <i>{t.count}</i>}
        </button>
      ))}
    </div>
  );
}

export function Toggle({
  checked,
  onChange,
  label,
  disabled,
}: {
  checked: boolean;
  onChange: (v: boolean) => void;
  label?: string;
  disabled?: boolean;
}) {
  return (
    <label className={cx("toggle", disabled && "toggle--disabled")}>
      <input
        type="checkbox"
        checked={checked}
        disabled={disabled}
        onChange={(e) => onChange(e.target.checked)}
      />
      <i />
      {label && <span>{label}</span>}
    </label>
  );
}

export function Rating({ value, onChange }: { value: number; onChange?: (v: number) => void }) {
  return (
    <div className="rating">
      {[1, 2, 3, 4, 5].map((n) => (
        <button
          key={n}
          type="button"
          disabled={!onChange}
          onClick={() => onChange?.(n)}
          aria-label={`${n} star${n > 1 ? "s" : ""}`}
        >
          <Star size={20} className={n <= value ? "on" : ""} />
        </button>
      ))}
    </div>
  );
}

export function Stepper({
  steps,
}: {
  steps: {
    label: string;
    state: "done" | "current" | "todo" | "skipped" | "failed";
    sub?: string;
  }[];
}) {
  return (
    <ol className="stepper">
      {steps.map((s, i) => (
        <li key={i} className={`stepper__step stepper__step--${s.state}`}>
          <span>
            {s.state === "done" ? (
              <Check size={13} />
            ) : s.state === "failed" ? (
              <X size={13} />
            ) : (
              i + 1
            )}
          </span>
          <div>
            <b>{s.label}</b>
            {s.sub && <small>{s.sub}</small>}
          </div>
        </li>
      ))}
    </ol>
  );
}

export function Faq({ items }: { items: string[][] }) {
  const [open, setOpen] = useState<number | null>(0);
  return (
    <div className="faq">
      {items.map(([q, a], i) => (
        <div key={q} className={open === i ? "open" : ""}>
          <button onClick={() => setOpen(open === i ? null : i)}>
            {q}
            <ChevronRight size={16} />
          </button>
          {open === i && <p>{a}</p>}
        </div>
      ))}
    </div>
  );
}

/* ---------- Overlays ---------- */
export function Modal({
  title,
  subtitle,
  onClose,
  children,
  footer,
  size = "md",
}: {
  title: string;
  subtitle?: string;
  onClose: () => void;
  children: ReactNode;
  footer?: ReactNode;
  size?: "sm" | "md" | "lg" | "xl";
}) {
  useEffect(() => {
    const h = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    window.addEventListener("keydown", h);
    return () => window.removeEventListener("keydown", h);
  }, [onClose]);
  return (
    <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={`modal modal--${size}`} role="dialog" aria-modal="true" aria-label={title}>
        <header>
          <div>
            <h3>{title}</h3>
            {subtitle && <p>{subtitle}</p>}
          </div>
          <button className="icon-btn" onClick={onClose} aria-label="Close">
            <X size={18} />
          </button>
        </header>
        <div className="modal__body">{children}</div>
        {footer && <footer>{footer}</footer>}
      </div>
    </div>
  );
}

export function Confirm({
  title,
  message,
  confirmLabel = "Confirm",
  danger,
  onConfirm,
  onClose,
}: {
  title: string;
  message: ReactNode;
  confirmLabel?: string;
  danger?: boolean;
  onConfirm: () => void;
  onClose: () => void;
}) {
  return (
    <Modal
      title={title}
      size="sm"
      onClose={onClose}
      footer={
        <>
          <button className="btn btn--ghost" onClick={onClose}>
            Cancel
          </button>
          <button
            className={cx("btn", danger ? "btn--danger" : "btn--primary")}
            onClick={() => {
              onConfirm();
              onClose();
            }}
          >
            {confirmLabel}
          </button>
        </>
      }
    >
      <div className="confirm">
        <CircleAlert size={22} className={danger ? "danger" : ""} />
        <div>{message}</div>
      </div>
    </Modal>
  );
}

export function ToastHost() {
  const { toasts, dismissToast } = useStore();
  return (
    <div className="toasts" aria-live="polite">
      {toasts.map((t) => (
        <div key={t.id} className={`toast toast--${t.tone}`}>
          {t.tone === "success" ? <Check size={16} /> : <CircleAlert size={16} />}
          <span>{t.msg}</span>
          <button onClick={() => dismissToast(t.id)} aria-label="Dismiss">
            <X size={14} />
          </button>
        </div>
      ))}
    </div>
  );
}

export type MenuItem = {
  label: string;
  icon?: LucideIcon;
  onClick: () => void;
  danger?: boolean;
  hidden?: boolean;
  disabled?: boolean;
};

export function ActionMenu({
  items,
  label = "More actions",
}: {
  items: MenuItem[];
  label?: string;
}) {
  const [pos, setPos] = useState<{ top?: number; bottom?: number; right: number } | null>(null);
  const shown = items.filter((i) => !i.hidden);
  useExclusive(!!pos, () => setPos(null));
  useEffect(() => {
    if (!pos) return;
    const close = () => setPos(null);
    window.addEventListener("scroll", close, true);
    window.addEventListener("resize", close);
    return () => {
      window.removeEventListener("scroll", close, true);
      window.removeEventListener("resize", close);
    };
  }, [pos]);
  if (!shown.length) return null;
  return (
    <>
      <button
        className="icon-btn"
        aria-label={label}
        title={label}
        onClick={(e) => {
          e.stopPropagation();
          const r = e.currentTarget.getBoundingClientRect();
          const flip = r.bottom + shown.length * 38 + 16 > window.innerHeight;
          setPos(
            flip
              ? { bottom: window.innerHeight - r.top + 4, right: window.innerWidth - r.right }
              : { top: r.bottom + 4, right: window.innerWidth - r.right },
          );
        }}
      >
        <MoreHorizontal size={17} />
      </button>
      {pos && (
        <div
          className="menu-catcher"
          onClick={(e) => {
            e.stopPropagation();
            setPos(null);
          }}
        >
          <div className="menu" style={pos} onClick={(e) => e.stopPropagation()}>
            {shown.map((i) => (
              <button
                key={i.label}
                disabled={i.disabled}
                className={i.danger ? "danger" : ""}
                onClick={() => {
                  setPos(null);
                  i.onClick();
                }}
              >
                {i.icon && <i.icon size={15} />}
                {i.label}
              </button>
            ))}
          </div>
        </div>
      )}
    </>
  );
}

/* ---------- Forms ---------- */
export type Field = {
  name: string;
  label: string;
  type?:
    | "text"
    | "email"
    | "password"
    | "tel"
    | "number"
    | "date"
    | "time"
    | "select"
    | "textarea"
    | "chips"
    | "file"
    | "checkbox"
    | "rating";
  options?: string[];
  optionsFor?: (all: Record<string, any>) => string[];
  required?: boolean;
  placeholder?: string;
  help?: string;
  rows?: number;
  full?: boolean;
  min?: number;
  minLength?: number;
  disabled?: boolean;
  show?: (all: Record<string, any>) => boolean;
  validate?: (v: any, all: Record<string, any>) => string | undefined;
};

export function useForm(fields: Field[], initial: Record<string, any> = {}) {
  const init = () => {
    const o: Record<string, any> = {};
    fields.forEach((f) => {
      o[f.name] =
        initial[f.name] ??
        (f.type === "chips" || f.type === "file"
          ? []
          : f.type === "checkbox"
            ? false
            : f.type === "rating"
              ? 0
              : f.type === "select"
                ? (f.options?.[0] ?? "")
                : "");
    });
    return o;
  };
  const [values, setValues] = useState<Record<string, any>>(init);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const set = (name: string, v: any) => {
    setValues((s) => ({ ...s, [name]: v }));
    setErrors((e) => {
      if (!e[name]) return e;
      const { [name]: _drop, ...rest } = e;
      return rest;
    });
  };
  const validate = () => {
    const e: Record<string, string> = {};
    fields.forEach((f) => {
      if (f.show && !f.show(values)) return;
      const v = values[f.name];
      const empty = Array.isArray(v)
        ? v.length === 0
        : typeof v === "string"
          ? v.trim() === ""
          : f.type === "checkbox"
            ? !v
            : f.type === "rating"
              ? !v
              : v === undefined || v === null;
      if (f.required && empty) e[f.name] = `${f.label} is required.`;
      else if (!empty && f.type === "email" && !/^\S+@\S+\.\S+$/.test(v))
        e[f.name] = "Enter a valid email address.";
      else if (!empty && f.minLength && String(v).length < f.minLength)
        e[f.name] = `${f.label} must be at least ${f.minLength} characters.`;
      else if (!empty && f.type === "number" && f.min !== undefined && Number(v) < f.min)
        e[f.name] = `${f.label} must be at least ${f.min}.`;
      else if (!empty && f.validate) {
        const m = f.validate(v, values);
        if (m) e[f.name] = m;
      }
    });
    setErrors(e);
    return Object.keys(e).length === 0;
  };
  return { values, set, errors, validate, setValues, setErrors };
}

export function FieldInput({
  f,
  value,
  error,
  onChange,
  all,
}: {
  f: Field;
  value: any;
  error?: string;
  onChange: (v: any) => void;
  all: Record<string, any>;
}) {
  const id = `f-${f.name}`;
  const options = f.optionsFor ? f.optionsFor(all) : f.options || [];
  const bad = error ? "invalid" : "";
  let control: ReactNode;
  switch (f.type) {
    case "select":
      control = (
        <select
          id={id}
          className={bad}
          value={value}
          disabled={f.disabled}
          onChange={(e) => onChange(e.target.value)}
        >
          {!options.includes(value) && <option value="">{f.placeholder || "Select…"}</option>}
          {options.map((o) => (
            <option key={o}>{o}</option>
          ))}
        </select>
      );
      break;
    case "textarea":
      control = (
        <textarea
          id={id}
          className={bad}
          rows={f.rows || 4}
          value={value}
          placeholder={f.placeholder}
          disabled={f.disabled}
          onChange={(e) => onChange(e.target.value)}
        />
      );
      break;
    case "chips":
      control = (
        <div className="chip-select">
          {options.map((o) => {
            const on = (value as string[]).includes(o);
            return (
              <button
                key={o}
                type="button"
                className={on ? "on" : ""}
                onClick={() =>
                  onChange(on ? (value as string[]).filter((x) => x !== o) : [...value, o])
                }
              >
                {on && <Check size={12} />}
                {o}
              </button>
            );
          })}
        </div>
      );
      break;
    case "file":
      control = (
        <div className="file-field">
          <label className="file-drop">
            <Paperclip size={16} />
            <span>Click to choose files</span>
            <input
              id={id}
              type="file"
              multiple
              onChange={(e) =>
                onChange([
                  ...(value as string[]),
                  ...Array.from(e.target.files || []).map((x) => x.name),
                ])
              }
            />
          </label>
          {(value as string[]).length > 0 && (
            <ul>
              {(value as string[]).map((n, i) => (
                <li key={n + i}>
                  <Paperclip size={13} />
                  {n}
                  <button
                    type="button"
                    onClick={() => onChange((value as string[]).filter((_, j) => j !== i))}
                    aria-label={`Remove ${n}`}
                  >
                    <X size={13} />
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      );
      break;
    case "checkbox":
      control = (
        <label className="check">
          <input
            id={id}
            type="checkbox"
            checked={!!value}
            onChange={(e) => onChange(e.target.checked)}
          />
          <span>{f.placeholder || f.label}</span>
        </label>
      );
      break;
    case "rating":
      control = <Rating value={value} onChange={onChange} />;
      break;
    default:
      control = (
        <input
          id={id}
          className={bad}
          type={f.type || "text"}
          value={value}
          min={f.min}
          placeholder={f.placeholder}
          disabled={f.disabled}
          onChange={(e) => onChange(e.target.value)}
        />
      );
  }
  return (
    <div
      className={cx(
        "field",
        (f.full || f.type === "textarea" || f.type === "chips" || f.type === "file") &&
          "field--full",
      )}
    >
      {f.type !== "checkbox" && (
        <label htmlFor={id}>
          {f.label}
          {f.required && <em>*</em>}
        </label>
      )}
      {control}
      {error ? <small className="field__error">{error}</small> : f.help && <small>{f.help}</small>}
    </div>
  );
}

export function FormFields({
  fields,
  form,
}: {
  fields: Field[];
  form: ReturnType<typeof useForm>;
}) {
  return (
    <div className="form-grid">
      {fields
        .filter((f) => !f.show || f.show(form.values))
        .map((f) => (
          <FieldInput
            key={f.name}
            f={f}
            value={form.values[f.name]}
            error={form.errors[f.name]}
            all={form.values}
            onChange={(v) => form.set(f.name, v)}
          />
        ))}
    </div>
  );
}

export function FormModal({
  title,
  subtitle,
  intro,
  fields,
  initial,
  submitLabel = "Save",
  danger,
  size = "md",
  onSubmit,
  onClose,
}: {
  title: string;
  subtitle?: string;
  intro?: ReactNode;
  fields: Field[];
  initial?: Record<string, any>;
  submitLabel?: string;
  danger?: boolean;
  size?: "sm" | "md" | "lg" | "xl";
  onSubmit: (v: Record<string, any>) => string | void;
  onClose: () => void;
}) {
  const form = useForm(fields, initial);
  const [err, setErr] = useState("");
  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.validate()) {
      setErr("Please correct the highlighted fields.");
      return;
    }
    const r = onSubmit(form.values);
    if (typeof r === "string") {
      setErr(r);
      return;
    }
    onClose();
  };
  return (
    <Modal title={title} subtitle={subtitle} size={size} onClose={onClose}>
      <form onSubmit={submit} noValidate>
        {intro && <div className="modal__intro">{intro}</div>}
        <FormFields fields={fields} form={form} />
        {err && (
          <div className="form-alert" role="alert">
            <CircleAlert size={15} />
            {err}
          </div>
        )}
        <div className="modal__actions">
          <button type="button" className="btn btn--ghost" onClick={onClose}>
            Cancel
          </button>
          <button type="submit" className={cx("btn", danger ? "btn--danger" : "btn--primary")}>
            {submitLabel}
          </button>
        </div>
      </form>
    </Modal>
  );
}

/* ---------- Data table ---------- */
export type Col<T> = {
  key: string;
  label: string;
  render: (r: T) => ReactNode;
  sort?: (r: T) => string | number;
  text?: (r: T) => string;
  className?: string;
};
export type FilterDef<T> = {
  key: string;
  label: string;
  options: string[];
  match: (r: T, v: string) => boolean;
};

export function DataTable<T extends { id: string }>({
  rows,
  cols,
  searchText,
  searchPlaceholder = "Search…",
  filters = [],
  pageSize = 8,
  onRowClick,
  bulk,
  exportName = "export",
  extra,
  emptyTitle = "No records found",
  emptyText = "Try adjusting your search or filters.",
  defaultSort,
}: {
  rows: T[];
  cols: Col<T>[];
  searchText?: (r: T) => string;
  searchPlaceholder?: string;
  filters?: FilterDef<T>[];
  pageSize?: number;
  onRowClick?: (r: T) => void;
  bulk?: { label: string; icon?: LucideIcon; onClick: (ids: string[]) => void }[];
  exportName?: string;
  extra?: ReactNode;
  emptyTitle?: string;
  emptyText?: string;
  defaultSort?: { key: string; dir: "asc" | "desc" };
}) {
  const { toast } = useStore();
  const [q, setQ] = useState("");
  const [fv, setFv] = useState<Record<string, string>>({});
  const [sort, setSort] = useState(defaultSort || { key: "", dir: "asc" as "asc" | "desc" });
  const [page, setPage] = useState(1);
  const [sel, setSel] = useState<Set<string>>(new Set());
  const [exportOpen, setExportOpen] = useState(false);
  const [showFilters, setShowFilters] = useState(false);
  const filterRef = useRef<HTMLDivElement>(null);
  useExclusive(exportOpen, () => setExportOpen(false));
  useExclusive(showFilters, () => setShowFilters(false));
  useEffect(() => {
    if (!showFilters) return;
    const h = (e: MouseEvent) =>
      !filterRef.current?.contains(e.target as Node) && setShowFilters(false);
    document.addEventListener("mousedown", h);
    return () => document.removeEventListener("mousedown", h);
  }, [showFilters]);

  const data = useMemo(() => {
    let r = rows.filter((row) => {
      if (q && searchText && !searchText(row).toLowerCase().includes(q.toLowerCase())) return false;
      return filters.every(
        (f) => !fv[f.key] || fv[f.key].startsWith("All") || f.match(row, fv[f.key]),
      );
    });
    const col = cols.find((c) => c.key === sort.key);
    if (col?.sort) {
      const g = col.sort;
      r = [...r].sort((a, b) => {
        const x = g(a);
        const y = g(b);
        const c =
          typeof x === "number" && typeof y === "number"
            ? x - y
            : String(x).localeCompare(String(y));
        return sort.dir === "asc" ? c : -c;
      });
    }
    return r;
  }, [rows, q, fv, sort, cols, filters, searchText]);

  const activeFilters = Object.values(fv).filter((v) => v && !v.startsWith("All")).length;
  const pages = Math.max(1, Math.ceil(data.length / pageSize));
  const cur = Math.min(page, pages);
  const slice = data.slice((cur - 1) * pageSize, cur * pageSize);
  const allOnPage = slice.length > 0 && slice.every((r) => sel.has(r.id));
  const exportCols = cols.filter((c) => c.key !== "actions" && c.key !== "select");
  const cell = (c: Col<T>, r: T) => c.text?.(r) ?? String(c.sort?.(r) ?? "");

  const doExport = (kind: "csv" | "xls" | "pdf") => {
    setExportOpen(false);
    const headers = exportCols.map((c) => c.label);
    const body = data.map((r) => exportCols.map((c) => cell(c, r)));
    if (kind === "csv")
      download(`${exportName}.csv`, "text/csv;charset=utf-8", toCSV(headers, body));
    else if (kind === "xls")
      download(`${exportName}.xls`, "application/vnd.ms-excel", toXLS(headers, body));
    toast(
      kind === "pdf"
        ? `PDF report "${exportName}.pdf" generated (${data.length} records). Simulated download in this prototype.`
        : `${kind === "csv" ? "CSV" : "Excel"} file "${exportName}.${kind}" downloaded (${data.length} records).`,
      kind === "pdf" ? "info" : "success",
    );
  };

  return (
    <div className="table-card">
      <div className="table-toolbar">
        {searchText && (
          <div className="search">
            <Search size={15} />
            <input
              value={q}
              placeholder={searchPlaceholder}
              onChange={(e) => {
                setQ(e.target.value);
                setPage(1);
              }}
              aria-label="Search records"
            />
            {q && (
              <button onClick={() => setQ("")} aria-label="Clear search">
                <X size={14} />
              </button>
            )}
          </div>
        )}
        <div className="table-toolbar__right">
          {filters.length > 0 && (
            <div className="filter-wrap" ref={filterRef}>
              <button
                className={cx("btn btn--secondary btn--sm", showFilters && "btn--active")}
                aria-expanded={showFilters}
                onClick={() => setShowFilters(!showFilters)}
              >
                <Filter size={14} /> Filters
                {activeFilters > 0 && <i className="filter-count">{activeFilters}</i>}
              </button>
              {showFilters && (
                <div className="filter-pop" role="dialog" aria-label="Filters">
                  {filters.map((f) => (
                    <label key={f.key}>
                      <span>{f.label}</span>
                      <select
                        value={fv[f.key] || f.options[0]}
                        onChange={(e) => {
                          setFv({ ...fv, [f.key]: e.target.value });
                          setPage(1);
                        }}
                      >
                        {f.options.map((o) => (
                          <option key={o}>{o}</option>
                        ))}
                      </select>
                    </label>
                  ))}
                  <div className="filter-pop__foot">
                    <button
                      className="btn btn--ghost btn--sm"
                      disabled={activeFilters === 0 && !q}
                      onClick={() => {
                        setFv({});
                        setQ("");
                        setPage(1);
                      }}
                    >
                      Reset filters
                    </button>
                    <button
                      className="btn btn--primary btn--sm"
                      onClick={() => setShowFilters(false)}
                    >
                      Done
                    </button>
                  </div>
                </div>
              )}
            </div>
          )}
          {extra}
          <div className="dropdown">
            <button
              className="btn btn--secondary btn--sm"
              onClick={() => setExportOpen(!exportOpen)}
            >
              <Download size={14} /> Export
            </button>
            {exportOpen && (
              <>
                <div className="menu-catcher" onClick={() => setExportOpen(false)} />
                <div className="dropdown__menu">
                  <button onClick={() => doExport("pdf")}>
                    <FileText size={15} /> Export PDF
                  </button>
                  <button onClick={() => doExport("xls")}>
                    <FileSpreadsheet size={15} /> Export Excel
                  </button>
                  <button onClick={() => doExport("csv")}>
                    <Download size={15} /> Export CSV
                  </button>
                </div>
              </>
            )}
          </div>
        </div>
      </div>
      {bulk && sel.size > 0 && (
        <div className="bulk-bar">
          <b>{sel.size} selected</b>
          {bulk.map((b) => (
            <button
              key={b.label}
              className="btn btn--secondary btn--sm"
              onClick={() => {
                b.onClick([...sel]);
                setSel(new Set());
              }}
            >
              {b.icon && <b.icon size={14} />} {b.label}
            </button>
          ))}
          <button className="btn btn--ghost btn--sm" onClick={() => setSel(new Set())}>
            Clear selection
          </button>
        </div>
      )}
      <div className="table-scroll">
        <table>
          <thead>
            <tr>
              {bulk && (
                <th className="col-select">
                  <input
                    type="checkbox"
                    checked={allOnPage}
                    onChange={(e) => {
                      const n = new Set(sel);
                      slice.forEach((r) => (e.target.checked ? n.add(r.id) : n.delete(r.id)));
                      setSel(n);
                    }}
                    aria-label="Select all on page"
                  />
                </th>
              )}
              {cols.map((c) => (
                <th key={c.key} className={c.className}>
                  {c.sort ? (
                    <button
                      className="th-sort"
                      onClick={() =>
                        setSort({
                          key: c.key,
                          dir: sort.key === c.key && sort.dir === "asc" ? "desc" : "asc",
                        })
                      }
                    >
                      {c.label}
                      {sort.key === c.key ? (
                        sort.dir === "asc" ? (
                          <ArrowUp size={12} />
                        ) : (
                          <ArrowDown size={12} />
                        )
                      ) : (
                        <ArrowUpDown size={12} />
                      )}
                    </button>
                  ) : (
                    c.label
                  )}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {slice.map((r) => (
              <tr
                key={r.id}
                className={cx(onRowClick && "clickable", sel.has(r.id) && "selected")}
                onClick={() => onRowClick?.(r)}
              >
                {bulk && (
                  <td className="col-select" onClick={(e) => e.stopPropagation()}>
                    <input
                      type="checkbox"
                      checked={sel.has(r.id)}
                      onChange={(e) => {
                        const n = new Set(sel);
                        e.target.checked ? n.add(r.id) : n.delete(r.id);
                        setSel(n);
                      }}
                      aria-label="Select row"
                    />
                  </td>
                )}
                {cols.map((c) => (
                  <td key={c.key} className={c.className}>
                    {c.render(r)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
        {data.length === 0 && <Empty title={emptyTitle} text={emptyText} />}
      </div>
      <div className="pagination">
        <span>
          {data.length === 0
            ? "0 records"
            : `Showing ${(cur - 1) * pageSize + 1}–${Math.min(cur * pageSize, data.length)} of ${data.length}`}
        </span>
        <div>
          <button disabled={cur <= 1} onClick={() => setPage(cur - 1)} aria-label="Previous page">
            <ChevronLeft size={15} />
          </button>
          {Array.from({ length: pages }, (_, i) => i + 1)
            .filter((p) => p === 1 || p === pages || Math.abs(p - cur) <= 1)
            .map((p, i, a) => (
              <span key={p} className="pagination__num">
                {i > 0 && p - a[i - 1] > 1 && <em>…</em>}
                <button className={p === cur ? "active" : ""} onClick={() => setPage(p)}>
                  {p}
                </button>
              </span>
            ))}
          <button disabled={cur >= pages} onClick={() => setPage(cur + 1)} aria-label="Next page">
            <ChevronRight size={15} />
          </button>
        </div>
      </div>
    </div>
  );
}

/* ---------- Charts ---------- */
export const COLORS = ["#2563eb", "#16a34a", "#f59e0b", "#dc2626", "#7c3aed", "#0891b2", "#64748b"];

const niceMax = (v: number) => {
  if (v <= 5) return 5;
  const p = Math.pow(10, Math.floor(Math.log10(v)));
  return Math.ceil(v / p) * p;
};

export function Legend({
  items,
}: {
  items: { name: string; color: string; value?: string | number }[];
}) {
  return (
    <div className="legend">
      {items.map((i) => (
        <span key={i.name}>
          <i style={{ background: i.color }} />
          {i.name}
          {i.value !== undefined && <b>{i.value}</b>}
        </span>
      ))}
    </div>
  );
}

export function BarChart({
  labels,
  series,
  height = 220,
}: {
  labels: string[];
  series: { name: string; color: string; values: number[] }[];
  height?: number;
}) {
  const W = 620;
  const L = 34;
  const B = 24;
  const T = 8;
  const max = niceMax(Math.max(1, ...series.flatMap((s) => s.values)));
  const ph = height - B - T;
  const gw = (W - L) / labels.length;
  const bw = Math.min(26, (gw * 0.68) / series.length);
  return (
    <div className="chart">
      <svg viewBox={`0 0 ${W} ${height}`} role="img" aria-label="Bar chart">
        {[0, 1, 2, 3, 4].map((i) => {
          const y = T + (ph * i) / 4;
          return (
            <g key={i}>
              <line x1={L} x2={W} y1={y} y2={y} stroke="#e8edf3" />
              <text x={L - 6} y={y + 4} textAnchor="end" fontSize="10" fill="#94a3b8">
                {Math.round(max - (max * i) / 4)}
              </text>
            </g>
          );
        })}
        {labels.map((l, i) => (
          <g key={l + i}>
            {series.map((s, j) => {
              const h = (s.values[i] / max) * ph;
              const x = L + gw * i + gw / 2 - (bw * series.length) / 2 + bw * j;
              return (
                <rect
                  key={s.name}
                  x={x}
                  y={T + ph - h}
                  width={bw - 2}
                  height={Math.max(h, 0)}
                  rx="3"
                  fill={s.color}
                >
                  <title>{`${s.name} – ${l}: ${s.values[i]}`}</title>
                </rect>
              );
            })}
            <text
              x={L + gw * i + gw / 2}
              y={height - 7}
              textAnchor="middle"
              fontSize="10.5"
              fill="#64748b"
            >
              {l}
            </text>
          </g>
        ))}
      </svg>
      {series.length > 1 && (
        <Legend items={series.map((s) => ({ name: s.name, color: s.color }))} />
      )}
    </div>
  );
}

export function LineChart({
  labels,
  series,
  height = 220,
}: {
  labels: string[];
  series: { name: string; color: string; values: number[] }[];
  height?: number;
}) {
  const W = 620;
  const L = 34;
  const B = 24;
  const T = 10;
  const max = niceMax(Math.max(1, ...series.flatMap((s) => s.values)));
  const ph = height - B - T;
  const step = (W - L - 16) / Math.max(labels.length - 1, 1);
  const pt = (v: number, i: number) => `${L + 8 + step * i},${T + ph - (v / max) * ph}`;
  return (
    <div className="chart">
      <svg viewBox={`0 0 ${W} ${height}`} role="img" aria-label="Line chart">
        {[0, 1, 2, 3, 4].map((i) => {
          const y = T + (ph * i) / 4;
          return (
            <g key={i}>
              <line x1={L} x2={W} y1={y} y2={y} stroke="#e8edf3" />
              <text x={L - 6} y={y + 4} textAnchor="end" fontSize="10" fill="#94a3b8">
                {Math.round(max - (max * i) / 4)}
              </text>
            </g>
          );
        })}
        {series.map((s, si) => (
          <g key={s.name}>
            {si === 0 && (
              <polygon
                points={`${L + 8},${T + ph} ${s.values.map(pt).join(" ")} ${L + 8 + step * (labels.length - 1)},${T + ph}`}
                fill={s.color}
                opacity="0.08"
              />
            )}
            <polyline
              points={s.values.map(pt).join(" ")}
              fill="none"
              stroke={s.color}
              strokeWidth="2.4"
              strokeLinejoin="round"
              strokeLinecap="round"
            />
            {s.values.map((v, i) => (
              <circle
                key={i}
                cx={L + 8 + step * i}
                cy={T + ph - (v / max) * ph}
                r="3.2"
                fill="#fff"
                stroke={s.color}
                strokeWidth="2"
              >
                <title>{`${s.name} – ${labels[i]}: ${v}`}</title>
              </circle>
            ))}
          </g>
        ))}
        {labels.map((l, i) =>
          labels.length > 10 && i % 2 ? null : (
            <text
              key={l + i}
              x={L + 8 + step * i}
              y={height - 7}
              textAnchor="middle"
              fontSize="10.5"
              fill="#64748b"
            >
              {l}
            </text>
          ),
        )}
      </svg>
      {series.length > 1 && (
        <Legend items={series.map((s) => ({ name: s.name, color: s.color }))} />
      )}
    </div>
  );
}

export function Donut({
  data,
  center,
  label = "Total",
}: {
  data: { name: string; value: number; color?: string }[];
  center?: string | number;
  label?: string;
}) {
  const total = data.reduce((a, b) => a + b.value, 0) || 1;
  const R = 52;
  const C = 2 * Math.PI * R;
  let off = 0;
  return (
    <div className="donut">
      <svg viewBox="0 0 140 140" role="img" aria-label="Distribution chart">
        <circle cx="70" cy="70" r={R} fill="none" stroke="#eef2f6" strokeWidth="18" />
        {data.map((d, i) => {
          const len = (d.value / total) * C;
          const el = (
            <circle
              key={d.name}
              cx="70"
              cy="70"
              r={R}
              fill="none"
              stroke={d.color || COLORS[i % COLORS.length]}
              strokeWidth="18"
              strokeDasharray={`${len} ${C - len}`}
              strokeDashoffset={-off}
              transform="rotate(-90 70 70)"
            >
              <title>{`${d.name}: ${d.value}`}</title>
            </circle>
          );
          off += len;
          return el;
        })}
        <text x="70" y="68" textAnchor="middle" fontSize="22" fontWeight="800" fill="#1e293b">
          {center ?? total}
        </text>
        <text x="70" y="85" textAnchor="middle" fontSize="10" fill="#64748b">
          {label}
        </text>
      </svg>
      <Legend
        items={data.map((d, i) => ({
          name: d.name,
          color: d.color || COLORS[i % COLORS.length],
          value: d.value,
        }))}
      />
    </div>
  );
}

export function HBars({
  data,
  max,
  suffix = "",
}: {
  data: { label: string; value: number; color?: string; note?: string }[];
  max?: number;
  suffix?: string;
}) {
  const m = max ?? Math.max(1, ...data.map((d) => d.value));
  return (
    <div className="hbars">
      {data.map((d, i) => (
        <div key={d.label}>
          <span>
            {d.label}
            <b>
              {d.value}
              {suffix}
              {d.note && <small> {d.note}</small>}
            </b>
          </span>
          <div>
            <i
              style={{
                width: `${Math.min(100, (d.value / m) * 100)}%`,
                background: d.color || COLORS[i % COLORS.length],
              }}
            />
          </div>
        </div>
      ))}
    </div>
  );
}

export function Timeline({ events }: { events: { time: string; actor: string; text: string }[] }) {
  return (
    <ol className="timeline">
      {events.map((e, i) => (
        <li key={i} className={i === events.length - 1 ? "latest" : ""}>
          <i />
          <div>
            <b>{e.text}</b>
            <small>
              {e.actor} ·{" "}
              {new Date(e.time).toLocaleString("en-US", {
                month: "short",
                day: "numeric",
                hour: "numeric",
                minute: "2-digit",
              })}
            </small>
          </div>
        </li>
      ))}
    </ol>
  );
}

export function ReportTable({
  headers,
  rows,
  name,
  pageSize = 8,
}: {
  headers: string[];
  rows: (string | number)[][];
  name: string;
  pageSize?: number;
}) {
  const items = rows.map((r, i) => ({ id: String(i), cells: r }));
  const cols: Col<(typeof items)[number]>[] = headers.map((h, i) => ({
    key: `c${i}`,
    label: h,
    sort: (r) => r.cells[i],
    text: (r) => String(r.cells[i]),
    render: (r) => <>{r.cells[i]}</>,
  }));
  return (
    <DataTable
      rows={items}
      cols={cols}
      exportName={name}
      pageSize={pageSize}
      searchText={(r) => r.cells.join(" ")}
      searchPlaceholder="Search this report…"
    />
  );
}
