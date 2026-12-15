<?php
declare(strict_types=1);

// Ticket rules shared by every ticket page: permissions, workflow, assignment, timeline, lists.
// Plain functions, no HTML (that lives in includes/ticket_ui.php).
// Functions that change a ticket return null on success or a message for the user.

require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/sla.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/merge.php';   // module 10
require_once __DIR__ . '/assets.php';  // asset inventory + knowledge base (migration 014)
require_once __DIR__ . '/expertise.php';   // agent expertise, auto-assign (migration 015)

// The IT Ticketing Process Map's Status Matrix (migration 013) adds Assigned, Investigation, Pending other team,
// Pending vendor and On hold. Until 013 has run nobody can choose them (status_usable()); lists that only read
// or filter may already name them.
const PROCESS_STATUSES  = ['assigned', 'investigation', 'pending_team', 'pending_vendor', 'on_hold'];
const TICKET_STATUSES   = ['pending_approval', 'new', 'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team',
                           'pending_vendor', 'on_hold', 'escalated', 'reopened', 'resolved', 'closed', 'cancelled', 'rejected'];
const WORK_STATUSES     = ['new', 'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor',
                           'on_hold', 'escalated', 'reopened', 'resolved', 'closed', 'cancelled'];  // what support teams handle
const ACTIVE_STATUSES   = ['new', 'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor',
                           'on_hold', 'escalated', 'reopened'];   // escalated/reopened: migration 009
const ESCALATE_FROM     = ['new', 'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor',
                           'on_hold', 'reopened'];
// Impact x Urgency (Phase 4): the person answers two plain questions; the priority comes from priority_matrix.
const LEVELS = ['low', 'medium', 'high'];
const IMPACT_CHOICES = [
    'low'    => ['Just me', 'Only my own work is affected.'],
    'medium' => ['My team or several people', 'A group of people or one project is affected.'],
    'high'   => ['The whole office, a site or a key system', 'Many people or a business-critical system.'],
];
const URGENCY_CHOICES = [
    'low'    => ['It can wait', 'A request or a question; no deadline at risk.'],
    'medium' => ['It slows me down', 'I can still work, with a workaround.'],
    'high'   => ['I cannot work', 'Work has stopped or a deadline is at risk now.'],
];
// Escalation before migration 013, and the labels of tickets escalated then.
const ESCALATION_LEVELS = [
    'sme'     => 'Level 2 – Subject matter expert',
    'manager' => 'Level 3 – IT Manager/Admin',
    'vendor'  => 'Vendor / external support',
];
// The Process Map's Escalation Matrix (migration 013). Tier 1 is FAQ / IT Support: a ticket that is not escalated.
const ESCALATION_TIERS = [
    'tier2' => 'Tier 2 – IT Support / subject matter expert',
    'tier3' => 'Tier 3 – IT Manager/Admin',
    'tier4' => 'Tier 4 – IT Manager/Admin, Top Management informed',
    'tier5' => 'Tier 5 – External vendor, Top Management informed',
];
const TOP_MANAGEMENT_TIERS = ['tier4', 'tier5'];          // Top Management is copied in (Escalation Matrix)
const TOP_MANAGEMENT_PRIORITIES = ['critical', 'high'];   // P1 / P2: inform Top Management (RACI matrix)
const LOCATION_MAX = 120;
// Extra create-ticket fields from the Process Map (migration 013), all optional: [label, max length, hint].
const PROCESS_FIELDS = [
    'contact_number' => ['Contact number', 30, 'Mobile or local number, so IT can call you.'],
    'affected_user'  => ['Affected user', 120, 'Only if the problem is someone else\'s, e.g. a new colleague.'],
    'affected_asset' => ['Affected asset', 120, 'Asset tag or item, e.g. "Laptop DCI-0457" or "2F printer".'],
    'device_name'    => ['Device name', 120, 'The computer name, e.g. DCI-PC-0457 (Settings > System > About).'],
];

// The four fields from a posted form, cleaned and checked. Returns [values, field => error].
function read_process_fields(array $in): array
{
    $v = [];
    $err = [];
    foreach (PROCESS_FIELDS as $k => [$label, $max]) {
        $v[$k] = clean_line((string) ($in[$k] ?? ''));
        if (mb_strlen($v[$k]) > $max) {
            $err[$k] = "{$label}: {$max} characters at most.";
        }
    }
    if ($v['contact_number'] !== '' && !isset($err['contact_number'])
        && !preg_match('/^\+?[0-9][0-9 ()\-]{5,28}$/', $v['contact_number'])) {
        $err['contact_number'] = 'Enter a phone number with digits only (spaces, dashes and a leading + are fine), e.g. 0917 123 4567.';
    }
    return [$v, $err];
}
const JUSTIFICATION_MAX = 2000;
const CSAT_LABELS = [1 => 'Very poor', 2 => 'Poor', 3 => 'Okay', 4 => 'Good', 5 => 'Excellent'];
const FINAL_STATUSES    = ['closed', 'cancelled', 'rejected'];
const TICKET_PRIORITIES = ['critical', 'high', 'medium', 'low'];   // most urgent first
const STAFF_ROLES       = ['agent', 'admin'];
// IT Manager and Admin are one role since migration 007 ("IT Manager/Admin"); 'it_manager' is kept only so
// an old account can never slip past the checks.
const APPROVER_ROLES    = ['admin', 'it_manager'];

// Request types and the support teams that receive them (migrations 004 and 007).
const REQUEST_TYPES = [
    'access'   => 'Access Request',
    'incident' => 'Incident Request',
    'service'  => 'Service Request',
];
const REQUEST_TYPE_HELP = [
    'access'   => 'Get access to equipment, software, systems or accounts.',
    'incident' => 'Report something that is broken, unsafe or not as it should be.',
    'service'  => 'Ask the team for a service, a review or a document.',
];
const SUPPORT_GROUPS = [
    'ITG' => 'ITG – Information Technology Group',
    'CCG' => 'CCG – Cost Control Group',
    'TSG' => 'TSG – Technical Services Group',
    'IMS' => 'IMS – Integrated Management System',
];
// Icon for each team on the Create New Ticket cards (includes/icons.php).
const TEAM_ICONS = ['ITG' => 'monitor', 'CCG' => 'calculator', 'TSG' => 'wrench', 'IMS' => 'shield-check'];
const SUPPORT_GROUP_HELP = [
    'ITG' => 'Hardware, software, network, Microsoft, security and other IT services.',
    'CCG' => 'Unit rates, vendor lists, terms of reference and contract support.',
    'TSG' => 'Drawings, technical and design reviews, site technical support, materials and testing.',
    'IMS' => 'Document control, audits, corrective actions, safety, environment and training records.',
];
// Which request types each team takes. A team with one type skips the "Request type" question.
const GROUP_REQUEST_TYPES = [
    'ITG' => ['access', 'incident', 'service'],
    'CCG' => ['service'],
    'TSG' => ['service'],
    'IMS' => ['service', 'incident'],
];

