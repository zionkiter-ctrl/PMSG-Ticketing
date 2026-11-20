export type Role = "employee" | "pm" | "itg" | "support";

export type Status =
  | "Draft"
  | "Open"
  | "Pending Approval"
  | "Pending Acceptance"
  | "Rejected"
  | "Pending Assignment"
  | "Assigned"
  | "In Progress"
  | "Awaiting User Response"
  | "Escalated"
  | "Resolved"
  | "Closed"
  | "Reopened";

export type Priority = "Critical" | "High" | "Medium" | "Low";
export type Level = "Low" | "Medium" | "High";
export type ApprovalStatus =
  | "Not Required"
  | "Pending"
  | "Approved"
  | "Rejected"
  | "Info Requested";

export type Message = {
  id: string;
  author: string;
  role: "employee" | "pm" | "itg" | "support" | "system";
  text: string;
  time: string;
  internal?: boolean;
  kind?: string;
};

export type TimelineEvent = { time: string; actor: string; text: string };

export type Escalation = {
  level: string;
  reason: string;
  responsible: string;
  date: string;
  target: string;
  status: "Active" | "Resolved";
  history: { time: string; text: string }[];
};

export type Approval = {
  by?: string;
  date?: string;
  comment?: string;
  comments: { by: string; time: string; text: string }[];
};

export type Resolution = {
  rootCause: string;
  category: string;
  description: string;
  troubleshooting: string;
  timeSpent: string;
  resolvedBy: string;
  date: string;
};

export type Ticket = {
  id: string;
  supportGroup?: "ITG SUPPORT" | "CCG SUPPORT";
  subject: string;
  description: string;
  requestType: string;
  category: string;
  subcategory: string;
  department: string;
  location: string;
  priority: Priority;
  impact: Level;
  urgency: Level;
  employee: string;
  pm: string;
  requiresApproval: boolean;
  approvalStatus: ApprovalStatus;
  approval: Approval;
  justification?: string;
  technician: string;
  accepted?: boolean;
  status: Status;
  created: string;
  updated: string;
  assignedDate?: string;
  assignedPosition?: string;
  acceptanceDeadline?: string;
  declinedAssignees?: string[];
  slaDeadline: string | null;
  resolvedAt?: string;
  closedAt?: string;
  messages: Message[];
  timeline: TimelineEvent[];
  attachments: string[];
  resolution?: Resolution;
  escalation?: Escalation;
  csat?: number;
  csatComment?: string;
  related: string[];
  majorIncident?: boolean;
  unit?: string;
  majorUpdates?: { time: string; text: string }[];
};

export type Person = {
  id: string;
  name: string;
  email: string;
  phone: string;
  title: string;
  department: string;
  status: "Active" | "Inactive";
  joined: string;
  manager?: string;
};

export type Tech = Person & {
  skills: string[];
  categories: string[];
  availability: "Available" | "Busy" | "Away";
  supportGroup?: "ITG" | "CCG";
  position?: string;
};

export type Department = {
  id: string;
  code: string;
  name: string;
  head: string;
  pm: string;
  location: string;
  status: "Active" | "Inactive";
};

export type Service = {
  id: string;
  name: string;
  category: string;
  description: string;
  sla: string;
  approval: "Required" | "Not required";
  status: "Active" | "Inactive";
};

export type Category = {
  id: string;
  name: string;
  subcategories: string[];
  status: "Active" | "Inactive";
};

export type Article = {
  id: string;
  title: string;
  category: string;
  body: string;
  author: string;
  status: "Published" | "Draft" | "Pending Review";
  views: number;
  helpful: number;
  updated: string;
};

export type Notice = {
  id: string;
  role: Role;
  text: string;
  time: string;
  read: boolean;
  ticketId?: string;
  kind: string;
};

export type AuditLog = {
  id: string;
  time: string;
  user: string;
  action: string;
  record: string;
  prev: string;
  next: string;
  ip: string;
};

export type SlaPolicy = {
  id: string;
  name: string;
  priority: Priority;
  category: string;
  firstResponse: number;
  resolution: number;
  status: "Active" | "Inactive";
};

export type Backup = {
  id: string;
  time: string;
  size: string;
  type: string;
  status: string;
};

export type Template = {
  id: string;
  event: string;
  recipients: string;
  subject: string;
  body: string;
  inApp: boolean;
  email: boolean;
  status: "Active" | "Inactive";
};

export type Permissions = Record<Role, Record<string, Record<string, boolean>>>;

export type Settings = Record<string, any>;

export type Profile = {
  name: string;
  title: string;
  email: string;
  phone: string;
  department: string;
  prefs: Record<string, boolean>;
};

export type Unit = "ITG" | "CCG" | "TSG" | "IMS";
