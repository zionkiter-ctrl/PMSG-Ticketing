import { useEffect, useRef, useState } from "react";
import {
  ArrowLeft,
  ArrowRight,
  Building2,
  Check,
  ChevronDown,
  Loader2,
  Eye,
  EyeOff,
  Headphones,
  KeyRound,
  Lock,
  MailCheck,
  ShieldCheck,
  User,
} from "lucide-react";
import designCoordinatesLogo from "../assets/design-coordinates-logo.png";
import { useStore } from "../store";
import type { Role, Unit } from "../types";
import { UNITS } from "../seed";
import { cx } from "../lib";
import { FormFields, useExclusive, useForm, type Field } from "../ui";

type LoginRole = "employee" | "itg" | "itg-support" | "ccg-support";

const ROLES: { id: LoginRole; label: string; icon: typeof User; sub: string; direct?: boolean }[] =
  [
    { id: "employee", label: "EMPLOYEE", icon: User, sub: "Submit and track tickets" },
    { id: "itg", label: "IT MANAGER/ADMIN", icon: ShieldCheck, sub: "Administer the system" },
    {
      id: "itg-support",
      label: "ITG SUPPORT",
      icon: Headphones,
      sub: "Resolve ITG support tickets",
    },
    {
      id: "ccg-support",
      label: "CCG SUPPORT",
      icon: Building2,
      sub: "Open the CCG support dashboard",
      direct: true,
    },
  ];

const UNIT_LIST: Unit[] = ["ITG", "CCG", "TSG", "IMS"];

function DepartmentSelect({
  value,
  onChange,
  error,
}: {
  value: Unit | "";
  onChange: (u: Unit) => void;
  error?: string;
}) {
  const [open, setOpen] = useState(false);
  const [hi, setHi] = useState(0);
  useExclusive(open, () => setOpen(false));
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const close = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, []);
  const choose = (u: Unit) => {
    onChange(u);
    setOpen(false);
  };
  const key = (e: React.KeyboardEvent) => {
    if (e.key === "ArrowDown") {
      e.preventDefault();
      setOpen(true);
      setHi((hi + 1) % 4);
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setOpen(true);
      setHi((hi + 3) % 4);
    } else if (e.key === "Enter" && open) {
      e.preventDefault();
      choose(UNIT_LIST[hi]);
    } else if (e.key === "Escape") setOpen(false);
  };
  return (
    <div className="field">
      <label id="dept-label">Select Your Department</label>
      <div className="dept-select" ref={ref}>
        <button
          type="button"
          id="department"
          className={cx(
            "dept-select__btn",
            open && "open",
            error && "invalid",
            value && "has-value",
          )}
          aria-haspopup="listbox"
          aria-expanded={open}
          aria-labelledby="dept-label"
          onClick={() => setOpen(!open)}
          onKeyDown={key}
        >
          <Building2 size={16} />
          {value ? (
            <span className="dept-select__val">
              <i style={{ background: UNITS[value].color }} />
              {UNITS[value].label}
            </span>
          ) : (
            <span className="dept-select__ph">Select Your Department</span>
          )}
          <ChevronDown size={17} className="dept-select__chev" />
        </button>
        {open && (
          <ul className="dept-select__menu" role="listbox" aria-labelledby="dept-label">
            {UNIT_LIST.map((u, i) => (
              <li
                key={u}
                role="option"
                aria-selected={value === u}
                className={cx(value === u && "selected", hi === i && "hover")}
                onMouseEnter={() => setHi(i)}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => choose(u)}
              >
                <i style={{ background: UNITS[u].color }} />
                <span>{UNITS[u].label}</span>
                {value === u && <Check size={16} />}
              </li>
            ))}
          </ul>
        )}
      </div>
      {error && <small className="field__error">{error}</small>}
    </div>
  );
}