// Where IT staff may move a ticket from each status (PLAN.md §3).
// Closing is a separate, confirmed action from Resolved; cancelling is the requester's only.
const STAFF_TRANSITIONS = [
    'pending_approval' => [],   // only the IT Manager moves it on (decide_approval())
    'rejected'    => [],
    'new'         => ['open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],
    'open'        => ['assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],
    'assigned'    => ['open', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],
    'in_progress' => ['open', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],
    'investigation'  => ['in_progress', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],
    'waiting'        => ['in_progress', 'investigation', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],
    'pending_team'   => ['in_progress', 'investigation', 'waiting', 'pending_vendor', 'on_hold', 'resolved'],
    'pending_vendor' => ['in_progress', 'investigation', 'waiting', 'pending_team', 'on_hold', 'resolved'],
    'on_hold'        => ['in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'resolved'],
    'escalated'   => ['in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],   // set by escalate_ticket()
    'reopened'    => ['in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'resolved'],   // set when the requester reopens
    'resolved'    => ['in_progress', 'closed'],
    'closed'      => [],
    'cancelled'   => [],
];

const TICKET_CONFLICT = 'Someone else changed this ticket a moment ago. Check the latest details and try again.';

// Resolving needs a short note for the requester: what was done (module 1, 2026-11-24).
// Solution note: required, but any length (was 50 words from the Process Map; shortened on request 2026-12-07).
const RESOLUTION_MIN_WORDS = 1;
const RESOLUTION_NEEDED = 'Write a short solution note: what was done to fix it. The requester reads it before confirming the fix.';

function word_count(string $text): int
{
    return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
}

// Teams a ticket can be moved to, and the statuses in which it can be moved (still being worked on).
const TRANSFER_STATUSES = ['new', 'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor',
                           'on_hold', 'escalated', 'reopened'];
const TRANSFER_REASON_MIN = 10;
const SUBJECT_MAX = 150;
const TEXT_MAX    = 10000;

// ---------- Labels (plain words, RULES.md §5.2) ----------

function status_label(string $status, bool $forRequester = false): string
{
    return match ($status) {
        'pending_approval' => 'Waiting for approval',
        'rejected'    => 'Not approved',
        'new'         => 'New',
        'open'        => 'Open',
        'in_progress' => 'In progress',
        'waiting'     => $forRequester ? 'Waiting on you' : 'Waiting on requester',
        'assigned'    => 'Assigned',
        'investigation'  => 'Investigation',
        'pending_team'   => $forRequester ? 'With another team' : 'Pending other team / expert',
        'pending_vendor' => $forRequester ? 'Waiting for a supplier' : 'Pending vendor',
        'on_hold'     => 'On hold',
        'escalated'   => 'Escalated',
        'reopened'    => 'Reopened',
        'resolved'    => 'Resolved',
        'closed'      => 'Closed',
        'cancelled'   => 'Cancelled',
        default       => ucfirst($status),
    };
}

// The Process Map's Priority Matrix: P1 = Critical ... P4 = Low.
const PRIORITY_CODES = ['critical' => 'P1', 'high' => 'P2', 'medium' => 'P3', 'low' => 'P4'];

function priority_label(string $priority): string
{
    return isset(PRIORITY_CODES[$priority]) ? PRIORITY_CODES[$priority] . ' – ' . ucfirst($priority) : ucfirst($priority);
}

// ---------- Traffic light colours (2026-12-15) ----------
// Every priority shows as a red / yellow / green light beside its text (never colour alone). The mapping lives in ONE
// place: these defaults, which the Settings page can change (settings rows "priority_light.<priority>").
const PRIORITY_LIGHTS = ['red' => 'Red', 'yellow' => 'Yellow', 'green' => 'Green'];
const PRIORITY_LIGHT_MEANING = ['red' => 'urgent', 'yellow' => 'normal', 'green' => 'can wait'];
const PRIORITY_LIGHT_DEFAULTS = ['critical' => 'red', 'high' => 'red', 'medium' => 'yellow', 'low' => 'green'];

// priority => 'red' | 'yellow' | 'green' (saved on the Settings page, else the defaults above).
function priority_lights(): array
{
    $saved = saved_settings();
    $out = [];
    foreach (TICKET_PRIORITIES as $p) {
        $v = (string) ($saved["priority_light.{$p}"] ?? '');
        $out[$p] = isset(PRIORITY_LIGHTS[$v]) ? $v : PRIORITY_LIGHT_DEFAULTS[$p];
    }
    return $out;
}

function priority_light(string $priority): string
{
    return priority_lights()[$priority] ?? PRIORITY_LIGHT_DEFAULTS['medium'];
}

// The priorities that currently show a colour, most urgent first (e.g. red => critical, high).
function light_priorities(string $light): array
{
    return array_keys(array_filter(priority_lights(), fn(string $l): bool => $l === $light));
}

// Choices for a "Priority" filter: each colour in use ("Red (P1 + P2)"), then each priority. value => label.
function priority_filter_options(): array
{
    $out = [];
    foreach (PRIORITY_LIGHTS as $light => $name) {
        if ($ps = light_priorities($light)) {
            $out[$light] = $name . ' (' . implode(' + ', array_map(fn(string $p): string => PRIORITY_CODES[$p], $ps)) . ')';
        }
    }
    foreach (TICKET_PRIORITIES as $p) {
        $out[$p] = priority_label($p);
    }
    return $out;
}

// The priorities a filter value stands for: a colour gives its priorities, a priority itself. [] = not a valid choice.
function priority_filter_values(string $value): array
{
    if (isset(PRIORITY_LIGHTS[$value])) {
        return light_priorities($value);
    }
    return in_array($value, TICKET_PRIORITIES, true) ? [$value] : [];
}

// What each status means (the Process Map's Status Matrix, in plain words). Help page and badge tooltips.
const STATUS_DESCRIPTIONS = [
    'pending_approval' => 'The request needs approval from the IT Manager/Admin before IT can start.',
    'new'            => 'The ticket was created and sent by the requester.',
    'open'           => 'The ticket was reviewed and accepted, and is waiting to be assigned to a support person.',
    'assigned'       => 'The ticket is assigned to a support person or subject matter expert for action.',
    'in_progress'    => 'The IT team is working on it: investigating, troubleshooting or fixing.',
    'investigation'  => 'The cause, impact or right fix is being analysed before changes are made.',
    'waiting'        => 'Waiting for the requester to give more information, do something, or confirm the fix.',
    'pending_team'   => 'Waiting for help, input or action from another IT team or a subject matter expert.',
    'pending_vendor' => 'Waiting for an outside vendor, service provider or manufacturer (repair, replacement or support).',
    'on_hold'        => 'Paused for a good reason, such as a scheduled maintenance window, a business decision or another task.',
    'escalated'      => 'Handed on to a higher support tier (see the Escalation Matrix on Service levels).',
    'reopened'       => 'The requester said it is still not fixed, so it is being looked at again.',
    'resolved'       => 'IT finished the work and is waiting for the requester to confirm before it is closed.',
    'closed'         => 'Done: confirmed by the requester, or closed automatically after the waiting period.',
    'cancelled'      => 'Cancelled because the request is no longer needed.',
    'rejected'       => 'Not approved: failed approval, policy, not enough justification or another business reason.',
];

// Migration 013 (Process Map): the new statuses, create-ticket fields, escalation tiers and ticket numbers.
function process_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute(['013_process_map']);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

// May a ticket be moved to $status now? The Process Map statuses only once migration 013 has run.
function status_usable(string $status): bool
{
    return !in_array($status, PROCESS_STATUSES, true) || process_ready();
}

// The escalation choices offered now: Tier 2-5 after migration 013, the three older levels before.
function escalation_levels(): array
{
    return process_ready() ? ESCALATION_TIERS : ESCALATION_LEVELS;
}

function priority_help(string $priority): string
{
    return match ($priority) {
        'critical' => 'The whole office or a key system is down.',
        'high'     => 'I cannot do my work.',
        'medium'   => 'Something is broken or slow, but I can still work.',
        'low'      => 'A request or a question.',
        default    => '',
    };
}

function category_display(?string $name, ?string $parentName): string
{
    return $parentName ? $parentName . ' › ' . $name : (string) $name;
}

function role_label(string $role): string
{
    return match ($role) {
        'admin', 'it_manager' => 'IT Manager/Admin',
        default      => ucfirst($role),
    };
}

function request_type_label(?string $type): string
{
    return $type === null ? 'General' : (REQUEST_TYPES[$type] ?? ucfirst($type));   // null: raised before request types existed
}

function support_group_label(?string $group, bool $short = false): string
{
    if ($group === null) {
        return 'Not set';
    }
    return $short ? $group : (SUPPORT_GROUPS[$group] ?? $group);
}

function approval_label(string $status): string
{
    return match ($status) {
        'not_required' => 'Not required',
        'pending'      => 'Waiting for IT Manager/Admin',
        'approved'     => 'Approved',
        'rejected'     => 'Not approved',
        default        => ucfirst($status),
    };
}

// ---------- Permissions (the ONE place these are decided, RULES.md §4.3) ----------
// The role decides which tickets someone works with; the boxes on Roles & permissions (lib/permissions.php,
// user_can()) decide what they may do with them. Admins always may.

function is_staff(array $user): bool
{
    return in_array($user['role'], STAFF_ROLES, true);
}

function is_requester(array $user, array $ticket): bool
{
    return (int) $ticket['requester_id'] === (int) $user['id'];
}

// May approve or reject requests: the IT Manager/Admin, or a role given "Approvals: Approve".
function is_approver(array $user): bool
{
    return in_array($user['role'], APPROVER_ROLES, true) || user_can($user, 'approvals.approve');
}

// May open Ticket Approvals and read the requests waiting there ("Approvals: View").
function can_see_approvals(array $user): bool
{
    return in_array($user['role'], APPROVER_ROLES, true) || user_can($user, 'approvals.view');
}

// The support team an agent works in, or null if they work both (admins always see both).
function user_group(array $user): ?string
{
    $g = $user['support_group'] ?? null;
    return ($user['role'] === 'agent' && isset(SUPPORT_GROUPS[$g])) ? $g : null;
}

// A ticket reaches the support teams only once it needs no approval or has been approved.
function ticket_released(array $ticket): bool
{
    return in_array($ticket['approval_status'] ?? 'not_required', ['not_required', 'approved'], true);
}

function can_view_ticket(array $user, array $ticket): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if (is_requester($user, $ticket) && user_can($user, 'tickets.view')) {
        return true;
    }
    if ($user['role'] === 'agent' && user_can($user, 'tickets.view') && staff_works_ticket($user, $ticket)) {
        return true;
    }
    // Approvers read the requests that needed approval (not every ticket).
    return can_see_approvals($user) && (int) $ticket['requires_approval'] === 1;
}

// In this staff member's queue: admins every ticket, an agent the released tickets of their team.
function staff_works_ticket(array $user, array $ticket): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    $group = user_group($user);
    return $user['role'] === 'agent' && ticket_released($ticket) && ($group === null || $ticket['support_group'] === $group);
}

// Why this person may not move the ticket to $to, or null. Resolving and closing need "Tickets: Resolve";
// working an unassigned ticket assigns it to them, which needs "Assignments: Assign".
function staff_status_problem(array $user, array $ticket, string $to): ?string
{
    if (in_array($to, ['resolved', 'closed'], true) && !user_can($user, 'tickets.resolve')) {
        return 'You may not resolve or close tickets. Ask your IT Manager/Admin.';
    }
    if ($ticket['assignee_id'] === null && !user_can($user, 'assign.assign')) {
        return 'Nobody is assigned to this ticket yet. Ask someone who can assign tickets to give it to you first.';
    }
    return null;
}

// Assign, change status/priority/category, write internal notes. Not while waiting for approval.
function can_edit_ticket(array $user, array $ticket): bool
{
    return is_staff($user) && user_can($user, 'tickets.edit') && can_view_ticket($user, $ticket) && ticket_released($ticket)
        && !in_array($ticket['status'], FINAL_STATUSES, true) && $ticket['status'] !== 'pending_approval';
}

// IT Manager (or admin) approves or rejects. Nobody approves their own request.
function can_approve_ticket(array $user, array $ticket): bool
{
    return is_approver($user) && !is_requester($user, $ticket)
        && $ticket['status'] === 'pending_approval' && $ticket['approval_status'] === 'pending'
        && !moved_into_approval_by($user, $ticket);
}

// True when this person moved the ticket to another team and that move sent it to approval: they may not approve
// their own move (another IT Manager/Admin decides), just as nobody approves their own request.
function moved_into_approval_by(array $user, array $ticket): bool
{
    $st = db()->prepare("SELECT actor_id FROM ticket_events WHERE ticket_id = ? AND event = 'transferred' ORDER BY id DESC LIMIT 1");
    $st->execute([(int) $ticket['id']]);
    $mover = $st->fetchColumn();
    return $mover !== false && (int) $mover === (int) $user['id'];
}

function can_reply(array $user, array $ticket): bool
{
    if (!can_view_ticket($user, $ticket) || in_array($ticket['status'], FINAL_STATUSES, true)) {
        return false;
    }
    // While waiting for approval the conversation is between the requester and the approver.
    if ($ticket['status'] === 'pending_approval') {
        return (is_requester($user, $ticket) && user_can($user, 'tickets.edit')) || is_approver($user);
    }
    if (is_staff($user) && user_can($user, 'tickets.edit')) {
        return true;
    }
    // A requester answers a resolved ticket by reopening it (see reopen_ticket()). Approvers who only read
    // approved requests do not work them.
    return is_requester($user, $ticket) && user_can($user, 'tickets.edit') && $ticket['status'] !== 'resolved';
}

// Not when other people's reports were merged into it: their problem would be left behind (module 10).
function can_cancel_ticket(array $user, array $ticket): bool
{
    return is_requester($user, $ticket) && user_can($user, 'tickets.edit')
        && in_array($ticket['status'], ['new', 'pending_approval'], true) && !has_merged_duplicates($ticket);
}

function can_reopen_ticket(array $user, array $ticket): bool
{
    return is_requester($user, $ticket) && user_can($user, 'tickets.edit') && $ticket['status'] === 'resolved';
}

// ---------- Lookups ----------

// PMSG-2026-000123 (before migration 013) or INC-2026-0001 / SRE-2026-0001 / ARE-2026-0001 (Process Map).
function valid_reference_format(string $ref): bool
{
    return (bool) preg_match('/^[A-Z]{2,10}-\d{4}-\d{4,10}$/', $ref);
}

// Ticket number prefix per request type (the Process Map; CHR is kept for Change Requests once they exist).
const TYPE_PREFIXES = ['incident' => 'INC', 'service' => 'SRE', 'access' => 'ARE'];

// The next number for a type and year, e.g. INC-2026-0007. Runs inside the create transaction: the counter row
// is updated with LAST_INSERT_ID(), so two tickets raised at the same moment never get the same number.
function next_type_reference(string $type, int $year): string
{
    $prefix = TYPE_PREFIXES[$type] ?? (string) cfg('ticket_prefix');
    db()->prepare('INSERT INTO ticket_counters (prefix, year, last_number) VALUES (?, ?, LAST_INSERT_ID(1))
                   ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)')->execute([$prefix, $year]);
    $n = (int) db()->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    return sprintf('%s-%d-%04d', $prefix, $year, $n);
}

function find_ticket(string $ref): ?array
{
    if (!valid_reference_format($ref)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT t.*, r.full_name AS requester_name, r.email AS requester_email,
                a.full_name AS assignee_name, c.name AS category_name, pc.name AS parent_category_name,
                d.name AS department_name, ap.full_name AS approver_name
         FROM tickets t
         JOIN users r            ON r.id = t.requester_id
         LEFT JOIN users a       ON a.id = t.assignee_id
         LEFT JOIN users ap      ON ap.id = t.approver_id
         JOIN categories c       ON c.id = t.category_id
         LEFT JOIN categories pc ON pc.id = c.parent_id
         LEFT JOIN departments d ON d.id = t.department_id
         WHERE t.reference = ?'
    );
    $st->execute([$ref]);
    return $st->fetch() ?: null;
}

// People who can work tickets of a support team: agents of that team, agents who work every team, and admins.
// $group null = everyone in support (for tickets from before support teams existed).
function staff_members(?string $group = null): array
{
    $st = db()->prepare(
        "SELECT id, full_name, role, support_group FROM users
         WHERE is_active = 1 AND (role = 'admin' OR (role = 'agent' AND (? IS NULL OR support_group IS NULL OR support_group = ?)))
         ORDER BY full_name"
    );
    $st->execute([$group, $group]);
    return $st->fetchAll();
}

function find_staff(int $id, ?string $group = null): ?array
{
    $st = db()->prepare(
        "SELECT id, full_name FROM users
         WHERE id = ? AND is_active = 1 AND (role = 'admin' OR (role = 'agent' AND (? IS NULL OR support_group IS NULL OR support_group = ?)))"
    );
    $st->execute([$id, $group, $group]);
    return $st->fetch() ?: null;
}

// Active categories as [{id, name, request_type, support_group, children: [{id, name}, ...]}, ...].
// Parents with children are group headings only.
// $scope: optional 'request_type' and 'support_group' keys; a null value matches the original categories.
function category_groups(array $scope = []): array
{
    $where = ['is_active = 1'];
    $params = [];
    foreach (['request_type', 'support_group'] as $col) {
        if (array_key_exists($col, $scope)) {
            $where[] = "{$col} <=> ?";
            $params[] = $scope[$col];
        }
    }
    $st = db()->prepare(
        'SELECT id, name, parent_id, request_type, support_group FROM categories WHERE ' . implode(' AND ', $where)
        . ' ORDER BY sort_order, name'
    );
    $st->execute($params);
    $rows = $st->fetchAll();
    $groups = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $groups[(int) $r['id']] = ['id' => (int) $r['id'], 'name' => $r['name'], 'request_type' => $r['request_type'],
                                       'support_group' => $r['support_group'], 'children' => []];
        }
    }
    foreach ($rows as $r) {
        if ($r['parent_id'] !== null && isset($groups[(int) $r['parent_id']])) {
            $groups[(int) $r['parent_id']]['children'][] = ['id' => (int) $r['id'], 'name' => $r['name']];
        }
    }
    return array_values($groups);
}

// The categories staff may move a ticket to: same request type and team (original categories for older tickets).
function ticket_category_scope(array $ticket): array
{
    return $ticket['request_type'] === null
        ? ['request_type' => null, 'support_group' => null]
        : ['request_type' => $ticket['request_type'], 'support_group' => $ticket['support_group']];
}

// A category a ticket may be filed under: active, and not a heading that has sub-categories.
function find_selectable_category(int $id): ?array
{
    $st = db()->prepare(
        'SELECT c.id, c.name, c.request_type, c.support_group, c.requires_approval, p.name AS parent_name,
                (SELECT COUNT(*) FROM categories k WHERE k.parent_id = c.id AND k.is_active = 1) AS kids
         FROM categories c LEFT JOIN categories p ON p.id = c.parent_id
         WHERE c.id = ? AND c.is_active = 1 AND (c.parent_id IS NULL OR p.is_active = 1)'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return ($row && (int) $row['kids'] === 0) ? $row : null;
}

// ---------- Request catalog (new-ticket form) ----------

// Every active catalog entry, shaped for the form:
// [group => [type => [ {id, name, description, approval, children: [{id, name, approval}]} ]]].
// Incident categories have no children: the category itself is what the employee picks.
function request_catalog(): array
{
    $rows = db()->query(
        "SELECT id, name, parent_id, request_type, support_group, requires_approval, description
         FROM categories
         WHERE is_active = 1 AND request_type IS NOT NULL AND support_group IS NOT NULL
         ORDER BY sort_order, name"
    )->fetchAll();
    $parents = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $parents[(int) $r['id']] = ['id' => (int) $r['id'], 'name' => $r['name'], 'description' => (string) $r['description'],
                                        'approval' => (int) $r['requires_approval'] === 1, 'children' => [],
                                        'group' => $r['support_group'], 'type' => $r['request_type']];
        }
    }
    foreach ($rows as $r) {
        $pid = (int) $r['parent_id'];
        if ($r['parent_id'] !== null && isset($parents[$pid])
            && $parents[$pid]['group'] === $r['support_group'] && $parents[$pid]['type'] === $r['request_type']) {
            $parents[$pid]['children'][] = ['id' => (int) $r['id'], 'name' => $r['name'],
                                            'approval' => (int) $r['requires_approval'] === 1];
        }
    }
    $catalog = [];
    foreach (GROUP_REQUEST_TYPES as $group => $types) {
        foreach ($types as $type) {
            $catalog[$group][$type] = [];
        }
    }
    foreach ($parents as $p) {
        if (isset($catalog[$p['group']][$p['type']])) {
            $catalog[$p['group']][$p['type']][] = $p;
        }
    }
    return $catalog;
}

