<?php
declare(strict_types=1);

// Module 4 (2026-11-28): the IT Manager/Admin keeps the request catalog (categories and sub-categories per team and
// request type) and the departments up to date in the app instead of phpMyAdmin. Plain functions, no HTML.
//
// Rules:
// - Nothing is ever deleted: tickets keep pointing at their category / department. "Switch off" hides it from new
//   tickets and staff lists; switching it on again brings it back.
// - One level of sub-categories (as the new-ticket form shows them). A category with active sub-categories is a
//   heading: employees pick one of its sub-categories, and "needs approval" is decided per sub-category.
// - Team and request type of a category never change (tickets and reports are grouped by them). To move a ticket
//   to another team, use "Move to another team" on the ticket.
// - "Needs approval" changes affect new tickets only; tickets already raised keep their approval state.
// - Every change is written to the audit log ('settings_changed').

const CATEGORY_NAME_MAX = 80;
const CATEGORY_DESC_MAX = 255;

// [type => [top-level categories, each with 'children' and ticket counts]] for one team, active and switched off.
function admin_category_tree(string $group): array
{
    $st = db()->prepare(
        "SELECT c.id, c.name, c.parent_id, c.request_type, c.requires_approval, c.description, c.is_active, c.sort_order,
                COUNT(t.id) AS tickets, COALESCE(SUM(t.status NOT IN ('closed','cancelled','rejected')), 0) AS open_tickets
         FROM categories c LEFT JOIN tickets t ON t.category_id = c.id
         WHERE c.support_group = ? AND c.request_type IS NOT NULL
         GROUP BY c.id ORDER BY c.sort_order, c.name"
    );
    $st->execute([$group]);
    $rows = $st->fetchAll();
    $tree = [];
    foreach (GROUP_REQUEST_TYPES[$group] ?? [] as $type) {
        $tree[$type] = [];
    }
    $parents = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null && isset($tree[$r['request_type']])) {
            $parents[(int) $r['id']] = $r + ['children' => []];
        }
    }
    foreach ($rows as $r) {
        if ($r['parent_id'] !== null && isset($parents[(int) $r['parent_id']])) {
            $parents[(int) $r['parent_id']]['children'][] = $r;
        }
    }
    foreach ($parents as $p) {
        $tree[$p['request_type']][] = $p;
    }
    return $tree;
}

