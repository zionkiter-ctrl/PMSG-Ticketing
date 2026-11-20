import type {
  Article,
  AuditLog,
  Backup,
  Category,
  Department,
  Level,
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
import { isoAgo, isoIn, pad, uid } from "./lib";

export const ME = {
  employee: "Mia Santos",
  pm: "Carlos Mendoza",
  itg: "Rafael Villanueva",
  support: "Adrian Cruz",
};
export const ME_DEPT = "Project Management";

export const DEPT_NAMES = [
  "Project Management",
  "Construction",
  "Finance",
  "Human Resources",
  "Operations",
  "Procurement",
  "Engineering",
];
export const APPROVAL_TYPES = ["Access Request", "Equipment Request", "Change Request"];
export const REQUEST_TYPES = [
  "Incident",
  "Service Request",
  "Access Request",
  "Equipment Request",
  "Change Request",
  "IT Consultation",
];
export const LOCATIONS = [
  "Makati Head Office",
  "Ortigas Project Site",
  "Cebu Office",
  "Davao Field Office",
  "Remote / Work from home",
];
export const SKILLS = [
  "Networking",
  "Hardware repair",
  "Windows & Microsoft 365",
  "Cybersecurity",
  "Printers & peripherals",
  "ERP / Applications",
  "Identity & access",
  "Email systems",
  "Mobile devices",
];

const pmNames: Record<string, string> = {
  "Project Management": "Carlos Mendoza",
  Construction: "Elena Ramos",
  Finance: "Victor Tan",
  "Human Resources": "Grace Lim",
  Operations: "Jorge Dela Cruz",
  Procurement: "Patricia Go",
  Engineering: "Samuel Ong",
};

const slug = (n: string) => n.toLowerCase().replace(/[^a-z]+/g, ".");
const person = (
  i: number,
  name: string,
  department: string,
  title: string,
  extra: Partial<Person> = {},
): Person => ({
  id: `EMP-${pad(i, 3)}`,
  name,
  email: `${slug(name)}@dci.com.ph`,
  phone: `+63 917 ${String(300 + i * 7).padStart(3, "0")} ${String(1000 + i * 131).slice(0, 4)}`,
  title,
  department,
  status: "Active",
  joined: `${2017 + (i % 8)}-0${(i % 9) + 1}-1${i % 9}`,
  manager: pmNames[department],
  ...extra,
});

export const seedEmployees: Person[] = [
  person(1, "Mia Santos", "Project Management", "Project Coordinator"),
  person(2, "Rhea Villar", "Project Management", "Document Controller"),
  person(3, "Jun Navarro", "Project Management", "Project Engineer"),
  person(4, "Daniel Lim", "Construction", "Site Supervisor"),
  person(5, "Camille Tan", "Finance", "Senior Accountant"),
  person(6, "Isabel Cruz", "Finance", "Finance Analyst"),
  person(7, "Ana Dizon", "Human Resources", "HR Officer"),
  person(8, "Paolo Reyes", "Operations", "Operations Lead"),
  person(9, "Hector Bueno", "Operations", "Facilities Officer"),
  person(10, "Liza Bautista", "Procurement", "Procurement Specialist"),
  person(11, "Ramon Uy", "Engineering", "Design Engineer"),
  person(12, "Tessa Alonzo", "Engineering", "BIM Coordinator"),
  person(13, "Kevin Soriano", "Construction", "Quantity Surveyor"),
  person(14, "Dina Flores", "Human Resources", "Recruitment Lead"),
  person(15, "Mark Tolentino", "Operations", "Logistics Planner", { status: "Inactive" }),
];

export const seedPMs: Person[] = DEPT_NAMES.map((d, i) =>
  person(100 + i, pmNames[d], d, "People Manager", { manager: "Rafael Villanueva" }),
);

const tech = (
  i: number,
  name: string,
  skills: string[],
  categories: string[],
  availability: Tech["availability"],
  supportGroup: Tech["supportGroup"] = "ITG",
  position = "IT Support Specialist",
): Tech => ({
  ...person(
    200 + i,
    name,
    supportGroup === "CCG" ? "Cost Control" : "Information Technology",
    position,
    {
      manager: "Rafael Villanueva",
    },
  ),
  id: `ITS-${pad(i, 3)}`,
  skills,
  categories,
  availability,
  supportGroup,
  position,
});

export const seedTechs: Tech[] = [
  tech(1, "Adrian Cruz", ["Networking", "Cybersecurity"], ["Network", "Security"], "Available"),
  tech(
    2,
    "Nina Valdez",
    ["Hardware repair", "Printers & peripherals"],
    ["Hardware", "Printer"],
    "Busy",
  ),
  tech(
    3,
    "Leo Garcia",
    ["Windows & Microsoft 365", "Email systems"],
    ["Software", "Email"],
    "Available",
  ),
  tech(
    4,
    "Carla Mendez",
    ["ERP / Applications", "Identity & access"],
    ["System/Application", "Account Access"],
    "Available",
  ),
  tech(5, "Marco Dizon", ["Networking", "Hardware repair"], ["Network", "Hardware"], "Away"),
  tech(
    6,
    "Sofia Ramos",
    ["Cost estimation", "Rate analysis"],
    ["Unit Rates"],
    "Available",
    "CCG",
    "Cost Engineer",
  ),
  tech(
    7,
    "Miguel Santos",
    ["Vendor coordination"],
    ["Vendor Lists"],
    "Available",
    "CCG",
    "Vendor List Coordinator",
  ),
  tech(
    8,
    "Anne Cruz",
    ["Contract administration", "Terms of reference"],
    ["Terms of Reference", "Contract Support"],
    "Available",
    "CCG",
    "Contracts Specialist",
  ),
];

export const seedDepartments: Department[] = DEPT_NAMES.map((n, i) => ({
  id: `DEP-${pad(i + 1, 2)}`,
  code: n
    .split(" ")
    .map((w) => w[0])
    .join("")
    .padEnd(3, n[1].toUpperCase())
    .toUpperCase(),
  name: n,
  head: [
    "Antonio Reyes",
    "Beatriz Cole",
    "Leonard Chua",
    "Marissa Yu",
    "Gabriel Lopez",
    "Natalie Sy",
    "Victor Hugo",
  ][i],
  pm: pmNames[n],
  location: [
    "Makati Head Office",
    "Ortigas Project Site",
    "Makati Head Office",
    "Makati Head Office",
    "Cebu Office",
    "Makati Head Office",
    "Ortigas Project Site",
  ][i],
  status: "Active",
}));

export const seedServices: Service[] = [
  [
    "Hardware Support",
    "Hardware",
    "Diagnosis and repair of laptops, desktops, monitors and docking stations.",
    "8 business hours",
    "Not required",
  ],
  [
    "Software Installation",
    "Software",
    "Installation and licensing of approved business software.",
    "1 business day",
    "Not required",
  ],
  [
    "Network and Internet Issues",
    "Network",
    "Wi-Fi, LAN, VPN and internet connectivity support.",
    "4 business hours",
    "Not required",
  ],
  [
    "Email Support",
    "Email",
    "Mailbox, distribution list and Outlook configuration support.",
    "1 business day",
    "Not required",
  ],
  [
    "Printer and Peripheral Support",
    "Printer",
    "Printers, scanners, plotters and shared device setup.",
    "1 business day",
    "Not required",
  ],
  [
    "Account and Access Management",
    "Account Access",
    "New accounts, permissions, shared drives and password resets.",
    "2 business days",
    "Required",
  ],
  [
    "System/Application Support",
    "System/Application",
    "ERP, project and internal application support.",
    "8 business hours",
    "Not required",
  ],
  [
    "Equipment Requests",
    "Hardware",
    "Request laptops, monitors, peripherals and accessories.",
    "5 business days",
    "Required",
  ],
  [
    "IT Consultation",
    "Other IT Concerns",
    "Advisory sessions for projects, site setups and tooling.",
    "3 business days",
    "Not required",
  ],
  [
    "Security Concerns",
    "Security",
    "Report phishing, malware, lost devices or suspicious activity.",
    "2 business hours",
    "Not required",
  ],
].map((s, i) => ({
  id: `SVC-${pad(i + 1, 2)}`,
  name: s[0],
  category: s[1],
  description: s[2],
  sla: s[3],
  approval: s[4] as Service["approval"],
  status: "Active" as const,
}));

export const seedCategories: Category[] = [
  ["Hardware", ["Laptop", "Desktop", "Monitor", "Peripherals", "Docking station"]],
  [
    "Software",
    ["Software Installation", "License Request", "Teams", "Microsoft Office", "Operating System"],
  ],
  ["Network", ["Wi-Fi", "LAN", "VPN", "Remote Access", "Switch / Router"]],
  ["Security", ["Phishing", "Malware", "Encryption", "Lost Device"]],
  ["Account Access", ["Password Reset", "New Account", "Shared Drive", "Permission Change"]],
  ["Email", ["Outlook Client", "Distribution List", "Mailbox Quota", "Shared Mailbox"]],
  ["Printer", ["Network Printer", "Toner", "Scanner", "Plotter"]],
  ["System/Application", ["ERP", "Accounting", "Portal Access", "SharePoint", "Procore"]],
  ["Other IT Concerns", ["Consultation", "Telephony", "Training", "General Inquiry"]],
].map((c, i) => ({
  id: `CAT-${pad(i + 1, 2)}`,
  name: c[0] as string,
  subcategories: c[1] as string[],
  status: "Active" as const,
}));

export const seedSla: SlaPolicy[] = [
  {
    id: "SLA-01",
    name: "Critical – Standard",
    priority: "Critical",
    category: "All categories",
    firstResponse: 15,
    resolution: 4,
    status: "Active",
  },
  {
    id: "SLA-02",
    name: "High – Standard",
    priority: "High",
    category: "All categories",
    firstResponse: 60,
    resolution: 8,
    status: "Active",
  },
  {
    id: "SLA-03",
    name: "Medium – Standard",
    priority: "Medium",
    category: "All categories",
    firstResponse: 240,
    resolution: 24,
    status: "Active",
  },
  {
    id: "SLA-04",
    name: "Low – Standard",
    priority: "Low",
    category: "All categories",
    firstResponse: 480,
    resolution: 72,
    status: "Active",
  },
  {
    id: "SLA-05",
    name: "Security – High Priority",
    priority: "High",
    category: "Security",
    firstResponse: 30,
    resolution: 6,
    status: "Active",
  },
];

type Tuple = [
  string,
  string,
  string,
  string,
  string,
  string,
  Priority,
  Status,
  string,
  number,
  string,
];

const T: Tuple[] = [
  [
    "VPN disconnects during client calls",
    "Incident",
    "Network",
    "VPN",
    "Project Management",
    "Mia Santos",
    "High",
    "In Progress",
    "Adrian Cruz",
    6,
    "The corporate VPN drops every 10–15 minutes while connected from the Makati office. This interrupts client calls and access to project files.",
  ],
  [
    "Microsoft Project license request",
    "Access Request",
    "Software",
    "License Request",
    "Project Management",
    "Mia Santos",
    "Medium",
    "Pending Approval",
    "",
    5,
    "Microsoft Project is required to maintain the Ortigas site delivery schedule and weekly client reporting.",
  ],
  [
    "Cannot print to Level 8 printer",
    "Incident",
    "Printer",
    "Network Printer",
    "Finance",
    "Camille Tan",
    "Low",
    "Awaiting User Response",
    "Leo Garcia",
    30,
    "The Level 8 printer is not listed after the latest workstation update.",
  ],
  [
    "Replace damaged site laptop",
    "Equipment Request",
    "Hardware",
    "Laptop",
    "Operations",
    "Paolo Reyes",
    "High",
    "Assigned",
    "Nina Valdez",
    20,
    "The assigned laptop has a cracked hinge and intermittently loses display output. A replacement is needed for site inspections.",
  ],
  [
    "Shared drive access for DCI-Cebu",
    "Access Request",
    "Account Access",
    "Shared Drive",
    "Project Management",
    "Mia Santos",
    "Medium",
    "Resolved",
    "Adrian Cruz",
    52,
    "Requesting contributor access to the DCI-Cebu shared project workspace.",
  ],
  [
    "Suspicious email attachment reported",
    "Incident",
    "Security",
    "Phishing",
    "Human Resources",
    "Ana Dizon",
    "Critical",
    "Escalated",
    "Adrian Cruz",
    3,
    "A payroll-themed message with an unknown attachment was received by three HR staff. The attachment was not opened.",
  ],
  [
    "Outlook keeps asking for password",
    "Incident",
    "Email",
    "Outlook Client",
    "Project Management",
    "Mia Santos",
    "Medium",
    "Open",
    "",
    2,
    "Outlook repeatedly prompts for credentials every few minutes after the password change last week.",
  ],
  [
    "Install AutoCAD 2026 on workstation",
    "Service Request",
    "Software",
    "Software Installation",
    "Engineering",
    "Ramon Uy",
    "Medium",
    "Pending Assignment",
    "",
    9,
    "Please install AutoCAD 2026 with the standard architectural toolsets on workstation ENG-114.",
  ],
  [
    "New hire account setup – 3 staff",
    "Access Request",
    "Account Access",
    "New Account",
    "Human Resources",
    "Ana Dizon",
    "High",
    "Pending Approval",
    "",
    7,
    "Three new project staff start on Monday and need email, ERP and shared drive accounts.",
  ],
  [
    "Wi-Fi unstable in Conference Room B",
    "Incident",
    "Network",
    "Wi-Fi",
    "Operations",
    "Paolo Reyes",
    "Medium",
    "In Progress",
    "Marco Dizon",
    14,
    "Wi-Fi drops repeatedly during meetings in Conference Room B on Level 5.",
  ],
  [
    "Request external hard drive for backups",
    "Equipment Request",
    "Hardware",
    "Peripherals",
    "Construction",
    "Daniel Lim",
    "Low",
    "Rejected",
    "",
    60,
    "A 2TB external drive to back up site photos and drawings.",
  ],
  [
    "ERP login error 'Session expired'",
    "Incident",
    "System/Application",
    "ERP",
    "Finance",
    "Camille Tan",
    "High",
    "In Progress",
    "Carla Mendez",
    11,
    "ERP logs users out within a minute with a 'Session expired' error since this morning.",
  ],
  [
    "Monitor flickering on workstation 14",
    "Incident",
    "Hardware",
    "Monitor",
    "Project Management",
    "Mia Santos",
    "Low",
    "Closed",
    "Nina Valdez",
    100,
    "The secondary monitor flickers when running on battery power.",
  ],
  [
    "Procurement portal access for Q2 vendors",
    "Access Request",
    "System/Application",
    "Portal Access",
    "Procurement",
    "Liza Bautista",
    "Medium",
    "Pending Approval",
    "",
    4,
    "Access to the vendor onboarding portal is required for Q2 supplier registrations.",
  ],
  [
    "Email distribution list update",
    "Service Request",
    "Email",
    "Distribution List",
    "Human Resources",
    "Ana Dizon",
    "Low",
    "Resolved",
    "Leo Garcia",
    40,
    "Please add four new recruiters to the hr-announcements distribution list.",
  ],
  [
    "Slow file transfer on shared server",
    "Incident",
    "Network",
    "LAN",
    "Engineering",
    "Ramon Uy",
    "High",
    "Assigned",
    "Adrian Cruz",
    9,
    "Copying large CAD files to the shared server takes more than 20 minutes.",
  ],
  [
    "Laptop battery drains within 1 hour",
    "Incident",
    "Hardware",
    "Laptop",
    "Construction",
    "Daniel Lim",
    "Medium",
    "Awaiting User Response",
    "Adrian Cruz",
    26,
    "The laptop battery drops from 100% to under 10% in about an hour of light use.",
  ],
  [
    "Request Adobe Acrobat Pro installation",
    "Service Request",
    "Software",
    "Software Installation",
    "Project Management",
    "Mia Santos",
    "Low",
    "Closed",
    "Leo Garcia",
    150,
    "Acrobat Pro is needed to mark up and sign contract documents.",
  ],
  [
    "Datacenter switch outage – Level 3",
    "Incident",
    "Network",
    "Switch / Router",
    "Operations",
    "Hector Bueno",
    "Critical",
    "Escalated",
    "Marco Dizon",
    5,
    "A core switch on Level 3 went offline, affecting 40 users across Operations and Finance.",
  ],
  [
    "Upgrade SharePoint permissions model",
    "Change Request",
    "System/Application",
    "SharePoint",
    "Engineering",
    "Ramon Uy",
    "High",
    "Pending Approval",
    "",
    13,
    "Move from per-folder permissions to group-based access to simplify onboarding and audits.",
  ],
  [
    "Desk phone extension not ringing",
    "Incident",
    "Other IT Concerns",
    "Telephony",
    "Procurement",
    "Liza Bautista",
    "Low",
    "Pending Assignment",
    "",
    12,
    "Extension 2214 does not ring for incoming calls.",
  ],
  [
    "Laptop encryption prompt at startup",
    "Incident",
    "Security",
    "Encryption",
    "Finance",
    "Isabel Cruz",
    "Medium",
    "In Progress",
    "Adrian Cruz",
    18,
    "A BitLocker recovery key prompt appears every time the laptop starts.",
  ],
  [
    "Teams meeting audio cutting out",
    "Incident",
    "Software",
    "Teams",
    "Project Management",
    "Mia Santos",
    "Medium",
    "Reopened",
    "Leo Garcia",
    70,
    "Audio cuts out intermittently during Teams meetings, even with a headset.",
  ],
  [
    "IT consultation for site network design",
    "IT Consultation",
    "Other IT Concerns",
    "Consultation",
    "Project Management",
    "Mia Santos",
    "Medium",
    "Assigned",
    "Carla Mendez",
    22,
    "Advice needed on network and CCTV design for the new Ortigas project trailer.",
  ],
  [
    "Docking station for new desk",
    "Equipment Request",
    "Hardware",
    "Docking station",
    "Project Management",
    "Mia Santos",
    "Medium",
    "Draft",
    "",
    1,
    "Requesting a docking station for the new hot desk on Level 6.",
  ],
  [
    "Printer toner alert not clearing",
    "Incident",
    "Printer",
    "Toner",
    "Project Management",
    "Rhea Villar",
    "Low",
    "Open",
    "",
    1,
    "The toner low alert persists after the cartridge was replaced.",
  ],
  [
    "Accounting software crash on month-end export",
    "Incident",
    "System/Application",
    "Accounting",
    "Finance",
    "Camille Tan",
    "Critical",
    "Assigned",
    "Carla Mendez",
    2,
    "The accounting application crashes whenever the month-end trial balance is exported.",
  ],
  [
    "Password reset for locked account",
    "Incident",
    "Account Access",
    "Password Reset",
    "Human Resources",
    "Dina Flores",
    "Medium",
    "Resolved",
    "Adrian Cruz",
    4,
    "Account locked after multiple failed sign-in attempts.",
  ],
  [
    "Remote desktop disconnects at site trailer",
    "Incident",
    "Network",
    "Remote Access",
    "Project Management",
    "Jun Navarro",
    "High",
    "Open",
    "",
    3,
    "Remote Desktop sessions disconnect every few minutes from the Ortigas site trailer.",
  ],
  [
    "Access to Procore project workspace",
    "Access Request",
    "System/Application",
    "Procore",
    "Project Management",
    "Jun Navarro",
    "Medium",
    "Pending Assignment",
    "",
    16,
    "Procore access required for submittal tracking on the Ortigas tower project.",
  ],
  [
    "Personal USB hub request",
    "Equipment Request",
    "Hardware",
    "Peripherals",
    "Project Management",
    "Rhea Villar",
    "Low",
    "Rejected",
    "",
    44,
    "A USB hub for additional peripherals.",
  ],
  [
    "Extra monitor for design review",
    "Equipment Request",
    "Hardware",
    "Monitor",
    "Project Management",
    "Rhea Villar",
    "Low",
    "Pending Approval",
    "",
    28,
    "A second monitor for side-by-side design reviews and markups.",
  ],
];

const SLA_H: Record<Priority, number> = { Critical: 4, High: 8, Medium: 24, Low: 72 };
const IMPACT: Record<Priority, [Level, Level]> = {
  Critical: ["High", "High"],
  High: ["High", "Medium"],
  Medium: ["Medium", "Medium"],
  Low: ["Low", "Low"],
};

function buildTicket(tp: Tuple, n: number): Ticket {
  const [
    subject,
    requestType,
    category,
    subcategory,
    department,
    employee,
    priority,
    status,
    technician,
    age,
    description,
  ] = tp;
  const needs = ["Access Request", "Equipment Request", "Change Request"].includes(requestType);
  const created = isoAgo(age);
  const at = (offsetMin: number) =>
    new Date(new Date(created).getTime() + offsetMin * 60000).toISOString();
  const pm = pmNames[department];
  const approvalStatus: Ticket["approvalStatus"] = !needs
    ? "Not Required"
    : status === "Pending Approval"
      ? "Pending"
      : status === "Rejected"
        ? "Rejected"
        : "Approved";
  const timeline: Ticket["timeline"] = [
    {
      time: created,
      actor: employee,
      text: status === "Draft" ? "Draft saved" : "Ticket created and submitted",
    },
  ];
  const messages: Ticket["messages"] = [
    { id: uid(), author: employee, role: "employee", text: description, time: created },
  ];
  const approval: Ticket["approval"] = { comments: [] };
  if (status !== "Draft") {
    timeline.push({
      time: at(1),
      actor: "System",
      text: `Ticket ID generated and classified as ${requestType} / ${category}`,
    });
    if (needs) {
      timeline.push({
        time: at(2),
        actor: "System",
        text: `Sent to People Manager ${pm} for approval`,
      });
      if (approvalStatus === "Approved") {
        approval.by = pm;
        approval.date = at(90);
        approval.comment = "Approved. Required for the assigned project work.";
        timeline.push({ time: at(90), actor: pm, text: "Request approved by People Manager" });
      }
      if (approvalStatus === "Rejected") {
        approval.by = pm;
        approval.date = at(120);
        approval.comment =
          "Not justified for the current role. Please use the shared equipment pool.";
        timeline.push({
          time: at(120),
          actor: pm,
          text: "Request rejected: not justified for the current role",
        });
      }
    } else {
      timeline.push({
        time: at(2),
        actor: "System",
        text: "No approval required. Routed to IT Group Manager queue",
      });
    }
  }
  const assignedStates: Status[] = [
    "Assigned",
    "In Progress",
    "Awaiting User Response",
    "Escalated",
    "Resolved",
    "Closed",
    "Reopened",
  ];
  let assignedDate: string | undefined;
  if (assignedStates.includes(status) && technician) {
    assignedDate = at(needs ? 130 : 25);
    timeline.push({
      time: assignedDate,
      actor: "Rafael Villanueva",
      text: `Assigned to ${technician}`,
    });
  }
  const worked: Status[] = [
    "In Progress",
    "Awaiting User Response",
    "Escalated",
    "Resolved",
    "Closed",
    "Reopened",
  ];
  if (worked.includes(status)) {
    timeline.push({
      time: at(needs ? 150 : 45),
      actor: technician,
      text: "Ticket accepted and work started",
    });
    messages.push({
      id: uid(),
      author: technician,
      role: "support",
      text: `Hello ${employee.split(" ")[0]}, I'm looking into this now and will update you shortly.`,
      time: at(needs ? 150 : 45),
    });
    messages.push({
      id: uid(),
      author: technician,
      role: "support",
      text: "Initial review complete. Checking logs and recent configuration changes.",
      time: at(needs ? 170 : 70),
      internal: true,
    });
  }
  let escalation: Ticket["escalation"];
  if (status === "Escalated") {
    escalation = {
      level: "Level 3 – ITG Manager",
      reason:
        priority === "Critical"
          ? "Requires specialist investigation beyond first-line scope."
          : "Needs infrastructure team assistance.",
      responsible: "Rafael Villanueva",
      date: at(age > 4 ? 120 : 60),
      target: isoIn(6),
      status: "Active",
      history: [
        {
          time: at(age > 4 ? 120 : 60),
          text: `Escalated by ${technician} to Level 3 – ITG Manager`,
        },
      ],
    };
    timeline.push({ time: escalation.date, actor: technician, text: "Escalated to ITG Manager" });
  }
  if (status === "Awaiting User Response") {
    messages.push({
      id: uid(),
      author: technician,
      role: "support",
      text: "Could you confirm when this last worked correctly and share a screenshot of any error shown?",
      time: at(200),
      kind: "info-request",
    });
    timeline.push({
      time: at(200),
      actor: technician,
      text: "Requested additional information from employee",
    });
  }
  let resolution: Ticket["resolution"];
  let resolvedAt: string | undefined;
  let closedAt: string | undefined;
  let csat: number | undefined;
  if (status === "Resolved" || status === "Closed") {
    resolvedAt = isoAgo(Math.max(age - 6, 0.3));
    resolution = {
      rootCause: ["Configuration error", "User permissions", "Hardware fault", "Software defect"][
        n % 4
      ],
      category: "Fixed",
      description:
        "Issue diagnosed and corrected. Settings verified and service confirmed working.",
      troubleshooting:
        "Reviewed logs, reproduced the issue, applied corrective configuration and tested.",
      timeSpent: `${1 + (n % 3)}h ${10 + (n % 5) * 10}m`,
      resolvedBy: technician,
      date: resolvedAt,
    };
    timeline.push({
      time: resolvedAt,
      actor: technician,
      text: "Ticket resolved. Resolution documented",
    });
    messages.push({
      id: uid(),
      author: technician,
      role: "support",
      text: "This has been resolved. Please confirm the issue no longer occurs.",
      time: resolvedAt,
    });
  }
  if (status === "Closed") {
    closedAt = isoAgo(Math.max(age - 12, 0.2));
    csat = n % 3 === 0 ? 4 : 5;
    timeline.push({
      time: closedAt,
      actor: employee,
      text: `Resolution confirmed. CSAT ${csat}/5. Ticket closed`,
    });
  }
  if (status === "Reopened") {
    timeline.push({
      time: isoAgo(20),
      actor: employee,
      text: "Employee requested reopening: issue recurred",
    });
    messages.push({
      id: uid(),
      author: employee,
      role: "employee",
      text: "The audio problem is back after the latest update.",
      time: isoAgo(20),
    });
  }
  const hasDeadline = !["Draft", "Pending Approval", "Rejected"].includes(status);
  return {
    id: `PMSG-2026-${pad(n)}`,
    subject,
    description,
    requestType,
    category,
    subcategory,
    department,
    location: LOCATIONS[n % 3],
    priority,
    impact: IMPACT[priority][0],
    urgency: IMPACT[priority][1],
    employee,
    pm,
    requiresApproval: needs,
    approvalStatus,
    approval,
    justification: needs ? description : undefined,
    technician,
    accepted: worked.includes(status),
    status,
    created,
    updated: isoAgo(Math.min(age, 0.3 + (n % 7) * 0.8)),
    assignedDate,
    slaDeadline: hasDeadline
      ? new Date(new Date(created).getTime() + SLA_H[priority] * 3600000).toISOString()
      : null,
    resolvedAt,
    closedAt,
    messages,
    timeline,
    attachments: n % 4 === 0 ? ["screenshot-error.png"] : [],
    resolution,
    escalation,
    csat,
    related: [],
    majorIncident: subject.startsWith("Datacenter"),
    majorUpdates: subject.startsWith("Datacenter")
      ? [
          { time: isoAgo(4), text: "Major incident declared. Network team engaged." },
          { time: isoAgo(2), text: "Faulty uplink module identified. Replacement in progress." },
        ]
      : undefined,
  };
}

export const seedTickets: Ticket[] = (() => {
  const sorted = [...T].sort((a, b) => b[9] - a[9]);
  const list = sorted.map((t, i) => buildTicket(t, i + 1));
  const byS = (s: string) => list.find((t) => t.subject.startsWith(s));
  const a = byS("VPN");
  const b = byS("Wi-Fi");
  const c = byS("Slow file");
  if (a && b && c) {
    a.related = [b.id];
    b.related = [a.id];
    c.related = [a.id];
  }
  return list.reverse();
})();

export const TICKET_COUNTER = T.length + 1;

const notice = (
  role: Role,
  text: string,
  hAgo: number,
  kind: string,
  ticketId?: string,
  read = false,
): Notice => ({
  id: uid(),
  role,
  text,
  time: isoAgo(hAgo),
  read,
  ticketId,
  kind,
});
const tid = (s: string) => seedTickets.find((t) => t.subject.startsWith(s))?.id;

export const seedNotices: Notice[] = [
  notice(
    "employee",
    "Your ticket was assigned to Adrian Cruz and work has started.",
    0.2,
    "assigned",
    tid("VPN"),
  ),
  notice(
    "employee",
    "Approval required: your Microsoft Project request is with Carlos Mendoza.",
    5,
    "approval",
    tid("Microsoft Project"),
  ),
  notice(
    "employee",
    "IT Support resolved your shared drive request. Please confirm the solution.",
    8,
    "resolved",
    tid("Shared drive"),
  ),
  notice(
    "employee",
    "IT Support requested more information on your Teams audio ticket.",
    20,
    "info",
    tid("Teams"),
    true,
  ),
  notice(
    "employee",
    "Your ticket 'Outlook keeps asking for password' was received.",
    2,
    "submitted",
    tid("Outlook"),
  ),
  notice(
    "pm",
    "Approval needed: Microsoft Project license request from Mia Santos.",
    5,
    "approval",
    tid("Microsoft Project"),
  ),
  notice(
    "pm",
    "Approval needed: Extra monitor request from Rhea Villar is 28 hours old.",
    1,
    "approval",
    tid("Extra monitor"),
  ),
  notice(
    "pm",
    "Procore access request from Jun Navarro was approved and moved to IT.",
    16,
    "approved",
    tid("Access to Procore"),
    true,
  ),
  notice("itg", "3 tickets are waiting for assignment.", 0.5, "assignment", undefined),
  notice(
    "itg",
    "SLA breach: 'Slow file transfer on shared server' exceeded its resolution target.",
    1,
    "sla",
    tid("Slow file"),
  ),
  notice(
    "itg",
    "Major incident update: Datacenter switch outage – Level 3.",
    2,
    "major",
    tid("Datacenter"),
  ),
  notice(
    "itg",
    "Escalation received: Suspicious email attachment reported.",
    3,
    "escalation",
    tid("Suspicious"),
    true,
  ),
  notice(
    "support",
    "New assignment: 'Slow file transfer on shared server' (High).",
    9,
    "assigned",
    tid("Slow file"),
  ),
  notice(
    "support",
    "Employee replied on 'Laptop battery drains within 1 hour'.",
    3,
    "reply",
    tid("Laptop battery"),
  ),
  notice(
    "support",
    "SLA warning: 'Suspicious email attachment reported' nears its deadline.",
    0.4,
    "sla",
    tid("Suspicious"),
  ),
  notice(
    "support",
    "Knowledge article suggestion 'VPN MTU settings' was approved.",
    30,
    "kb",
    undefined,
    true,
  ),
];

const aud = (
  hAgo: number,
  user: string,
  action: string,
  record: string,
  prev: string,
  next: string,
  n: number,
): AuditLog => ({
  id: `AUD-${pad(1000 - n, 4)}`,
  time: isoAgo(hAgo),
  user,
  action,
  record,
  prev,
  next,
  ip: `10.20.${4 + (n % 5)}.${20 + n * 3}`,
});

export const seedAudit: AuditLog[] = [
  aud(
    0.2,
    "Rafael Villanueva",
    "Ticket assigned",
    tid("VPN") || "",
    "Unassigned",
    "Adrian Cruz",
    1,
  ),
  aud(0.9, "Adrian Cruz", "Status changed", tid("ERP") || "", "Assigned", "In Progress", 2),
  aud(1.4, "System", "SLA breach detected", tid("Slow file") || "", "On track", "Breached", 3),
  aud(
    2.1,
    "Marco Dizon",
    "Ticket escalated",
    tid("Datacenter") || "",
    "In Progress",
    "Escalated",
    4,
  ),
  aud(
    3.0,
    "Adrian Cruz",
    "Ticket escalated",
    tid("Suspicious") || "",
    "In Progress",
    "Escalated",
    5,
  ),
  aud(
    5.2,
    "Carlos Mendoza",
    "Approval granted",
    tid("Access to Procore") || "",
    "Pending",
    "Approved",
    6,
  ),
  aud(7.8, "Rafael Villanueva", "Priority changed", tid("Accounting") || "", "High", "Critical", 7),
  aud(11, "Rafael Villanueva", "User updated", "EMP-015 Mark Tolentino", "Active", "Inactive", 8),
  aud(
    15,
    "Rafael Villanueva",
    "Permission changed",
    "Role: IT Support",
    "Assign: Off",
    "Assign: On",
    9,
  ),
  aud(19, "Mia Santos", "Ticket created", tid("Outlook") || "", "—", "Open", 10),
  aud(
    26,
    "Rafael Villanueva",
    "SLA policy updated",
    "SLA-02 High – Standard",
    "10 hours",
    "8 hours",
    11,
  ),
  aud(
    32,
    "Leo Garcia",
    "Ticket resolved",
    tid("Email distribution") || "",
    "In Progress",
    "Resolved",
    12,
  ),
  aud(52, "Mia Santos", "Ticket closed", tid("Monitor flickering") || "", "Resolved", "Closed", 13),
  aud(70, "Mia Santos", "Ticket reopened", tid("Teams") || "", "Closed", "Reopened", 14),
];

export const seedArticles: Article[] = [
  [
    "How to reconnect to the corporate VPN",
    "Network",
    "1. Disconnect from the current Wi-Fi network.\n2. Open the VPN client and choose 'Reset connection'.\n3. Sign in with your company email and approve the MFA prompt.\n4. If the connection drops repeatedly, switch from Wi-Fi to a wired connection and report the issue.",
    1248,
  ],
  [
    "Resetting your Microsoft 365 password",
    "Account Access",
    "1. Go to the self-service password portal.\n2. Verify your identity using the authenticator app.\n3. Choose a password of at least 12 characters.\n4. Sign out of all devices and sign in again.",
    986,
  ],
  [
    "External monitor troubleshooting checklist",
    "Hardware",
    "1. Check the cable at both ends.\n2. Press Win + P and select 'Extend'.\n3. Update the graphics driver from Company Portal.\n4. Try a different port or cable before raising a ticket.",
    742,
  ],
  [
    "How to identify and report phishing emails",
    "Security",
    "1. Check the sender address carefully.\n2. Hover over links before clicking.\n3. Never open unexpected attachments.\n4. Use the Report Phishing button in Outlook and open a Security ticket.",
    1532,
  ],
  [
    "Installing approved software from Company Portal",
    "Software",
    "1. Open Company Portal from the Start menu.\n2. Search for the application.\n3. Click Install and wait for confirmation.\n4. If an app is missing, submit a Software Installation request.",
    615,
  ],
  [
    "Wi-Fi troubleshooting for remote work",
    "Network",
    "1. Restart your router and laptop.\n2. Forget and rejoin the network.\n3. Move closer to the access point.\n4. Run the Windows network troubleshooter and report the error code.",
    824,
  ],
  [
    "Adding a network printer",
    "Printer",
    "1. Open Settings > Printers & scanners.\n2. Choose 'Add device'.\n3. Select the printer by its floor label.\n4. Print a test page.",
    503,
  ],
  [
    "Fixing Outlook password prompts",
    "Email",
    "1. Close Outlook.\n2. Open Credential Manager and remove saved Office credentials.\n3. Restart Outlook and sign in again.\n4. If prompts continue, create a ticket with a screenshot.",
    689,
  ],
].map((a, i) => ({
  id: `KB-${pad(i + 1, 3)}`,
  title: a[0] as string,
  category: a[1] as string,
  body: a[2] as string,
  author: [
    "Adrian Cruz",
    "Carla Mendez",
    "Nina Valdez",
    "Adrian Cruz",
    "Leo Garcia",
    "Marco Dizon",
    "Nina Valdez",
    "Leo Garcia",
  ][i],
  status: "Published" as const,
  views: a[3] as number,
  helpful: 80 + i * 7,
  updated: isoAgo(48 + i * 30),
}));
seedArticles.push({
  id: "KB-009",
  title: "VPN MTU settings for unstable connections",
  category: "Network",
  body: "1. Open the VPN client advanced settings.\n2. Set MTU to 1380.\n3. Reconnect and test with a long-running call.",
  author: "Adrian Cruz",
  status: "Pending Review",
  views: 0,
  helpful: 0,
  updated: isoAgo(6),
});

export const seedBackups: Backup[] = [
  {
    id: "BKP-0148",
    time: isoAgo(6),
    size: "2.84 GB",
    type: "Scheduled (full)",
    status: "Completed",
  },
  {
    id: "BKP-0147",
    time: isoAgo(30),
    size: "2.81 GB",
    type: "Scheduled (full)",
    status: "Completed",
  },
  { id: "BKP-0146", time: isoAgo(54), size: "2.79 GB", type: "Manual", status: "Completed" },
  {
    id: "BKP-0145",
    time: isoAgo(78),
    size: "2.77 GB",
    type: "Scheduled (full)",
    status: "Completed",
  },
];

export const seedTemplates: Template[] = [
  [
    "Ticket submitted",
    "Employee",
    "Your ticket {ticket_id} has been received",
    "Hello {employee}, your ticket {ticket_id} – {subject} – was received and is being reviewed.",
  ],
  [
    "Approval required",
    "People Manager",
    "Approval needed for {ticket_id}",
    "{employee} submitted a request requiring your approval: {subject}.",
  ],
  [
    "Request approved / rejected",
    "Employee, ITG Manager",
    "Your request {ticket_id} was {decision}",
    "Your request was {decision} by {approver}. Comments: {comments}",
  ],
  [
    "Ticket assigned",
    "IT Support, Employee",
    "Ticket {ticket_id} assigned to {technician}",
    "{technician} has been assigned to ticket {ticket_id}.",
  ],
  [
    "Additional information requested",
    "Employee",
    "More information needed for {ticket_id}",
    "IT Support needs more information: {message}",
  ],
  [
    "Ticket escalated",
    "ITG Manager",
    "Escalation: {ticket_id}",
    "Ticket {ticket_id} was escalated. Reason: {reason}.",
  ],
  [
    "SLA warning",
    "IT Support, ITG Manager",
    "SLA deadline approaching for {ticket_id}",
    "Ticket {ticket_id} will breach its SLA in {remaining}.",
  ],
  [
    "Ticket resolved",
    "Employee",
    "Ticket {ticket_id} was resolved",
    "Your ticket was resolved. Please confirm the solution or request reopening.",
  ],
].map((t, i) => ({
  id: `TPL-${pad(i + 1, 2)}`,
  event: t[0],
  recipients: t[1],
  subject: t[2],
  body: t[3],
  inApp: true,
  email: i % 3 !== 2,
  status: "Active" as const,
}));

export const seedSettings: Settings = {
  systemName: "PMSG Ticketing System",
  timezone: "Asia/Manila (GMT+8)",
  language: "English",
  dateFormat: "MMM DD, YYYY",
  companyName: "Design Coordinates, Inc.",
  companyAddress: "12F Corporate Center, Makati City, Philippines",
  companyEmail: "itservicedesk@dci.com.ph",
  companyPhone: "+63 2 8555 0142",
  logoUrl: "",
  ticketFormat: "PMSG-{YYYY}-{#####}",
  defaultPriority: "Medium",
  defaultStatus: "Open",
  allowEmployeePriority: true,
  autoCloseDays: 3,
  emailNotifications: true,
  inAppNotifications: true,
  dailyDigest: false,
  passwordMinLength: 10,
  requireMfa: true,
  lockoutAttempts: 5,
  ipAllowlist: "10.20.0.0/16",
  sessionTimeout: 30,
  rememberDays: 14,
  concurrentSessions: 2,
  backupFrequency: "Daily",
  backupTime: "02:00",
  backupRetention: 30,
  backupLocation: "Secure offsite storage",
  maintenanceMode: false,
  maintenanceMessage:
    "The PMSG Ticketing System is undergoing scheduled maintenance. Please try again shortly.",
  businessStart: "08:00",
  businessEnd: "18:00",
  workingDays: ["Mon", "Tue", "Wed", "Thu", "Fri"],
  escalation1: 80,
  escalation2: 100,
  escalateTo: "IT Group Manager",
  impactMatrix: {
    "High-High": "Critical",
    "High-Medium": "High",
    "High-Low": "Medium",
    "Medium-High": "High",
    "Medium-Medium": "Medium",
    "Medium-Low": "Low",
    "Low-High": "Medium",
    "Low-Medium": "Low",
    "Low-Low": "Low",
  },
  priorityNotes: {
    Critical: "Business-wide outage or security incident. Immediate response.",
    High: "Major function unavailable for a team or site.",
    Medium: "Degraded service or single-user issue with a workaround.",
    Low: "Minor issue or general request. Scheduled handling.",
  },
};

export const MODULES = [
  "Tickets",
  "Approvals",
  "Assignments",
  "Knowledge Base",
  "Employees",
  "Departments",
  "Services & Categories",
  "SLA Policies",
  "Reports",
  "Audit Logs",
  "System Settings",
];
export const PERMS = [
  "view",
  "create",
  "edit",
  "delete",
  "approve",
  "assign",
  "resolve",
  "export",
  "manage",
];

function perms(map: Record<string, string>): Record<string, Record<string, boolean>> {
  const out: Record<string, Record<string, boolean>> = {};
  MODULES.forEach((m) => {
    const allowed = (map[m] || "").split(",");
    out[m] = {};
    PERMS.forEach((p) => (out[m][p] = allowed.includes(p)));
  });
  return out;
}

export const seedPermissions: Permissions = {
  employee: perms({
    Tickets: "view,create,edit",
    "Knowledge Base": "view",
  }),
  pm: perms({
    Tickets: "view",
    Approvals: "view,approve",
    "Knowledge Base": "view",
    Employees: "view",
    Reports: "view,export",
  }),
  itg: perms({
    Tickets: "view,create,edit,delete,assign,resolve,export,manage",
    Approvals: "view,approve,manage",
    Assignments: "view,assign,manage",
    "Knowledge Base": "view,create,edit,delete,manage",
    Employees: "view,create,edit,delete,manage",
    Departments: "view,create,edit,delete,manage",
    "Services & Categories": "view,create,edit,delete,manage",
    "SLA Policies": "view,create,edit,delete,manage",
    Reports: "view,export,manage",
    "Audit Logs": "view,export",
    "System Settings": "view,edit,manage",
  }),
  support: perms({
    Tickets: "view,edit,resolve",
    Assignments: "view,assign",
    "Knowledge Base": "view,create,edit",
    Reports: "view",
  }),
};

export const seedProfiles: Record<Role, Profile> = {
  employee: {
    name: "Mia Santos",
    title: "Project Coordinator",
    email: "mia.santos@dci.com.ph",
    phone: "+63 917 300 1131",
    department: "Project Management",
    prefs: { email: true, inApp: true, digest: false },
  },
  pm: {
    name: "Carlos Mendoza",
    title: "People Manager",
    email: "carlos.mendoza@dci.com.ph",
    phone: "+63 917 355 2046",
    department: "Project Management",
    prefs: { email: true, inApp: true, digest: true },
  },
  itg: {
    name: "Rafael Villanueva",
    title: "IT Group Manager",
    email: "rafael.villanueva@dci.com.ph",
    phone: "+63 917 388 9012",
    department: "Information Technology",
    prefs: { email: true, inApp: true, digest: true },
  },
  support: {
    name: "Adrian Cruz",
    title: "IT Support Specialist",
    email: "adrian.cruz@dci.com.ph",
    phone: "+63 917 322 7781",
    department: "Information Technology",
    prefs: { email: true, inApp: true, digest: false },
  },
};

export const MONTHLY = {
  labels: ["Oct", "Nov", "Dec", "Jan", "Feb", "Mar"],
  created: [182, 205, 168, 231, 246, 284],
  resolved: [170, 198, 160, 220, 238, 266],
};
export const DAILY = {
  labels: [
    "Mar 5",
    "Mar 6",
    "Mar 7",
    "Mar 8",
    "Mar 9",
    "Mar 10",
    "Mar 11",
    "Mar 12",
    "Mar 13",
    "Mar 14",
    "Mar 15",
    "Mar 16",
    "Mar 17",
    "Mar 18",
  ],
  created: [14, 18, 9, 5, 4, 17, 21, 19, 16, 14, 6, 5, 18, 22],
  resolved: [12, 15, 10, 6, 3, 14, 19, 18, 15, 13, 7, 6, 16, 17],
};
export const WEEKLY = {
  labels: ["W1", "W2", "W3", "W4", "W5", "W6", "W7", "W8"],
  created: [52, 61, 58, 66, 71, 64, 74, 82],
  resolved: [49, 58, 56, 63, 69, 62, 70, 77],
};
export const YEARLY = {
  labels: ["2022", "2023", "2024", "2025", "2026 YTD"],
  created: [1480, 1712, 2046, 2390, 724],
  resolved: [1431, 1668, 1990, 2331, 692],
};
export const PM_TREND = {
  labels: ["Oct", "Nov", "Dec", "Jan", "Feb", "Mar"],
  values: [21, 26, 18, 29, 31, 38],
};

export const FAQS = [
  [
    "How do I reset my password?",
    "Use the self-service password portal or create an Account Access ticket if you are locked out.",
  ],
  [
    "How long does it take to resolve a ticket?",
    "Resolution targets depend on priority: Critical 4 hours, High 8 hours, Medium 1 business day, Low 3 business days.",
  ],
  [
    "Which requests need manager approval?",
    "Access, equipment and change requests require People Manager approval. Incidents go straight to IT.",
  ],
  [
    "Can I reopen a resolved ticket?",
    "Yes. You can request reopening within 7 days of resolution from the ticket details page.",
  ],
  [
    "How do I report a suspicious email?",
    "Use the Report Phishing button in Outlook and submit a Security ticket for urgent concerns.",
  ],
];

export const UNITS: Record<
  "ITG" | "CCG" | "TSG" | "IMS",
  { code: string; label: string; short: string; theme: string; color: string }
> = {
  ITG: {
    code: "ITG",
    label: "ITG \u2013 Information Technology Group",
    short: "Information Technology Group",
    theme: "Blue",
    color: "#1769aa",
  },
  CCG: { code: "CCG", label: "CCG", short: "CCG", theme: "Teal", color: "#0f8a82" },
  TSG: { code: "TSG", label: "TSG", short: "TSG", theme: "Purple", color: "#6d4bc3" },
  IMS: { code: "IMS", label: "IMS", short: "IMS", theme: "Orange", color: "#d9650f" },
};