// Checks the employee's chain of choices against the catalog and returns [leaf category, null] or [null, message].
// The leaf decides routing and approval; nothing about routing is taken from the browser.
// $form: support_group, request_type, category (top level id), subcategory (id, 0 when the category has none).
function resolve_request(array $form, array $catalog): array
{
    $group = $form['support_group'];
    if (!isset(GROUP_REQUEST_TYPES[$group])) {
        return [null, 'Choose the team that should handle your request: ' . implode(', ', array_keys(SUPPORT_GROUPS)) . '.'];
    }
    $type = $form['request_type'];
    if (!in_array($type, GROUP_REQUEST_TYPES[$group], true)) {
        return [null, 'Choose a request type: ' . implode(' or ', array_map(fn($t) => REQUEST_TYPES[$t], GROUP_REQUEST_TYPES[$group])) . '.'];
    }
    $category = null;
    foreach ($catalog[$group][$type] ?? [] as $c) {
        if ($c['id'] === $form['category']) {
            $category = $c;
        }
    }
    if (!$category) {
        return [null, 'Choose a category from the list for a ' . strtolower(REQUEST_TYPES[$type]) . '.'];
    }
    $leafId = 0;
    if (!$category['children']) {
        $leafId = $category['id'];
    } else {
        foreach ($category['children'] as $child) {
            if ($child['id'] === $form['subcategory']) {
                $leafId = $child['id'];
            }
        }
    }
    $leaf = $leafId ? find_selectable_category($leafId) : null;
    if (!$leaf || $leaf['support_group'] !== $group || $leaf['request_type'] !== $type) {
        return [null, 'Choose a sub-category under ' . $category['name'] . '.'];
    }
    return [$leaf, null];
}

function active_departments(): array
{
    return db()->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();
}

function department_is_active(int $id): bool
{
    $st = db()->prepare('SELECT 1 FROM departments WHERE id = ? AND is_active = 1');
    $st->execute([$id]);
    return (bool) $st->fetchColumn();
}

// ---------- Validation ----------

function clean_text(string $text): string
{
    // Normalise line endings, strip control characters (keep tab/newline), trim.
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    return trim($text);
}

function clean_line(string $text): string
{
    return trim((string) preg_replace('/\s+/u', ' ', clean_text($text)));
}

// Returns an error message for the new-ticket form, or null if it is valid.
// $needsApproval: the chosen category needs IT Manager/Admin approval (then a justification is required, Phase 4).
// [field, message] for the first problem in the new-ticket form, or null. The field name lets the form show the
// message under that field (UI-REVIEW E5); new_ticket_problem() gives the message only.
function new_ticket_check(array $form, bool $needsApproval = false): ?array
{
    $len = mb_strlen($form['subject']);
    if ($len < 5 || $len > SUBJECT_MAX) {
        return ['subject', 'Give the ticket a short subject between 5 and ' . SUBJECT_MAX . ' characters, e.g. "Printer on 2nd floor is jammed".'];
    }
    if (phase4_ready()) {
        if (!in_array($form['impact'] ?? '', LEVELS, true)) {
            return ['impact', 'Choose how many people are affected.'];
        }
        if (!in_array($form['urgency'] ?? '', LEVELS, true)) {
            return ['urgency', 'Choose how much this stops your work.'];
        }
        if (mb_strlen((string) ($form['location'] ?? '')) > LOCATION_MAX) {
            return ['location', 'Keep the location under ' . LOCATION_MAX . ' characters, e.g. "Head office, 3rd floor".'];
        }
        $just = mb_strlen((string) ($form['justification'] ?? ''));
        if ($needsApproval && ($just < 10 || $just > JUSTIFICATION_MAX)) {
            return ['justification', 'This request needs approval: explain why you need it (10 to ' . JUSTIFICATION_MAX . ' characters).'];
        }
    }
    if (!in_array($form['priority'], TICKET_PRIORITIES, true)) {
        return ['priority', 'Choose how urgent this is.'];
    }
    if ($form['department_id'] !== 0 && !department_is_active($form['department_id'])) {
        return ['department_id', 'Choose your department from the list, or leave it blank.'];
    }
    $len = mb_strlen($form['description']);
    if ($len < 10 || $len > TEXT_MAX) {
        return ['description', 'Describe the problem in 10 to ' . TEXT_MAX . ' characters: what happened, when, and any error message.'];
    }
    return null;
}

function new_ticket_problem(array $form, bool $needsApproval = false): ?string
{
    return new_ticket_check($form, $needsApproval)[1] ?? null;
}

function comment_problem(string $body): ?string
{
    if ($body === '') {
        return 'Write a message before sending.';
    }
    if (mb_strlen($body) > TEXT_MAX) {
        return 'Your message is too long. Keep it under ' . TEXT_MAX . ' characters, or attach a text file.';
    }
    return null;
}

// ---------- Writes ----------

// [first reply, resolve] in minutes. Before Phase 4: calendar minutes ('sla_targets'). With Phase 4 (migration 009):
// OFFICE minutes ('sla_office_targets'), where one "day" is one office day (08:00-17:00 = 540 minutes), so the
// same promises ("High: 1 day") still mean what they say.
const SLA_OFFICE_DEFAULTS = [
    'critical' => ['response' => 30,  'resolution' => 240],    // 30 min / 4 office hours
    'high'     => ['response' => 120, 'resolution' => 540],    // 2 h / 1 office day
    'medium'   => ['response' => 240, 'resolution' => 1620],   // 4 h / 3 office days
    'low'      => ['response' => 540, 'resolution' => 2700],   // 1 office day / 5 office days
];