// Active top-level categories per team, for the team tabs.
function admin_category_counts(): array
{
    $counts = array_fill_keys(array_keys(SUPPORT_GROUPS), 0);
    foreach (db()->query('SELECT support_group, COUNT(*) AS n FROM categories
                          WHERE is_active = 1 AND request_type IS NOT NULL AND parent_id IS NULL GROUP BY support_group') as $r) {
        if (isset($counts[$r['support_group']])) {
            $counts[$r['support_group']] = (int) $r['n'];
        }
    }
    return $counts;
}

function admin_find_category(int $id): ?array
{
    $st = db()->prepare('SELECT c.*, p.name AS parent_name,
                                (SELECT COUNT(*) FROM categories k WHERE k.parent_id = c.id) AS kids
                         FROM categories c LEFT JOIN categories p ON p.id = c.parent_id WHERE c.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// "ITG Access › Hardware › Printers", for the audit log and messages.
function admin_category_path(array $c): string
{
    $type = explode(' ', REQUEST_TYPES[$c['request_type']] ?? '')[0];
    return $c['support_group'] . ' ' . $type . ' › ' . ($c['parent_name'] ? $c['parent_name'] . ' › ' : '') . $c['name'];
}

// Checks name and description. Returns [clean name, clean description, error or null].
function admin_category_fields(array $in): array
{
    $name = clean_line((string) ($in['name'] ?? ''));
    $desc = clean_line((string) ($in['description'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > CATEGORY_NAME_MAX) {
        return [$name, $desc, 'Give the category a name between 2 and ' . CATEGORY_NAME_MAX . ' characters.'];
    }
    if (mb_strlen($desc) > CATEGORY_DESC_MAX) {
        return [$name, $desc, 'Keep the description under ' . CATEGORY_DESC_MAX . ' characters.'];
    }
    return [$name, $desc, null];
}

// Same name next to it already (same team, type and parent; case and spaces ignored)?
function admin_category_name_taken(string $name, string $group, string $type, ?int $parentId, int $exceptId = 0): bool
{
    $st = db()->prepare('SELECT 1 FROM categories WHERE support_group = ? AND request_type = ? AND parent_id <=> ?
                         AND LOWER(TRIM(name)) = LOWER(?) AND id <> ? LIMIT 1');
    $st->execute([$group, $type, $parentId, trim($name), $exceptId]);
    return (bool) $st->fetchColumn();
}

// A new category ($parentId null: under the team and request type) or sub-category (under $parentId).
// Returns [new id, null] or [0, error].
function admin_add_category(array $actor, string $group, string $type, ?int $parentId, array $in): array
{
    [$name, $desc, $error] = admin_category_fields($in);
    if ($error) {
        return [0, $error];
    }
    if ($parentId !== null) {
        $parent = admin_find_category($parentId);
        if (!$parent || $parent['parent_id'] !== null || $parent['request_type'] === null) {
            return [0, 'Choose a main category to add the sub-category to.'];
        }
        $group = (string) $parent['support_group'];
        $type = (string) $parent['request_type'];
    } elseif (!isset(GROUP_REQUEST_TYPES[$group]) || !in_array($type, GROUP_REQUEST_TYPES[$group], true)) {
        return [0, 'Choose a team and one of its request types.'];
    }
    if (admin_category_name_taken($name, $group, $type, $parentId)) {
        return [0, "There is already a category called \"{$name}\" there."];
    }
    $approval = !empty($in['requires_approval']) ? 1 : 0;
    $st = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM categories WHERE support_group = ? AND request_type = ? AND parent_id <=> ?');
    $st->execute([$group, $type, $parentId]);
    $sort = (int) $st->fetchColumn();
    db()->prepare('INSERT INTO categories (name, parent_id, request_type, support_group, requires_approval, description, sort_order)
                   VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$name, $parentId, $type, $group, $approval, $desc !== '' ? $desc : null, $sort]);
    $id = (int) db()->lastInsertId();
    $c = admin_find_category($id);
    audit('settings_changed', null, 'Category added: ' . admin_category_path($c) . ($approval ? ' (needs approval)' : ''), (int) $actor['id']);
    return [$id, null];
}

// Rename, describe, and (for categories employees can pick) set "needs approval".
function admin_edit_category(array $actor, int $id, array $in): ?string
{
    $c = admin_find_category($id);
    if (!$c || $c['request_type'] === null) {
        return 'That category no longer exists.';
    }
    [$name, $desc, $error] = admin_category_fields($in);
    if ($error) {
        return $error;
    }
    if (admin_category_name_taken($name, (string) $c['support_group'], (string) $c['request_type'],
                                  $c['parent_id'] !== null ? (int) $c['parent_id'] : null, $id)) {
        return "There is already a category called \"{$name}\" there.";
    }
    $st = db()->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = ? AND is_active = 1');
    $st->execute([$id]);
    $approval = (int) $st->fetchColumn() > 0
        ? (int) $c['requires_approval']                       // a heading: approval is set per sub-category
        : (!empty($in['requires_approval']) ? 1 : 0);
    db()->prepare('UPDATE categories SET name = ?, description = ?, requires_approval = ? WHERE id = ?')
        ->execute([$name, $desc !== '' ? $desc : null, $approval, $id]);
    $changes = [];
    if ($name !== $c['name']) {
        $changes[] = "renamed to \"{$name}\"";
    }
    if ($approval !== (int) $c['requires_approval']) {
        $changes[] = $approval ? 'now needs approval' : 'no longer needs approval';
    }
    if ($desc !== (string) $c['description']) {
        $changes[] = 'description changed';
    }
    if ($changes) {
        audit('settings_changed', null, 'Category ' . admin_category_path($c) . ': ' . implode(', ', $changes), (int) $actor['id']);
    }
    return null;
}

// Switch a category on or off. A main category switched off also hides its sub-categories (they keep their own
// on/off setting for when it is switched on again).
function admin_set_category_active(array $actor, int $id, bool $active): ?string
{
    $c = admin_find_category($id);
    if (!$c || $c['request_type'] === null) {
        return 'That category no longer exists.';
    }
    if ($c['parent_id'] !== null) {
        $p = admin_find_category((int) $c['parent_id']);
        if ($active && $p && (int) $p['is_active'] === 0) {
            return 'Switch on "' . $p['name'] . '" first: its sub-categories are hidden while it is off.';
        }
        // The last sub-category of a main category that is on: switching it off would turn the main category back
        // into something employees pick directly (with an approval setting nobody could see). Not allowed.
        if (!$active && $p && (int) $p['is_active'] === 1 && (int) $c['is_active'] === 1) {
            $st = db()->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = ? AND is_active = 1');
            $st->execute([(int) $p['id']]);
            if ((int) $st->fetchColumn() <= 1) {
                return '"' . $c['name'] . '" is the last sub-category of "' . $p['name']
                     . '". Add another one first, or switch off "' . $p['name'] . '" itself.';
            }
        }
    }
    db()->prepare('UPDATE categories SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    audit('settings_changed', null, 'Category ' . ($active ? 'switched on' : 'switched off') . ': ' . admin_category_path($c), (int) $actor['id']);
    return null;
}

// Move a category one place up or down among the categories next to it (same team, type and parent).
function admin_move_category(array $actor, int $id, string $direction): ?string
{
    $c = admin_find_category($id);
    if (!$c || $c['request_type'] === null || !in_array($direction, ['up', 'down'], true)) {
        return 'That category no longer exists.';
    }
    $st = db()->prepare('SELECT id FROM categories WHERE support_group = ? AND request_type = ? AND parent_id <=> ?
                         ORDER BY sort_order, name, id');
    $st->execute([$c['support_group'], $c['request_type'], $c['parent_id']]);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $pos = array_search($id, $ids, true);
    $swap = $direction === 'up' ? $pos - 1 : $pos + 1;
    if ($pos === false || $swap < 0 || $swap >= count($ids)) {
        return null;   // already first / last: nothing to do
    }
    [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
    $up = db()->prepare('UPDATE categories SET sort_order = ? WHERE id = ?');
    db()->beginTransaction();
    try {
        foreach ($ids as $i => $cid) {
            $up->execute([($i + 1) * 10, $cid]);   // renumber 10, 20, 30, ... so the order is always clear
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    audit('settings_changed', null, 'Category moved ' . $direction . ': ' . admin_category_path($c), (int) $actor['id']);
    return null;
}

// ---------- Departments ----------

// Every department with its people (active employees) and tickets.
function admin_department_rows(): array
{
    return db()->query(
        "SELECT d.id, d.code, d.name, d.is_active,
                (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.is_active = 1) AS people,
                (SELECT COUNT(*) FROM tickets t WHERE t.department_id = d.id) AS tickets
         FROM departments d ORDER BY d.is_active DESC, FIELD(d.code, 'ITG', 'CCG', 'TSG', 'IMS') = 0, FIELD(d.code, 'ITG', 'CCG', 'TSG', 'IMS'), d.name"
    )->fetchAll();
}

function admin_find_department(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM departments WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Returns [clean name, error or null].
function admin_department_name(array $in, int $exceptId = 0): array
{
    $name = clean_line((string) ($in['name'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        return [$name, 'Give the department a name between 2 and 80 characters.'];
    }
    $st = db()->prepare('SELECT 1 FROM departments WHERE LOWER(TRIM(name)) = LOWER(?) AND id <> ? LIMIT 1');
    $st->execute([trim($name), $exceptId]);
    return $st->fetchColumn() ? [$name, "There is already a department called \"{$name}\"."] : [$name, null];
}

// A new department. The code (2-10 capital letters or digits) is its short label and never changes;
// ITG, CCG, TSG and IMS have their team colour, other departments the standard colour.
function admin_add_department(array $actor, array $in): ?string
{
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    if (!preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $code)) {
        return 'Give a short code of 2 to 10 capital letters or digits, starting with a letter (e.g. HR).';
    }
    $st = db()->prepare('SELECT 1 FROM departments WHERE code = ?');
    $st->execute([$code]);
    if ($st->fetchColumn()) {
        return "The code {$code} is already used.";
    }
    [$name, $error] = admin_department_name($in);
    if ($error) {
        return $error;
    }
    db()->prepare('INSERT INTO departments (code, name) VALUES (?, ?)')->execute([$code, $name]);
    audit('settings_changed', null, "Department added: {$code} {$name}", (int) $actor['id']);
    return null;
}

function admin_rename_department(array $actor, int $id, array $in): ?string
{
    $d = admin_find_department($id);
    if (!$d) {
        return 'That department no longer exists.';
    }
    [$name, $error] = admin_department_name($in, $id);
    if ($error) {
        return $error;
    }
    if ($name !== $d['name']) {
        db()->prepare('UPDATE departments SET name = ? WHERE id = ?')->execute([$name, $id]);
        audit('settings_changed', null, 'Department ' . ($d['code'] ?? '—') . " renamed: \"{$d['name']}\" -> \"{$name}\"", (int) $actor['id']);
    }
    return null;
}

// Switching off needs the department to be empty: move its people first (User management), so nobody is left in a
// department that no longer appears anywhere.
function admin_set_department_active(array $actor, int $id, bool $active): ?string
{
    $d = admin_find_department($id);
    if (!$d) {
        return 'That department no longer exists.';
    }
    if ($active && ($d['code'] === null || $d['code'] === '')) {
        return "{$d['name']} is an old department without a code, so it cannot be given to anyone. Add a new department instead.";
    }
    if (!$active) {
        $st = db()->prepare('SELECT COUNT(*) FROM users WHERE department_id = ? AND is_active = 1');
        $st->execute([$id]);
        $n = (int) $st->fetchColumn();
        if ($n > 0) {
            return "{$d['name']} still has {$n} " . ($n === 1 ? 'person' : 'people')
                 . '. Move ' . ($n === 1 ? 'them' : 'them all') . ' to another department in User management first.';
        }
    }
    db()->prepare('UPDATE departments SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    audit('settings_changed', null, 'Department ' . ($active ? 'switched on' : 'switched off') . ': ' . ($d['code'] ?? '—') . " {$d['name']}", (int) $actor['id']);
    return null;
}