export function Login() {
  const { login, db, toast } = useStore();
  const [mode, setMode] = useState<"login" | "forgot" | "sent" | "reset">("login");
  const [role, setRole] = useState<LoginRole>("employee");
  const [email, setEmail] = useState(db.profiles.employee.email);
  const [password, setPassword] = useState("");
  const [show, setShow] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [fails, setFails] = useState(0);
  const [unit, setUnit] = useState<Unit | "">("");
  const [loading, setLoading] = useState(false);

  const authRole = (r: LoginRole): Role =>
    r === "itg" ? "itg" : r === "employee" ? "employee" : "support";

  const pick = (r: LoginRole) => {
    setRole(r);
    setEmail(db.profiles[authRole(r)].email);
    setPassword("");
    setErrors({});
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (loading) return;
    const err: Record<string, string> = {};
    if (!email.trim()) err.email = "Email is required.";
    else if (!/^\S+@\S+\.\S+$/.test(email)) err.email = "Enter a valid email address.";
    if (!password) err.password = "Password is required.";
    else if (password.length < 8) err.password = "Password must be at least 8 characters.";
    if (role === "employee" && !unit) err.unit = "Please select your department";
    if (fails >= 5)
      err.form = "Too many failed attempts. This account is temporarily locked (simulated).";
    else if (
      !err.email &&
      !err.password &&
      email.toLowerCase() !== db.profiles[authRole(role)].email.toLowerCase()
    ) {
      err.form = "Incorrect email or password for the selected role.";
      setFails(fails + 1);
    }
    setErrors(err);
    if (Object.keys(err).length === 0) {
      setLoading(true);
      const nextRole = authRole(role);
      const nextUnit: Unit = role === "employee" ? (unit as Unit) : "ITG";
      setTimeout(() => login(nextRole, nextUnit), 900);
    }
  };

  const recoveryFields: Field[] = [
    {
      name: "email",
      label: "Work email",
      type: "email",
      required: true,
      placeholder: "name@dci.com.ph",
    },
  ];
  const resetFields: Field[] = [
    {
      name: "code",
      label: "6-digit reset code",
      required: true,
      minLength: 6,
      placeholder: "123456",
      validate: (v) => (/^\d{6}$/.test(v) ? undefined : "Code must be 6 digits."),
    },
    {
      name: "password",
      label: "New password",
      type: "password",
      required: true,
      minLength: db.settings.passwordMinLength,
      help: `At least ${db.settings.passwordMinLength} characters.`,
    },
    {
      name: "confirm",
      label: "Confirm new password",
      type: "password",
      required: true,
      validate: (v, a) => (v !== a.password ? "Passwords do not match." : undefined),
    },
  ];
  const recovery = useForm(recoveryFields, { email });
  const reset = useForm(resetFields);

  return (
    <main className="login-shell">
      <section className="login-booklet">
        <aside className="login-brand">
          <img
            className="login-company-logo"
            src={designCoordinatesLogo}
            alt="Design Coordinates, Inc."
          />
          <div>
            <p className="login-kicker">Corporate IT Service Management</p>
            <h1>
              PMSG
              <br />
              TICKETING
              <br />
              SYSTEM
            </h1>
            <div className="login-tagline">
              <span>PEOPLE.</span>
              <span>PIONEER.</span>
              <span>PERFORM.</span>
            </div>
          </div>
          <p className="login-note">
            One platform for incidents, service requests, approvals, assignments and IT operations.
          </p>
        </aside>
        <div className="login-form-panel">
          {mode === "login" && (
            <>
              <div className="login-heading">
                <p>SECURE SIGN IN</p>
                <h2>Welcome back</h2>
                <span>Choose your role and sign in to your workspace.</span>
              </div>
              <div className="role-grid" role="radiogroup" aria-label="Select role">
                {ROLES.map((r) => (
                  <button
                    key={r.id}
                    type="button"
                    role="radio"
                    aria-checked={!r.direct && role === r.id}
                    className={cx(!r.direct && role === r.id && "active")}
                    onClick={() => (r.direct ? login("support", "CCG") : pick(r.id))}
                  >
                    <r.icon size={17} />
                    <b>{r.label}</b>
                    <small>{r.sub}</small>
                  </button>
                ))}
              </div>
              <form className="login-form" onSubmit={submit} noValidate>
                <div className="field">
                  <label htmlFor="email">Username (work email)</label>
                  <input
                    id="email"
                    type="email"
                    className={errors.email ? "invalid" : ""}
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    autoComplete="username"
                  />
                  {errors.email && <small className="field__error">{errors.email}</small>}
                </div>
                <div className="field">
                  <label htmlFor="password">Password</label>
                  <div className="password-input">
                    <input
                      id="password"
                      type={show ? "text" : "password"}
                      className={errors.password ? "invalid" : ""}
                      value={password}
                      placeholder="Enter your password"
                      onChange={(e) => setPassword(e.target.value)}
                      autoComplete="current-password"
                    />
                    <button
                      type="button"
                      onClick={() => setShow(!show)}
                      aria-label={show ? "Hide password" : "Show password"}
                    >
                      {show ? <EyeOff size={16} /> : <Eye size={16} />}
                    </button>
                  </div>
                  {errors.password && <small className="field__error">{errors.password}</small>}
                </div>
                {role === "employee" && (
                  <DepartmentSelect
                    value={unit}
                    onChange={(u) => {
                      setUnit(u);
                      setErrors((x) => ({ ...x, unit: "" }));
                    }}
                    error={errors.unit}
                  />
                )}
                <div className="login-options">
                  <label className="check">
                    <input type="checkbox" defaultChecked /> <span>Remember me</span>
                  </label>
                  <button
                    type="button"
                    className="link-btn"
                    onClick={() => {
                      setMode("forgot");
                      recovery.set("email", email);
                    }}
                  >
                    Forgot password?
                  </button>
                </div>
                {errors.form && (
                  <div className="form-alert" role="alert">
                    {errors.form}
                  </div>
                )}
                <button
                  className={cx(
                    "login-submit",
                    (!email || !password || (role === "employee" && !unit)) && "login-submit--idle",
                    loading && "loading",
                  )}
                  type="submit"
                  disabled={loading}
                  aria-busy={loading}
                >
                  {loading ? (
                    <>
                      <Loader2 size={17} className="spin" /> Signing in…
                    </>
                  ) : (
                    <>
                      Sign in <ArrowRight size={17} />
                    </>
                  )}
                </button>
                <p className="login-hint">
                  Demo prototype: the username is prefilled for each role. Enter any password with 8
                  or more characters{role === "employee" ? ", then choose your department." : "."}
                </p>
              </form>
              <p className="security-note">
                <Lock size={12} /> Protected by enterprise-grade security
              </p>
            </>
          )}
          {mode === "forgot" && (
            <>
              <button className="back-link" onClick={() => setMode("login")}>
                <ArrowLeft size={15} /> Back to sign in
              </button>
              <div className="login-heading">
                <p>PASSWORD RECOVERY</p>
                <h2>Forgot your password?</h2>
                <span>Enter your work email and we will send a reset code.</span>
              </div>
              <form
                className="login-form"
                noValidate
                onSubmit={(e) => {
                  e.preventDefault();
                  if (recovery.validate()) setMode("sent");
                }}
              >
                <FormFields fields={recoveryFields} form={recovery} />
                <button className="login-submit" type="submit">
                  Send reset code <ArrowRight size={17} />
                </button>
              </form>
            </>
          )}
          {mode === "sent" && (
            <>
              <div className="login-done">
                <MailCheck size={34} />
              </div>
              <div className="login-heading center">
                <h2>Check your email</h2>
                <span>
                  We sent a 6-digit reset code to <b>{recovery.values.email}</b>. In this prototype,
                  any 6 digits will work.
                </span>
              </div>
              <div className="login-form">
                <button className="login-submit" onClick={() => setMode("reset")}>
                  Enter reset code <ArrowRight size={17} />
                </button>
                <button
                  className="btn btn--ghost"
                  onClick={() => {
                    toast("A new reset code was sent (simulated).", "info");
                  }}
                >
                  Resend code
                </button>
              </div>
            </>
          )}
          {mode === "reset" && (
            <>
              <button className="back-link" onClick={() => setMode("login")}>
                <ArrowLeft size={15} /> Back to sign in
              </button>
              <div className="login-heading">
                <p>PASSWORD RECOVERY</p>
                <h2>Create a new password</h2>
                <span>Choose a strong password you have not used before.</span>
              </div>
              <form
                className="login-form"
                noValidate
                onSubmit={(e) => {
                  e.preventDefault();
                  if (reset.validate()) {
                    toast("Password updated. Please sign in with your new password.");
                    setMode("login");
                    setPassword("");
                  }
                }}
              >
                <FormFields fields={resetFields} form={reset} />
                <button className="login-submit" type="submit">
                  <KeyRound size={17} /> Update password
                </button>
              </form>
            </>
          )}
        </div>
      </section>
    </main>
  );
}