// Since migration 010 a target saved on the Settings page wins ("1d" = one office day of the current office hours).
function sla_minutes(string $priority): array
{
    if (!phase4_ready()) {
        $t = cfg('sla_targets')[$priority] ?? ['response' => 240, 'resolution' => 4320];
        return [(int) $t['response'], (int) $t['resolution']];
    }
    $out = sla_config_minutes($priority);
    $saved = saved_settings();
    $h = office_hours();
    foreach (['response', 'resolution'] as $i => $k) {
        $parts = setting_target_parts($saved["sla.{$priority}.{$k}"] ?? '');
        if ($parts) {
            $out[$i] = setting_target_minutes($parts[0], $parts[1], $h ? $h[2] - $h[1] : 540);
        }
    }
    return $out;
}

// The office-minute targets from config.php (or the built-in defaults).
function sla_config_minutes(string $priority): array
{
    $t = (cfg('sla_office_targets') ?? [])[$priority] ?? SLA_OFFICE_DEFAULTS[$priority] ?? SLA_OFFICE_DEFAULTS['medium'];
    return [(int) $t['response'], (int) $t['resolution']];
}

// Runs $fn inside a transaction. $fn returns null (commit) or an error message (roll back).
// $fn receives an array (by reference) to record files it saved, which are deleted again on failure.
function ticket_transaction(callable $fn): ?string
{
    $pdo = db();
    $moved = [];
    $pdo->beginTransaction();
    try {
        $error = $fn($moved);
        if ($error === null) {
            $pdo->commit();
            return null;
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        $pdo->rollBack();
        discard_files($moved);
        throw $e;
    }
    discard_files($moved);
    return $error;
}

function add_event(int $ticketId, ?int $actorId, string $event, ?string $old = null, ?string $new = null): void
{
    db()->prepare('INSERT INTO ticket_events (ticket_id, actor_id, event, old_value, new_value) VALUES (?, ?, ?, ?, ?)')
        ->execute([$ticketId, $actorId, $event,
                   $old !== null ? mb_substr($old, 0, 150) : null,
                   $new !== null ? mb_substr($new, 0, 150) : null]);
}

// Creates the ticket with its first timeline event and attachments. Returns the new reference.
// $leaf is the category from resolve_request(): it decides the request type, the support team and
// whether the IT Manager must approve first. Approval-bound tickets start as 'pending_approval'
// with no due times; the clock starts when the IT Manager approves (decide_approval()).
function create_ticket(array $user, array $form, array $leaf, array $files): string
{
    $reference = '';
    ticket_transaction(function (array &$moved) use ($user, $form, $leaf, $files, &$reference): ?string {
        $needsApproval = (int) $leaf['requires_approval'] === 1;
        $p4 = phase4_ready();
        $dueValues = [];
        if ($needsApproval) {
            $status = 'pending_approval';
            $due = 'NULL, NULL';
        } elseif ($p4) {
            $status = 'new';
            $due = '?, ?';
            $dueValues = office_due_times(sla_time(new DateTimeImmutable()), $form['priority']);
        } else {
            [$respond, $resolve] = sla_minutes($form['priority']);
            $status = 'new';
            $due = "NOW() + INTERVAL {$respond} MINUTE, NOW() + INTERVAL {$resolve} MINUTE";
        }
        $extraCols = $p4 ? ', impact, urgency, location, justification' : '';
        $extraMarks = $p4 ? ', ?, ?, ?, ?' : '';
        $extra = $p4 ? [$form['impact'] ?? null, $form['urgency'] ?? null,
                        ($form['location'] ?? '') !== '' ? $form['location'] : null,
                        $needsApproval && ($form['justification'] ?? '') !== '' ? $form['justification'] : null] : [];
        if (process_ready()) {   // contact number, affected user / asset, device name (migration 013)
            foreach (array_keys(PROCESS_FIELDS) as $k) {
                $extraCols .= ", {$k}";
                $extraMarks .= ', ?';
                $extra[] = ($form[$k] ?? '') !== '' ? $form[$k] : null;
            }
        }
        if (assets_ready() && (int) ($form['asset_id'] ?? 0) > 0) {   // one of the requester's own assets (migration 014)
            $extraCols .= ', asset_id';
            $extraMarks .= ', ?';
            $extra[] = (int) $form['asset_id'];
        }
        db()->prepare(
            "INSERT INTO tickets (requester_id, category_id, request_type, support_group, requires_approval, approval_status,
                                  department_id, subject, description, priority, status{$extraCols}, due_response_at, due_resolution_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?{$extraMarks}, {$due})"
        )->execute(array_merge([(int) $user['id'], (int) $leaf['id'], $leaf['request_type'], $leaf['support_group'],
                    $needsApproval ? 1 : 0, $needsApproval ? 'pending' : 'not_required',
                    $form['department_id'] ?: null, $form['subject'], $form['description'], $form['priority'], $status],
                    $extra, $dueValues));
        $id = (int) db()->lastInsertId();

        if (process_ready()) {   // INC- / SRE- / ARE-2026-0001 (Process Map)
            $year = (int) db()->query('SELECT YEAR(created_at) FROM tickets WHERE id = ' . $id)->fetchColumn();
            db()->prepare('UPDATE tickets SET reference = ? WHERE id = ?')
                ->execute([next_type_reference((string) $leaf['request_type'], $year), $id]);
        } else {
            db()->prepare("UPDATE tickets SET reference = CONCAT(?, '-', YEAR(created_at), '-', LPAD(id, 6, '0')) WHERE id = ?")
                ->execute([(string) cfg('ticket_prefix'), $id]);
        }
        $st = db()->prepare('SELECT reference FROM tickets WHERE id = ?');
        $st->execute([$id]);
        $reference = (string) $st->fetchColumn();

        add_event($id, (int) $user['id'], 'created');
        if ($needsApproval) {
            add_event($id, null, 'approval_requested', null, (string) $leaf['support_group']);
        }
        store_uploads($files, $id, null, (int) $user['id'], $moved);
        if (in_array($form['priority'], TOP_MANAGEMENT_PRIORITIES, true)) {
            notify_top_management(['id' => $id, 'reference' => $reference, 'subject' => $form['subject']],
                "{$reference} was raised as " . priority_label($form['priority']) . " by {$user['full_name']}: \"{$form['subject']}\""
                . ($needsApproval ? ' (waiting for approval).' : '.'));
        }
        // Straight to the specialist for this category (migration 015); otherwise the whole team hears of it.
        $autoTo = $needsApproval ? null : auto_assign_ticket($id, false, $auto);
        $created = ['id' => $id, 'subject' => $form['subject'], 'requester_id' => (int) $user['id'],
                    'support_group' => $leaf['support_group'], 'assignee_id' => null];
        notify_ticket_created($created, $needsApproval, (string) $user['full_name'], $autoTo !== null);
        if ($autoTo !== null) {   // after "sent to ITG support": "<specialist> is now working on it"
            notify_assigned($created, (int) $auto['id'], $autoTo, 0);
        }
        audit('ticket_created', null, $reference . ' (' . $leaf['request_type'] . ', ' . $leaf['support_group'] . ', '
            . $form['priority'] . ($needsApproval ? ', needs approval' : '') . ')');
        return null;
    });
    return $reference;
}

// The IT Manager's decision. Approve: the ticket goes to its support team as New and the due times start now.
// Reject: the ticket ends as Not approved. The comment (required when rejecting) is shown to the requester.
function decide_approval(array $actor, array $ticket, bool $approve, string $comment): ?string
{
    if (!can_approve_ticket($actor, $ticket)) {
        if (is_requester($actor, $ticket)) {
            return 'You cannot approve your own request. Another IT Manager/Admin has to decide.';
        }
        return moved_into_approval_by($actor, $ticket) && $ticket['status'] === 'pending_approval'
            ? 'You moved this ticket into a category that needs approval, so another IT Manager/Admin has to decide.'
            : 'This request is no longer waiting for approval.';
    }
    if (!$approve && mb_strlen($comment) < 5) {
        return 'Tell the requester why the request is not approved (at least 5 characters).';
    }
    if (mb_strlen($comment) > 1000) {
        return 'Keep the approval comment under 1000 characters.';
    }
    [$respond, $resolve] = sla_minutes((string) $ticket['priority']);
    return ticket_transaction(function (array &$moved) use ($actor, $ticket, $approve, $comment, $respond, $resolve): ?string {
        $dueValues = [];
        if ($approve && phase4_ready()) {   // the office-hours clock starts now
            $set = "status = 'new', approval_status = 'approved', due_response_at = ?, due_resolution_at = ?";
            $dueValues = office_due_times(sla_time(new DateTimeImmutable()), (string) $ticket['priority']);
        } else {
            $set = $approve
                ? "status = 'new', approval_status = 'approved',
                   due_response_at = NOW() + INTERVAL {$respond} MINUTE, due_resolution_at = NOW() + INTERVAL {$resolve} MINUTE"
                : "status = 'rejected', approval_status = 'rejected', closed_at = NOW()";
        }
        $st = db()->prepare(
            "UPDATE tickets SET {$set}, approver_id = ?, approval_decided_at = NOW(), approval_comment = ?
             WHERE id = ? AND status = 'pending_approval' AND approval_status = 'pending'"
        );
        $st->execute(array_merge($dueValues, [(int) $actor['id'], $comment !== '' ? $comment : null, (int) $ticket['id']]));
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        if ($comment !== '') {
            insert_comment($actor, $ticket, $comment, false, [], $moved, false);
        }
        add_event((int) $ticket['id'], (int) $actor['id'], $approve ? 'approved' : 'rejected', null, (string) $ticket['support_group']);
        add_event((int) $ticket['id'], (int) $actor['id'], 'status_changed', 'pending_approval', $approve ? 'new' : 'rejected');
        $autoTo = $approve ? auto_assign_ticket((int) $ticket['id']) : null;   // the specialist, if there is one
        notify_approval_decided($ticket, $approve, $comment, $actor, $autoTo !== null);
        audit($approve ? 'ticket_approved' : 'ticket_rejected', (int) $ticket['requester_id'], (string) $ticket['reference']);
        return null;
    });
}

