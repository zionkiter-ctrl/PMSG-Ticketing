import { useEffect, type ComponentType } from "react";
import { StoreProvider, useStore } from "./store";
import { Shell } from "./shell";
import { ToastHost, Empty, PageHeader } from "./ui";
import { Login } from "./pages/Auth";
import { CreateTicket, TicketDetail } from "./pages/Tickets";
import { KnowledgeBase, MessagingPage, NotificationsPage, ProfilePage } from "./pages/Common";
import { EmployeeDashboard, HelpSupport, MyServiceRequests, MyTickets } from "./pages/Employee";
import {
  DeptMonitoring,
  DeptReports,
  DeptTickets,
  EmployeeRequests,
  PMApprovals,
  PMDashboard,
  TicketTracking,
} from "./pages/Manager";
import {
  Awaiting,
  AvailableTickets,
  EscalatedTickets,
  InProgress,
  MyAssigned,
  MyPerformance,
  ResolvedTickets,
  SupportDashboard,
  SupportHistory,
} from "./pages/Support";
import {
  AdminDashboard,
  AllTickets,
  ApprovalsOverview,
  EscalationPage,
  MajorIncidents,
  ServiceRequestsPage,
  SlaMonitoring,
  TicketAssignment,
  TicketHistory,
  TicketQueue,
  UnassignedTickets,
} from "./pages/Admin1";
import {
  AuditPage,
  BackupPage,
  CatalogPage,
  CategoriesPage,
  DeptPerformance,
  DepartmentsPage,
  EmployeesPage,
  KbAdmin,
  NotificationMgmt,
  PMsPage,
  PriorityPage,
  ReportsPage,
  ResolutionReports,
  RolesPage,
  SettingsPage,
  SlaPoliciesPage,
  TechPerformance,
  TechsPage,
} from "./pages/Admin2";
import type { Role } from "./types";

const shared = {
  ticket: TicketDetail,
  notifications: NotificationsPage,
  messages: MessagingPage,
  profile: ProfilePage,
};

const ROUTES: Record<Role, Record<string, ComponentType>> = {
  employee: {
    ...shared,
    dashboard: EmployeeDashboard,
    tickets: MyTickets,
    create: CreateTicket,
    requests: MyServiceRequests,
    kb: KnowledgeBase,
    help: HelpSupport,
  },
  pm: {
    ...shared,
    dashboard: PMDashboard,
    "dept-tickets": DeptTickets,
    approvals: PMApprovals,
    "employee-requests": EmployeeRequests,
    monitoring: DeptMonitoring,
    tracking: TicketTracking,
    reports: DeptReports,
    kb: KnowledgeBase,
  },
  itg: {
    ...shared,
    dashboard: AdminDashboard,
    "all-tickets": AllTickets,
    queue: TicketQueue,
    unassigned: UnassignedTickets,
    assignment: TicketAssignment,
    escalation: EscalationPage,
    approvals: ApprovalsOverview,
    "sla-monitoring": SlaMonitoring,
    "major-incidents": MajorIncidents,
    "service-requests": ServiceRequestsPage,
    history: TicketHistory,
    employees: EmployeesPage,
    pms: PMsPage,
    techs: TechsPage,
    departments: DepartmentsPage,
    roles: RolesPage,
    catalog: CatalogPage,
    categories: CategoriesPage,
    priority: PriorityPage,
    "sla-policies": SlaPoliciesPage,
    "kb-admin": KbAdmin,
    reports: ReportsPage,
    "tech-performance": TechPerformance,
    "dept-performance": DeptPerformance,
    "resolution-reports": ResolutionReports,
    audit: AuditPage,
    "notification-mgmt": NotificationMgmt,
    settings: SettingsPage,
    backup: BackupPage,
  },
  support: {
    ...shared,
    dashboard: SupportDashboard,
    assigned: MyAssigned,
    available: AvailableTickets,
    "in-progress": InProgress,
    awaiting: Awaiting,
    escalated: EscalatedTickets,
    resolved: ResolvedTickets,
    history: SupportHistory,
    kb: KnowledgeBase,
    performance: MyPerformance,
  },
};

function Router() {
  const { role, page, params, db, unit } = useStore();
  useEffect(() => {
    if (unit) document.documentElement.dataset.unit = unit;
    else delete document.documentElement.dataset.unit;
  }, [unit]);
  useEffect(() => {
    window.scrollTo(0, 0);
    document.querySelector(".content")?.scrollTo?.(0, 0);
  }, [page, params.id]);
  if (!role) return <Login />;
  const View = ROUTES[role][page];
  return (
    <Shell>
      {db.settings.maintenanceMode && role !== "itg" && (
        <div className="banner banner--warn">{db.settings.maintenanceMessage}</div>
      )}
      {View ? (
        <View />
      ) : (
        <>
          <PageHeader title="Page not found" />
          <Empty
            title="This page is not available for your role"
            text="Use the navigation to continue."
          />
        </>
      )}
    </Shell>
  );
}

export default function App() {
  return (
    <StoreProvider>
      <Router />
      <ToastHost />
    </StoreProvider>
  );
}