// Status change + timeline + audit. Caller checks the transition and runs the transaction.
// Returns false if the ticket changed since it was loaded.
function write_status(array $ticket, string $to, int $actorId, ?int $assigneeId): bool
{
    $from = (string) $ticket['status'];
    $set = 'status = ?, assignee_id = ?';
    $values = [$to, $assigneeId];
    if ($to === 'resolved') {
        $set .= ', resolved_at = NOW()';
    } elseif ($from === 'resolved' && $to !== 'closed') {   // reopened: no longer resolved. Closing keeps the time.
        $set .= ', resolved_at = NULL';
    }
    if (in_array($to, FINAL_STATUSES, true)) {
        $set .= ', closed_at = NOW()';
    }
    // Office-hours SLA (Phase 4): the clock stops while waiting on the requester; when the ticket moves on,
    // the due times move later by the office time it waited.
    if (phase4_ready()) {
        if ($to === 'waiting' && $from !== 'waiting') {
            $set .= ', sla_paused_at = NOW()';
        } elseif ($from === 'waiting' && !empty($ticket['sla_paused_at'])) {
            $paused = office_minutes_between(new DateTimeImmutable((string) $ticket['sla_paused_at']), new DateTimeImmutable());
            $set .= ', sla_paused_at = NULL, sla_paused_minutes = sla_paused_minutes + ?, sla_warned_at = NULL, sla_breached_at = NULL';
            $values[] = $paused;
            if ($ticket['due_resolution_at']) {
                $set .= ', due_resolution_at = ?';
                $values[] = sla_time(add_office_minutes(new DateTimeImmutable((string) $ticket['due_resolution_at']), $paused));
            }
            if ($ticket['due_response_at'] && !$ticket['first_response_at']) {
                $set .= ', due_response_at = ?';
                $values[] = sla_time(add_office_minutes(new DateTimeImmutable((string) $ticket['due_response_at']), $paused));
            }
        }
    }
    $st = db()->prepare("UPDATE tickets SET {$set} WHERE id = ? AND status = ?");
    $st->execute(array_merge($values, [(int) $ticket['id'], $from]));
    if ($st->rowCount() !== 1) {
        return false;
    }
    add_event((int) $ticket['id'], $actorId, 'status_changed', $from, $to);
    audit('ticket_status', null, "{$ticket['reference']}: {$from} -> {$to}", $actorId);
    notify_status_changed($ticket, $from, $to, $actorId, $assigneeId);
    return true;
}

// IT staff moves a ticket along the workflow. An unassigned ticket is assigned to whoever moves it.
function change_status(array $actor, array $ticket, string $to): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    $from = (string) $ticket['status'];
    if (!in_array($to, STAFF_TRANSITIONS[$from] ?? [], true) || !status_usable($to)) {
        return 'A ticket that is ' . status_label($from) . ' cannot be moved to ' . status_label($to) . '.';
    }
    if ($problem = staff_status_problem($actor, $ticket, $to)) {
        return $problem;
    }
    if ($to === 'resolved') {
        return RESOLUTION_NEEDED;   // resolving goes through resolve_ticket(), with the note
    }
    return ticket_transaction(function () use ($actor, $ticket, $to): ?string {
        $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : (int) $actor['id'];
        if (!write_status($ticket, $to, (int) $actor['id'], $assignee)) {
            return TICKET_CONFLICT;
        }
        if ($ticket['assignee_id'] === null) {
            add_event((int) $ticket['id'], (int) $actor['id'], 'assigned', null, $actor['full_name']);
            audit('ticket_assigned', (int) $actor['id'], "{$ticket['reference']}: nobody -> {$actor['full_name']}");
            notify_assigned($ticket, (int) $actor['id'], (string) $actor['full_name'], (int) $actor['id']);
        }
        return null;
    });
}

// $assigneeId null = unassign. New tickets become Open when assigned; Open goes back to New when unassigned.
function assign_ticket(array $actor, array $ticket, ?int $assigneeId): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    if (!user_can($actor, 'assign.assign')) {
        return 'You may not assign tickets. Ask your IT Manager/Admin.';
    }
    $current = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null;
    if ($current === $assigneeId) {
        return $assigneeId === null ? 'The ticket is already unassigned.' : $ticket['assignee_name'] . ' is already assigned.';
    }
    $assignee = null;
    if ($assigneeId !== null) {
        $assignee = find_staff($assigneeId, $ticket['support_group']);
        if (!$assignee) {
            return 'Choose an active member of the ' . support_group_label($ticket['support_group'], true) . ' support team.';
        }
    }
    $from = (string) $ticket['status'];
    $to = $from;
    if ($assigneeId !== null && process_ready() && in_array($from, ['new', 'open'], true)) {
        $to = 'assigned';   // Process Map: New -> Open (accepted) -> Assigned (someone has it)
    } elseif ($assigneeId !== null && $from === 'new') {
        $to = 'open';
    } elseif ($assigneeId === null) {
        if (!in_array($from, ['new', 'open', 'assigned'], true)) {
            return 'A ticket that is ' . status_label($from) . ' needs an owner. Assign it to someone else instead.';
        }
        $to = 'new';
    }

    return ticket_transaction(function () use ($actor, $ticket, $assigneeId, $assignee, $current, $from, $to): ?string {
        $st = db()->prepare('UPDATE tickets SET assignee_id = ?, status = ? WHERE id = ? AND status = ? AND assignee_id <=> ?');
        $st->execute([$assigneeId, $to, (int) $ticket['id'], $from, $current]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        $oldName = $ticket['assignee_name'] ?? null;
        $newName = $assignee['full_name'] ?? null;
        add_event((int) $ticket['id'], (int) $actor['id'], 'assigned', $oldName, $newName);
        audit('ticket_assigned', $assigneeId, $ticket['reference'] . ': ' . ($oldName ?? 'nobody') . ' -> ' . ($newName ?? 'nobody'));
        if ($assigneeId !== null) {
            notify_assigned($ticket, $assigneeId, (string) $newName, (int) $actor['id']);
        }
        if ($to !== $from) {
            add_event((int) $ticket['id'], (int) $actor['id'], 'status_changed', $from, $to);
            audit('ticket_status', null, "{$ticket['reference']}: {$from} -> {$to}");
        }
        return null;
    });
}

// Changing priority recalculates the due times from when the ticket was raised.
function change_priority(array $actor, array $ticket, string $priority): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    if (!in_array($priority, TICKET_PRIORITIES, true)) {
        return 'Choose a valid priority.';
    }
    if ($priority === $ticket['priority']) {
        return 'The priority is already ' . priority_label($priority) . '.';
    }
    [$respond, $resolve] = sla_minutes($priority);
    return ticket_transaction(function () use ($actor, $ticket, $priority, $respond, $resolve): ?string {
        if (phase4_ready()) {
            // Office hours from when the clock started (approval, or raising the ticket), plus time spent waiting.
            $start = $ticket['approval_status'] === 'approved' && $ticket['approval_decided_at']
                ? (string) $ticket['approval_decided_at'] : (string) $ticket['created_at'];
            [$dueResp, $dueRes] = office_due_times($start, $priority, (int) ($ticket['sla_paused_minutes'] ?? 0));
            $st = db()->prepare('UPDATE tickets SET priority = ?, due_response_at = ?, due_resolution_at = ?,
                                 sla_warned_at = NULL, sla_breached_at = NULL WHERE id = ? AND priority = ?');
            $st->execute([$priority, $dueResp, $dueRes, (int) $ticket['id'], $ticket['priority']]);
        } else {
            $st = db()->prepare(
                "UPDATE tickets SET priority = ?,
                        due_response_at = created_at + INTERVAL {$respond} MINUTE,
                        due_resolution_at = created_at + INTERVAL {$resolve} MINUTE
                 WHERE id = ? AND priority = ?"
            );
            $st->execute([$priority, (int) $ticket['id'], $ticket['priority']]);
        }
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        add_event((int) $ticket['id'], (int) $actor['id'], 'priority_changed', $ticket['priority'], $priority);
        notify_priority_changed($ticket, $priority, $actor);
        return null;
    });
}

function change_category(array $actor, array $ticket, int $categoryId): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    $category = find_selectable_category($categoryId);
    $scope = ticket_category_scope($ticket);
    if (!$category || $category['request_type'] !== $scope['request_type'] || $category['support_group'] !== $scope['support_group']) {
        return 'Choose a category from the list. It must stay within the same request type and team.';
    }
    if ((int) $category['id'] === (int) $ticket['category_id']) {
        return 'The ticket is already in that category.';
    }
    return ticket_transaction(function () use ($actor, $ticket, $category): ?string {
        $st = db()->prepare('UPDATE tickets SET category_id = ? WHERE id = ? AND category_id = ?');
        $st->execute([(int) $category['id'], (int) $ticket['id'], (int) $ticket['category_id']]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        add_event((int) $ticket['id'], (int) $actor['id'], 'category_changed',
            category_display($ticket['category_name'], $ticket['parent_category_name']),
            category_display($category['name'], $category['parent_name']));
        return null;
    });
}

// Inserts a comment and its files. Runs inside a caller's transaction.
// $isSupportReply false = an approval comment, which must not stop the support team's response clock.
function insert_comment(array $author, array $ticket, string $body, bool $internal, array $files, array &$moved,
                        bool $isSupportReply = true): int
{
    db()->prepare('INSERT INTO ticket_comments (ticket_id, author_id, body, is_internal) VALUES (?, ?, ?, ?)')
        ->execute([(int) $ticket['id'], (int) $author['id'], $body, $internal ? 1 : 0]);
    $commentId = (int) db()->lastInsertId();
    store_uploads($files, (int) $ticket['id'], $commentId, (int) $author['id'], $moved);

    // First public reply from IT staff (not the requester themselves) stops the response clock.
    $firstResponse = $isSupportReply && is_staff($author) && !$internal && !is_requester($author, $ticket)
                  && $ticket['status'] !== 'pending_approval';
    db()->prepare('UPDATE tickets SET updated_at = NOW()'
                . ($firstResponse ? ', first_response_at = COALESCE(first_response_at, NOW())' : '')
                . ' WHERE id = ?')
        ->execute([(int) $ticket['id']]);
    return $commentId;
}

// A reply or internal note. Staff may also move the status in the same step ($setStatus '' = keep).
function add_reply(array $author, array $ticket, string $body, bool $internal, array $files, string $setStatus = ''): ?string
{
    if (!can_reply($author, $ticket)) {
        return 'You cannot reply to this ticket any more.';
    }
    $internal = $internal && is_staff($author);
    if ($setStatus !== '' && (!is_staff($author) || !in_array($setStatus, STAFF_TRANSITIONS[$ticket['status']] ?? [], true)
                              || $setStatus === 'closed' || !status_usable($setStatus))) {
        return 'Choose a valid status, or keep the current one.';
    }
    if ($setStatus !== '' && ($problem = staff_status_problem($author, $ticket, $setStatus))) {
        return $problem;
    }
    if ($setStatus === 'resolved') {   // the reply is the solution note: the requester must be able to read it
        if ($internal) {
            return 'The solution note goes to the requester, so it cannot be an internal note. Untick "Internal note".';
        }
        if (word_count($body) < RESOLUTION_MIN_WORDS) {
            return RESOLUTION_NEEDED;
        }
    }
    if ($error = comment_problem($body)) {
        return $error;
    }
    return ticket_transaction(function (array &$moved) use ($author, $ticket, $body, $internal, $files, $setStatus): ?string {
        $commentId = insert_comment($author, $ticket, $body, $internal, $files, $moved);
        notify_reply($ticket, $author, $internal, $setStatus);
        $actorId = (int) $author['id'];
        if ($setStatus !== '') {
            $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : $actorId;
            if (!write_status($ticket, $setStatus, $actorId, $assignee)) {
                return TICKET_CONFLICT;
            }
            if ($setStatus === 'resolved') {   // which reply is the solution note (not shown as a line in the thread)
                add_event((int) $ticket['id'], $actorId, 'solution_note', null, (string) $commentId);
            }
            if ($ticket['assignee_id'] === null) {
                add_event((int) $ticket['id'], $actorId, 'assigned', null, $author['full_name']);
                audit('ticket_assigned', $actorId, "{$ticket['reference']}: nobody -> {$author['full_name']}");
                notify_assigned($ticket, $actorId, (string) $author['full_name'], $actorId);
            }
        } elseif ($ticket['status'] === 'waiting' && is_requester($author, $ticket)) {
            // The requester answered: hand the ticket back to IT. If someone already moved it, keep their change.
            write_status($ticket, 'in_progress', $actorId, $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null);
        }
        return null;
    });
}

// Staff resolve a ticket with a solution note (what was done). The note is a normal public reply in the same step,
// so the timeline, the "resolved" notification and the SLA work exactly as for any other status change.
function resolve_ticket(array $actor, array $ticket, string $note, array $files = []): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    if (!in_array('resolved', STAFF_TRANSITIONS[$ticket['status']] ?? [], true)) {
        return 'A ticket that is ' . status_label((string) $ticket['status']) . ' cannot be resolved.';
    }
    return add_reply($actor, $ticket, $note, false, $files, 'resolved');
}

// The solution note of a resolved (or later closed) ticket: the reply recorded by the 'solution_note' event that
// resolve_ticket() / add_reply() saves right after the latest change to Resolved. Null when there is none (tickets
// resolved before notes existed, or reopened since: a newer change to Resolved has no note yet).
function resolution_note(array $ticket): ?array
{
    if (!in_array($ticket['status'], ['resolved', 'closed'], true)) {
        return null;
    }
    $st = db()->prepare(
        "SELECT c.id, c.body, c.created_at, u.full_name AS author_name
         FROM ticket_events e
         JOIN ticket_comments c ON c.id = CAST(e.new_value AS UNSIGNED) AND c.ticket_id = e.ticket_id AND c.is_internal = 0
         JOIN users u ON u.id = c.author_id
         WHERE e.ticket_id = ? AND e.event = 'solution_note'
           AND e.id > (SELECT COALESCE(MAX(r.id), 0) FROM ticket_events r
                       WHERE r.ticket_id = ? AND r.event = 'status_changed' AND r.new_value = 'resolved')
         ORDER BY e.id DESC LIMIT 1"
    );
    $st->execute([(int) $ticket['id'], (int) $ticket['id']]);
    return $st->fetch() ?: null;
}

// ---------- B1: move a ticket to another support team (it was raised under the wrong team) ----------
// Allowed for whoever may edit the ticket (its team's agents, the IT Manager/Admin) while it is still being worked
// on. The ticket gets the new team's category (and that category's request type), lands UNASSIGNED in the new
// team's queue as New, keeps its due times and history; escalation details belong to the old team and are cleared.
// The reason is kept as an internal note for the new team. If the new category needs approval and the ticket was
// never approved, it goes to the IT Manager/Admin first (the due times start again when approved).
// The new team is the team of the chosen category.
function transfer_ticket(array $actor, array $ticket, int $categoryId, string $reason): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    if (!user_can($actor, 'transfer.edit')) {
        return 'You may not move tickets to another team. Ask your IT Manager/Admin.';
    }
    if (!in_array($ticket['status'], TRANSFER_STATUSES, true)) {
        return 'A ticket that is ' . status_label((string) $ticket['status']) . ' cannot be moved to another team.';
    }
    $category = find_selectable_category($categoryId);
    if (!$category || !isset(SUPPORT_GROUPS[(string) $category['support_group']])) {
        return 'Choose the new team and category from the list.';
    }
    $toGroup = (string) $category['support_group'];
    if ($toGroup === $ticket['support_group']) {
        return 'That category belongs to the same team. Use "Category" above to change it.';
    }
    $reason = trim($reason);
    if (mb_strlen($reason) < TRANSFER_REASON_MIN) {
        return 'Say why the ticket belongs to ' . support_group_label($toGroup, true) . ' (at least ' . TRANSFER_REASON_MIN . ' characters).';
    }
    if (mb_strlen($reason) > 1000) {
        return 'Keep the reason under 1000 characters.';
    }
    $fromGroup = (string) $ticket['support_group'];
    $needsApproval = (int) $category['requires_approval'] === 1 && $ticket['approval_status'] !== 'approved';

    return ticket_transaction(function (array &$moved) use ($actor, $ticket, $toGroup, $fromGroup, $category, $reason, $needsApproval): ?string {
        $id = (int) $ticket['id'];
        $actorId = (int) $actor['id'];
        $from = (string) $ticket['status'];
        $clearEscalation = phase4_ready()
            ? ', escalation_level = NULL, escalation_reason = NULL, escalated_to = NULL, escalated_at = NULL, escalation_target = NULL' : '';
        $st = db()->prepare(
            "UPDATE tickets SET support_group = ?, category_id = ?, request_type = ?{$clearEscalation}
             WHERE id = ? AND status = ? AND support_group <=> ?"
        );
        $st->execute([$toGroup, (int) $category['id'], $category['request_type'], $id, $from, $ticket['support_group']]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        add_event($id, $actorId, 'transferred', $fromGroup, $toGroup);
        add_event($id, $actorId, 'category_changed',
            category_display($ticket['category_name'], $ticket['parent_category_name']),
            category_display($category['name'], $category['parent_name']));
        insert_comment($actor, $ticket, 'Moved from ' . support_group_label($fromGroup, true) . ' to '
            . support_group_label($toGroup, true) . ' support: ' . $reason, true, [], $moved, false);
        $movedTicket = ['support_group' => $toGroup] + $ticket;   // notifications go to the NEW team

        if ($needsApproval) {
            // Approval first: the clock starts again when it is approved (decide_approval()), so everything the old
            // team's clock had (first response, pause time, warnings) starts over too.
            $set = "status = 'pending_approval', requires_approval = 1, approval_status = 'pending', assignee_id = NULL,
                    due_response_at = NULL, due_resolution_at = NULL, first_response_at = NULL"
                 . (phase4_ready() ? ', sla_paused_at = NULL, sla_paused_minutes = 0, sla_warned_at = NULL, sla_breached_at = NULL' : '');
            $st = db()->prepare("UPDATE tickets SET {$set} WHERE id = ? AND status = ?");
            $st->execute([$id, $from]);
            if ($st->rowCount() !== 1) {
                return TICKET_CONFLICT;
            }
            add_event($id, $actorId, 'status_changed', $from, 'pending_approval');
            audit('ticket_status', null, "{$ticket['reference']}: {$from} -> pending_approval", $actorId);
            add_event($id, null, 'approval_requested', null, $toGroup);
            notify_transferred($movedTicket, $fromGroup, $reason, $actor, true);
        } else {
            // Back to the new team's queue: unassigned and New. write_status() also ends an SLA pause properly.
            if ($from !== 'new') {
                if (!write_status(['support_group' => $toGroup] + $ticket, 'new', $actorId, null)) {
                    return TICKET_CONFLICT;
                }
            } elseif ($ticket['assignee_id'] !== null) {   // already New: only the owner goes (no "New to New" line)
                db()->prepare('UPDATE tickets SET assignee_id = NULL WHERE id = ?')->execute([$id]);
            }
            if ($ticket['assignee_id'] !== null) {
                add_event($id, $actorId, 'assigned', $ticket['assignee_name'] ?? null, null);
            }
            notify_transferred($movedTicket, $fromGroup, $reason, $actor, false);
            auto_assign_ticket($id);   // the new team's specialist for this category, if there is one
        }
        audit('ticket_transferred', null, "{$ticket['reference']}: {$fromGroup} -> {$toGroup}"
            . ($needsApproval ? ' (needs approval)' : ''), $actorId);
        return null;
    });
}

function cancel_ticket(array $user, array $ticket): ?string
{
    if (!can_cancel_ticket($user, $ticket)) {
        return 'Only a new ticket that nobody has picked up yet can be cancelled.';
    }
    return ticket_transaction(fn(): ?string =>
        write_status($ticket, 'cancelled', (int) $user['id'], null) ? null : TICKET_CONFLICT);
}

// The requester confirms the fix ("Yes, it's fixed"): a resolved ticket is closed. Same rule as reopening.
// Phase 4: with a 1-5 rating and an optional comment (Figma "Confirm resolution").
function confirm_fixed(array $user, array $ticket, ?int $rating = null, string $comment = ''): ?string
{
    if (!can_reopen_ticket($user, $ticket)) {
        return 'Only a resolved ticket can be confirmed as fixed.';
    }
    $p4 = phase4_ready();
    if ($p4 && ($rating === null || !isset(CSAT_LABELS[$rating]))) {
        return 'Choose how happy you are with the help (1 to 5 stars).';
    }
    if (mb_strlen($comment) > 1000) {
        return 'Keep your comment under 1000 characters.';
    }
    $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null;
    return ticket_transaction(function () use ($user, $ticket, $assignee, $p4, $rating, $comment): ?string {
        if ($p4) {   // saved first, so the "fix confirmed" notification can mention the rating
            db()->prepare("UPDATE tickets SET csat_rating = ?, csat_comment = ?, csat_at = NOW() WHERE id = ? AND status = 'resolved'")
                ->execute([$rating, $comment !== '' ? $comment : null, (int) $ticket['id']]);
            add_event((int) $ticket['id'], (int) $user['id'], 'rated', null, (string) $rating);
        }
        return write_status($ticket, 'closed', (int) $user['id'], $assignee) ? null : TICKET_CONFLICT;
    });
}

// The requester says the fix did not work: their reason is added as a reply and the ticket goes back to IT.
function reopen_ticket(array $user, array $ticket, string $reason, array $files): ?string
{
    if (!can_reopen_ticket($user, $ticket)) {
        return 'Only a resolved ticket can be reopened.';
    }
    if ($error = comment_problem($reason)) {
        return 'Tell the support team what is still wrong before reopening.';
    }
    return ticket_transaction(function (array &$moved) use ($user, $ticket, $reason, $files): ?string {
        insert_comment($user, $ticket, $reason, false, $files, $moved);
        $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null;
        $to = phase4_ready() ? 'reopened' : ($assignee ? 'open' : 'new');
        return write_status($ticket, $to, (int) $user['id'], $assignee) ? null : TICKET_CONFLICT;
    });
}

// ---------- Reads: timeline ----------

// Comments and events in time order. Internal notes are filtered here, in SQL, for non-staff.
function ticket_timeline(array $user, array $ticket): array
{
    $staff = is_staff($user);
    $id = (int) $ticket['id'];

    $st = db()->prepare(
        'SELECT c.id, c.body, c.is_internal, c.created_at, c.author_id, u.full_name AS author_name, u.role AS author_role
         FROM ticket_comments c JOIN users u ON u.id = c.author_id
         WHERE c.ticket_id = ?' . ($staff ? '' : ' AND c.is_internal = 0') . '
         ORDER BY c.created_at, c.id'
    );
    $st->execute([$id]);
    $items = [];
    foreach ($st->fetchAll() as $c) {
        $items[] = ['kind' => 'comment', 'at' => $c['created_at'], 'order' => 1, 'seq' => (int) $c['id'], 'row' => $c];
    }

    $st = db()->prepare(
        'SELECT e.id, e.event, e.old_value, e.new_value, e.created_at, u.full_name AS actor_name
         FROM ticket_events e LEFT JOIN users u ON u.id = e.actor_id
         WHERE e.ticket_id = ? ORDER BY e.created_at, e.id'
    );
    $st->execute([$id]);
    foreach ($st->fetchAll() as $ev) {
        $items[] = ['kind' => 'event', 'at' => $ev['created_at'], 'order' => 2, 'seq' => (int) $ev['id'], 'row' => $ev];
    }

    // Same second: show the reply before the status change it caused.
    usort($items, static fn(array $a, array $b): int =>
        [$a['at'], $a['order'], $a['seq']] <=> [$b['at'], $b['order'], $b['seq']]);
    return $items;
}

// Attachments grouped by comment id (0 = attached to the ticket itself). Internal-note files hidden from non-staff.
function ticket_attachments(array $user, array $ticket): array
{
    $st = db()->prepare(
        'SELECT a.id, a.comment_id, a.original_name, a.size_bytes, a.mime
         FROM ticket_attachments a LEFT JOIN ticket_comments c ON c.id = a.comment_id
         WHERE a.ticket_id = ?' . (is_staff($user) ? '' : ' AND (a.comment_id IS NULL OR c.is_internal = 0)') . '
         ORDER BY a.id'
    );
    $st->execute([(int) $ticket['id']]);
    $out = [];
    foreach ($st->fetchAll() as $a) {
        $out[(int) ($a['comment_id'] ?? 0)][] = $a;
    }
    return $out;
}

// ---------- Reads: lists and counts ----------

function like_pattern(string $text): string
{
    return '%' . addcslashes($text, '%_\\') . '%';
}

// $where holds SQL fragments written in page code (never user text); $params are their ? values.
// $orderBy must come from a page's fixed allow-list. Returns [rows, total, page].
function ticket_rows(array $where, array $params, string $orderBy, int $page, int $perPage): array
{
    $from = 'FROM tickets t
             JOIN users r            ON r.id = t.requester_id
             LEFT JOIN users a       ON a.id = t.assignee_id
             JOIN categories c       ON c.id = t.category_id
             LEFT JOIN categories pc ON pc.id = c.parent_id '
          . ($where ? 'WHERE ' . implode(' AND ', $where) : '');

    $st = db()->prepare("SELECT COUNT(*) {$from}");
    $st->execute($params);
    $total = (int) $st->fetchColumn();
    $page = min($page, max(1, (int) ceil($total / $perPage)));

    $st = db()->prepare(
        "SELECT t.id, t.reference, t.subject, t.status, t.priority, t.created_at, t.updated_at,
                t.due_resolution_at, t.assignee_id, t.requester_id,
                t.request_type, t.support_group, t.requires_approval, t.approval_status, t.approval_decided_at,
                r.full_name AS requester_name, a.full_name AS assignee_name,
                c.name AS category_name, pc.name AS parent_category_name
         {$from} ORDER BY {$orderBy} LIMIT ? OFFSET ?"
    );
    $i = 1;
    foreach ($params as $p) {
        $st->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $st->bindValue($i++, $perPage, PDO::PARAM_INT);
    $st->bindValue($i, ($page - 1) * $perPage, PDO::PARAM_INT);
    $st->execute();
    return [$st->fetchAll(), $total, $page];
}

// Past its due time (a ticket waiting on the requester is paused, not overdue, once Phase 4 is on).
function is_overdue(array $ticket): bool
{
    return sla_state($ticket) === 'overdue';
}

function sql_in(array $values): string
{
    // For fixed status lists written in this file only.
    return "'" . implode("','", $values) . "'";
}

// SQL limits for the support queue: an agent sees only released tickets of their own team.
// Uses the alias t. Returns [where fragments, params].
function staff_scope(array $user): array
{
    if ($user['role'] === 'admin') {
        return [[], []];
    }
    $where = ["t.approval_status IN ('not_required','approved')"];
    $params = [];
    if (($group = user_group($user)) !== null) {
        $where[] = 't.support_group = ?';
        $params[] = $group;
    }
    return [$where, $params];
}

// Staff "Needs your attention": active tickets in the person's scope where
//  - 'replied': the ticket is assigned to them and the requester wrote the last (public) message, or
//  - 'overdue': the due time has passed and it is assigned to them or to nobody.
// Replies first, then the most overdue. Returns up to 50 rows, each with 'reason'.
function staff_attention_tickets(array $user): array
{
    [$scope, $params] = staff_scope($user);
    $where = implode(' AND ', array_merge(["t.status IN ('new','open','in_progress','escalated','reopened')"], $scope));
    $me = (int) $user['id'];
    $st = db()->prepare(
        "SELECT t.reference, t.subject, t.status, t.priority, t.support_group, t.due_resolution_at, t.assignee_id,
                u.full_name AS requester_name,
                (t.assignee_id = ? AND lc.author_id = t.requester_id) AS replied
         FROM tickets t
         JOIN users u ON u.id = t.requester_id
         LEFT JOIN ticket_comments lc ON lc.id = (SELECT MAX(c.id) FROM ticket_comments c
                                                  WHERE c.ticket_id = t.id AND c.is_internal = 0)
         WHERE {$where}
           AND ((t.assignee_id = ? AND lc.author_id = t.requester_id)
                OR (t.due_resolution_at IS NOT NULL AND t.due_resolution_at < NOW()
                    AND (t.assignee_id = ? OR t.assignee_id IS NULL)))
         ORDER BY replied DESC, t.due_resolution_at ASC, t.id ASC
         LIMIT 50"
    );
    $st->execute(array_merge([$me], $params, [$me, $me]));
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['reason'] = (int) $r['replied'] === 1 ? 'replied' : 'overdue';
    }
    return $rows;
}

function approval_counts(array $user): array
{
    $st = db()->prepare(
        "SELECT COALESCE(SUM(status = 'pending_approval' AND requester_id <> ?), 0)       AS pending,
                COALESCE(SUM(approver_id = ? AND approval_decided_at >= CURDATE()), 0)   AS decided_today
         FROM tickets WHERE requires_approval = 1"
    );
    $st->execute([(int) $user['id'], (int) $user['id']]);
    return array_map('intval', $st->fetch() ?: []);
}

function dashboard_counts(array $user): array
{
    $active = sql_in(ACTIVE_STATUSES);
    if (is_staff($user)) {
        [$scope, $params] = staff_scope($user);
        $where = implode(' AND ', array_merge(["t.status IN ({$active})"], $scope));
        $st = db()->prepare(
            "SELECT COALESCE(SUM(t.assignee_id IS NULL), 0)                                     AS unassigned,
                    COALESCE(SUM(t.assignee_id = ?), 0)                                         AS mine,
                    COUNT(*)                                                                    AS active,
                    COALESCE(SUM(t.status <> 'waiting' AND t.due_resolution_at IS NOT NULL AND t.due_resolution_at < NOW()), 0) AS overdue
             FROM tickets t WHERE {$where}"
        );
        $st->execute(array_merge([(int) $user['id']], $params));
    } else {
        $st = db()->prepare(
            "SELECT COALESCE(SUM(status IN ('pending_approval','new','open','assigned','in_progress','investigation','pending_team','pending_vendor','on_hold','escalated','reopened')), 0) AS in_hand,
                    COALESCE(SUM(status = 'waiting'), 0)                    AS waiting,
                    COALESCE(SUM(status = 'resolved'), 0)                   AS resolved,
                    COUNT(*)                                                AS total
             FROM tickets WHERE requester_id = ?"
        );
        $st->execute([(int) $user['id']]);
    }
    return array_map('intval', $st->fetch() ?: []);
}

// ---------- Phase 4 (migration 009): switch, priority matrix, escalation, rating ----------

// True once migration 009 has run. Until then every Phase 4 feature stays hidden and due times stay in calendar
// minutes, so no page breaks between updating the code and running the SQL.
function phase4_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute(['009_phase4']);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

function level_label(?string $level): string
{
    return $level === null || $level === '' ? '—' : ucfirst($level);
}

// ['high' => ['high' => 'critical', ...], ...] from the priority_matrix table (falls back to the Figma defaults).
function priority_matrix(): array
{
    static $m = null;
    if ($m === null) {
        $m = ['high'   => ['high' => 'critical', 'medium' => 'high',   'low' => 'medium'],
              'medium' => ['high' => 'high',     'medium' => 'medium', 'low' => 'low'],
              'low'    => ['high' => 'medium',   'medium' => 'low',    'low' => 'low']];
        if (phase4_ready()) {
            foreach (db()->query('SELECT impact, urgency, priority FROM priority_matrix')->fetchAll() as $r) {
                $m[$r['impact']][$r['urgency']] = $r['priority'];
            }
        }
    }
    return $m;
}

function priority_from(string $impact, string $urgency): string
{
    return priority_matrix()[$impact][$urgency] ?? 'medium';
}

// IT Manager/Admin: saves the matrix ($values[impact][urgency] = priority). Returns null or a message.
function save_priority_matrix(array $actor, array $values): ?string
{
    $rows = [];
    foreach (LEVELS as $i) {
        foreach (LEVELS as $u) {
            $p = (string) ($values[$i][$u] ?? '');
            if (!in_array($p, TICKET_PRIORITIES, true)) {
                return 'Choose a priority in every box of the matrix.';
            }
            $rows[] = [$i, $u, $p];
        }
    }
    $st = db()->prepare('INSERT INTO priority_matrix (impact, urgency, priority) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE priority = VALUES(priority)');
    foreach ($rows as $r) {
        $st->execute($r);
    }
    audit('settings_changed', null, 'Priority matrix updated', (int) $actor['id']);
    return null;
}

function escalation_level_label(?string $level): string
{
    return ESCALATION_TIERS[$level] ?? ESCALATION_LEVELS[$level] ?? '—';
}

function can_escalate_ticket(array $user, array $ticket): bool
{
    return phase4_ready() && user_can($user, 'escalate.create') && can_edit_ticket($user, $ticket)
        && in_array($ticket['status'], ESCALATE_FROM, true);
}

// Staff hand a ticket on to a specialist, the IT Manager/Admin or a vendor (Figma "Escalate ticket").
// The ticket becomes Escalated; the responsible person, admins and the requester are told.
function escalate_ticket(array $actor, array $ticket, string $level, int $responsibleId, string $reason, string $target): ?string
{
    if (!can_escalate_ticket($actor, $ticket)) {
        return 'This ticket cannot be escalated now.';
    }
    if (!isset(escalation_levels()[$level])) {
        return 'Choose an escalation tier.';
    }
    $responsible = find_staff($responsibleId, $ticket['support_group']);
    if (!$responsible) {
        return 'Choose who is responsible from the list.';
    }
    $len = mb_strlen($reason);
    if ($len < 10 || $len > 1000) {
        return 'Explain why it needs escalating and what was tried (10 to 1000 characters).';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $target);
    $today = new DateTimeImmutable('today');
    if (!$date || $date->format('Y-m-d') !== $target || $date < $today || $date > $today->modify('+1 year')) {
        return 'Choose a resolution target date from today on.';
    }
    return ticket_transaction(function () use ($actor, $ticket, $level, $responsible, $reason, $target): ?string {
        $actorId = (int) $actor['id'];
        $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : $actorId;
        if (!write_status($ticket, 'escalated', $actorId, $assignee)) {
            return TICKET_CONFLICT;
        }
        db()->prepare('UPDATE tickets SET escalation_level = ?, escalation_reason = ?, escalated_to = ?, escalated_at = NOW(),
                       escalation_target = ? WHERE id = ?')
            ->execute([$level, $reason, (int) $responsible['id'], $target, (int) $ticket['id']]);
        add_event((int) $ticket['id'], $actorId, 'escalated', escalation_level_label($level), (string) $responsible['full_name']);
        audit('ticket_escalated', (int) $responsible['id'], "{$ticket['reference']}: {$level} -> {$responsible['full_name']}");
        if ($ticket['assignee_id'] === null) {
            add_event((int) $ticket['id'], $actorId, 'assigned', null, $actor['full_name']);
            notify_assigned($ticket, $actorId, (string) $actor['full_name'], $actorId);
        }
        notify_escalated($ticket, $level, $responsible, $actor);
        if (in_array($level, TOP_MANAGEMENT_TIERS, true)) {
            notify_top_management($ticket, "{$ticket['reference']} was escalated to " . escalation_level_label($level)
                . " by {$actor['full_name']}. Responsible: {$responsible['full_name']}. Reason: {$reason}");
        }
        return null;
    });
}

// ---------- Saved drafts (table ticket_drafts, migration 008) ----------
// A draft is the new-ticket form saved for later: never a ticket, never seen by staff. Every query is limited to
// the owner (user_id = ?), so another person's draft id simply is not found (404).
const DRAFTS_MAX = 50;   // per person, so the table cannot be flooded

// True once migration 008 has been run. Until then every draft feature stays hidden, so no page breaks
// in the time between updating the code and running the SQL.
function drafts_available(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute(['008_ticket_drafts']);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

function own_drafts(array $user): array
{
    $st = db()->prepare('SELECT id, support_group, request_type, subject, updated_at FROM ticket_drafts
                         WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT ' . DRAFTS_MAX);
    $st->execute([(int) $user['id']]);
    return $st->fetchAll();
}

function count_own_drafts(array $user): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM ticket_drafts WHERE user_id = ?');
    $st->execute([(int) $user['id']]);
    return (int) $st->fetchColumn();
}

function find_own_draft(array $user, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM ticket_drafts WHERE id = ? AND user_id = ?');
    $st->execute([$id, (int) $user['id']]);
    return $st->fetch() ?: null;
}

// The new-ticket form values a draft holds (same keys as $form in tickets/new.php).
function draft_to_form(array $draft): array
{
    return [
        'support_group' => (string) ($draft['support_group'] ?? ''),
        'request_type'  => (string) ($draft['request_type'] ?? ''),
        'category'      => (int) ($draft['category_id'] ?? 0),
        'subcategory'   => (int) ($draft['subcategory_id'] ?? 0),
        'subject'       => (string) $draft['subject'],
        'department_id' => (int) ($draft['department_id'] ?? 0),
        'priority'      => (string) $draft['priority'],
        'description'   => (string) $draft['description'],
        'impact'        => (string) ($draft['impact'] ?? ''),        // Phase 4 columns (migration 009)
        'urgency'       => (string) ($draft['urgency'] ?? ''),
        'location'      => (string) ($draft['location'] ?? ''),
        'justification' => (string) ($draft['justification'] ?? ''),
        'contact_number' => (string) ($draft['contact_number'] ?? ''),   // migration 013
        'affected_user'  => (string) ($draft['affected_user'] ?? ''),
        'affected_asset' => (string) ($draft['affected_asset'] ?? ''),
        'device_name'    => (string) ($draft['device_name'] ?? ''),
    ];
}

// Saves the form as a new draft ($draftId = 0) or over the person's own draft. Returns [id, problem].
// The form has already been through read_request_chain() / clean_line() / clean_text() in new.php.
function save_draft(array $user, array $form, int $draftId): array
{
    $subject = mb_substr((string) $form['subject'], 0, SUBJECT_MAX);
    $description = mb_substr((string) $form['description'], 0, TEXT_MAX);
    if ($form['support_group'] === '' && $subject === '' && $description === '') {
        return [0, 'There is nothing to save yet. Choose a team or write a subject first.'];
    }
    $priority = in_array($form['priority'], TICKET_PRIORITIES, true) ? $form['priority'] : 'medium';
    $dept = (int) $form['department_id'] > 0 && department_is_active((int) $form['department_id']) ? (int) $form['department_id'] : null;
    $values = [
        $form['support_group'] !== '' ? $form['support_group'] : null,
        $form['request_type'] !== '' ? $form['request_type'] : null,
        (int) $form['category'] > 0 ? (int) $form['category'] : null,
        (int) $form['subcategory'] > 0 ? (int) $form['subcategory'] : null,
        $dept, $subject, $description, $priority,
    ];
    $cols = ['support_group', 'request_type', 'category_id', 'subcategory_id', 'department_id', 'subject', 'description', 'priority'];
    if (phase4_ready()) {
        $cols = array_merge($cols, ['impact', 'urgency', 'location', 'justification']);
        $values[] = in_array($form['impact'] ?? '', LEVELS, true) ? $form['impact'] : null;
        $values[] = in_array($form['urgency'] ?? '', LEVELS, true) ? $form['urgency'] : null;
        $values[] = mb_substr((string) ($form['location'] ?? ''), 0, LOCATION_MAX) ?: null;
        $values[] = mb_substr((string) ($form['justification'] ?? ''), 0, JUSTIFICATION_MAX) ?: null;
    }
    if (process_ready()) {   // the four Process Map fields (migration 013)
        foreach (PROCESS_FIELDS as $k => [, $max]) {
            $cols[] = $k;
            $values[] = mb_substr((string) ($form[$k] ?? ''), 0, $max) ?: null;
        }
    }
    if ($draftId > 0) {
        if (!find_own_draft($user, $draftId)) {
            return [0, 'That draft no longer exists. Save again to keep a new copy.'];
        }
        $sets = implode(', ', array_map(fn(string $c): string => "{$c} = ?", $cols));
        db()->prepare("UPDATE ticket_drafts SET {$sets}, updated_at = NOW() WHERE id = ? AND user_id = ?")
            ->execute(array_merge($values, [$draftId, (int) $user['id']]));
        return [$draftId, null];
    }
    if (count_own_drafts($user) >= DRAFTS_MAX) {
        return [0, 'You already have ' . DRAFTS_MAX . ' saved drafts. Send or delete some first.'];
    }
    $marks = implode(', ', array_fill(0, count($cols) + 1, '?'));
    db()->prepare('INSERT INTO ticket_drafts (' . implode(', ', $cols) . ", user_id) VALUES ({$marks})")
        ->execute(array_merge($values, [(int) $user['id']]));
    return [(int) db()->lastInsertId(), null];
}

function delete_own_draft(array $user, int $id): bool
{
    $st = db()->prepare('DELETE FROM ticket_drafts WHERE id = ? AND user_id = ?');
    $st->execute([$id, (int) $user['id']]);
    return $st->rowCount() > 0;
}

// Employee dashboard cards, one query over the person's own tickets.
// Open = not started yet (incl. waiting for approval); Resolved card = resolved + closed;
// Rejected = not approved by the IT Manager/Admin. Cancelled tickets only count in the total and the chart.
function employee_dashboard_counts(array $user): array
{
    $st = db()->prepare(
        "SELECT COUNT(*)                                                         AS total,
                COALESCE(SUM(status IN ('pending_approval','new','open','assigned','reopened')), 0) AS open,
                COALESCE(SUM(status = 'pending_approval'), 0)                    AS pending_approval,
                COALESCE(SUM(status IN ('in_progress','investigation','pending_team','pending_vendor','on_hold','escalated')), 0) AS in_progress,
                COALESCE(SUM(status = 'waiting'), 0)                             AS waiting,
                COALESCE(SUM(status = 'resolved'), 0)                            AS resolved,
                COALESCE(SUM(status = 'closed'), 0)                              AS closed,
                COALESCE(SUM(status = 'cancelled'), 0)                           AS cancelled,
                COALESCE(SUM(status = 'rejected'), 0)                            AS rejected
         FROM tickets WHERE requester_id = ?"
    );
    $st->execute([(int) $user['id']]);
    $c = array_map('intval', $st->fetch() ?: []);
    $c['active'] = $c['open'] + $c['in_progress'] + $c['waiting'];
    return $c;
}

// The person's most recently updated tickets (dashboard list). Own tickets only.
function recent_own_tickets(array $user, int $limit = 5): array
{
    $limit = max(1, min(20, $limit));
    $st = db()->prepare(
        "SELECT reference, subject, status, priority, support_group, updated_at
         FROM tickets WHERE requester_id = ?
         ORDER BY updated_at DESC, id DESC
         LIMIT {$limit}"
    );
    $st->execute([(int) $user['id']]);
    return $st->fetchAll();
}

// "Needs your attention": the person's own tickets that wait for them - a reply ('waiting') or a look at the
// resolution ('resolved'). Replies first, then the longest wait first.
function own_attention_tickets(array $user, int $limit = 5): array
{
    $limit = max(1, min(50, $limit));
    $st = db()->prepare(
        "SELECT reference, subject, status, priority, support_group, updated_at
         FROM tickets WHERE requester_id = ? AND status IN ('waiting','resolved')
         ORDER BY status = 'waiting' DESC, updated_at ASC, id ASC
         LIMIT {$limit}"
    );
    $st->execute([(int) $user['id']]);
    return $st->fetchAll();
}

// Requester's own counts, used by staff dashboards too (staff can raise tickets).
function my_ticket_counts(array $user): array
{
    $st = db()->prepare(
        "SELECT COALESCE(SUM(status IN ('pending_approval','new','open','assigned','in_progress','investigation','pending_team','pending_vendor','on_hold','escalated','reopened')), 0) AS in_hand,
                COALESCE(SUM(status = 'waiting'), 0) AS waiting,
                COALESCE(SUM(status = 'pending_approval'), 0) AS pending_approval
         FROM tickets WHERE requester_id = ?"
    );
    $st->execute([(int) $user['id']]);
    return array_map('intval', $st->fetch() ?: []);
}
