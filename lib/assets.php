<?php
declare(strict_types=1);

// Asset inventory (migration 014, 2026-12-01): laptops, printers and other equipment, who has them and their state,
// linked to tickets (tickets.asset_id). Managed on admin/assets.php ("Assets" on Roles & permissions). Nothing is
// deleted: an asset that is gone is set to Retired. Plain functions, no HTML.

require_once __DIR__ . '/knowledge.php';   // kb_ready(): the same migration

const ASSET_TYPES = [
    'laptop'     => 'Laptop',
    'desktop'    => 'Desktop',
    'monitor'    => 'Monitor',
    'printer'    => 'Printer / scanner',
    'phone'      => 'Phone',
    'tablet'     => 'Tablet',
    'network'    => 'Network device',
    'peripheral' => 'Mouse, keyboard, headset',
    'other'      => 'Other',
];
const ASSET_STATUSES = ['in_use' => 'In use', 'in_stock' => 'In stock', 'in_repair' => 'In repair', 'retired' => 'Retired'];
const ASSETS_PER_PAGE = 25;

function assets_ready(): bool
{
    return kb_ready();
}

// "DCI-LAP-0457 · Dell Latitude 5440"
function asset_label(array $a): string
{
    return $a['asset_tag'] . ' · ' . $a['name'];
}

const ASSET_SELECT = 'SELECT a.*, u.full_name AS assigned_name, u.email AS assigned_email, d.code AS department_code,
                             d.name AS department_name,
                             (SELECT COUNT(*) FROM tickets t WHERE t.asset_id = a.id) AS ticket_count
                      FROM assets a LEFT JOIN users u ON u.id = a.assigned_to LEFT JOIN departments d ON d.id = a.department_id';

function asset_find(int $id): ?array
{
    $st = db()->prepare(ASSET_SELECT . ' WHERE a.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function asset_find_by_tag(string $tag): ?array
{
    $st = db()->prepare(ASSET_SELECT . ' WHERE a.asset_tag = ?');
    $st->execute([strtoupper(trim($tag))]);
    return $st->fetch() ?: null;
}

// The list, filtered (q, type, status) and one page of it. Returns [rows, total].
function asset_rows(array $f, int $page): array
{
    $where = [];
    $params = [];
    if (($f['type'] ?? '') !== '') {
        $where[] = 'a.asset_type = ?';
        $params[] = $f['type'];
    }
    if (($f['status'] ?? '') === 'active') {
        $where[] = "a.status <> 'retired'";
    } elseif (($f['status'] ?? '') !== '') {
        $where[] = 'a.status = ?';
        $params[] = $f['status'];
    }
    if (($f['q'] ?? '') !== '') {
        $where[] = '(a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR u.full_name LIKE ? OR a.location LIKE ?)';
        array_push($params, ...array_fill(0, 5, like_pattern($f['q'])));
    }
    $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $st = db()->prepare('SELECT COUNT(*) FROM assets a LEFT JOIN users u ON u.id = a.assigned_to' . $sqlWhere);
    $st->execute($params);
    $total = (int) $st->fetchColumn();
    $page = min(max(1, $page), max(1, (int) ceil($total / ASSETS_PER_PAGE)));
    $st = db()->prepare(ASSET_SELECT . $sqlWhere . ' ORDER BY a.status = \'retired\', a.asset_tag LIMIT '
                        . ASSETS_PER_PAGE . ' OFFSET ' . (($page - 1) * ASSETS_PER_PAGE));
    $st->execute($params);
    return [$st->fetchAll(), $total, $page];
}

function asset_counts(): array
{
    $c = array_fill_keys(array_keys(ASSET_STATUSES), 0);
    foreach (db()->query('SELECT status, COUNT(*) n FROM assets GROUP BY status') as $r) {
        $c[$r['status']] = (int) $r['n'];
    }
    $c['all'] = array_sum($c);
    return $c;
}

// A person's own equipment (not retired), for "Affected asset" on Create New Ticket.
function assets_of_user(int $userId): array
{
    $st = db()->prepare("SELECT id, asset_tag, name, asset_type FROM assets WHERE assigned_to = ? AND status <> 'retired' ORDER BY asset_tag");
    $st->execute([$userId]);
    return $st->fetchAll();
}

// Every asset that is not retired, for linking one to a ticket: [tag => label].
function asset_tag_list(): array
{
    $out = [];
    foreach (db()->query("SELECT asset_tag, name FROM assets WHERE status <> 'retired' ORDER BY asset_tag") as $a) {
        $out[$a['asset_tag']] = asset_label($a);
    }
    return $out;
}

// Checks the posted asset ($id = the asset being changed, 0 = new). Returns [values, field => message].
function asset_validate(array $in, int $id): array
{
    $date = static function (string $s): ?string {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        return $d && $d->format('Y-m-d') === $s && (int) $d->format('Y') >= 1990 && (int) $d->format('Y') <= 2100 ? $s : null;
    };
    $v = [
        'asset_tag'      => strtoupper(clean_line((string) ($in['asset_tag'] ?? ''))),
        'asset_type'     => (string) ($in['asset_type'] ?? ''),
        'name'           => clean_line((string) ($in['name'] ?? '')),
        'serial_number'  => clean_line((string) ($in['serial_number'] ?? '')),
        'status'         => (string) ($in['status'] ?? ''),
        'assigned_to'    => (int) ($in['assigned_to'] ?? 0),
        'department_id'  => (int) ($in['department_id'] ?? 0),
        'location'       => clean_line((string) ($in['location'] ?? '')),
        'purchase_date'  => trim((string) ($in['purchase_date'] ?? '')),
        'warranty_until' => trim((string) ($in['warranty_until'] ?? '')),
        'notes'          => clean_text((string) ($in['notes'] ?? '')),
    ];
    $err = [];
    if (!preg_match('/^[A-Z0-9][A-Z0-9\-_.\/]{1,39}$/', $v['asset_tag'])) {
        $err['asset_tag'] = 'Use the tag on the sticker: 2 to 40 letters, digits and - _ . /, e.g. DCI-LAP-0457.';
    } else {
        $dup = asset_find_by_tag($v['asset_tag']);
        if ($dup && (int) $dup['id'] !== $id) {
            $err['asset_tag'] = "{$v['asset_tag']} is already used by " . $dup['name'] . '.';
        }
    }
    if (!isset(ASSET_TYPES[$v['asset_type']])) {
        $err['asset_type'] = 'Choose the type.';
    }
    if (mb_strlen($v['name']) < 2 || mb_strlen($v['name']) > 120) {
        $err['name'] = 'Enter the brand and model, e.g. Dell Latitude 5440 (up to 120 characters).';
    }
    if (mb_strlen($v['serial_number']) > 80) {
        $err['serial_number'] = 'Serial number: 80 characters at most.';
    }
    if (!isset(ASSET_STATUSES[$v['status']])) {
        $err['status'] = 'Choose the state.';
    }
    if ($v['assigned_to'] > 0) {
        $st = db()->prepare('SELECT is_active FROM users WHERE id = ?');
        $st->execute([$v['assigned_to']]);
        $active = $st->fetchColumn();
        if ($active === false) {
            $err['assigned_to'] = 'Choose a person from the list.';
        } elseif ((int) $active !== 1 && $v['status'] !== 'retired') {
            $err['assigned_to'] = 'That account is switched off. Choose someone else or nobody.';
        }
    } elseif ($v['status'] === 'in_use') {
        $err['assigned_to'] = 'An asset that is "In use" needs the person who uses it.';
    }
    if ($v['department_id'] > 0 && !department_is_active($v['department_id'])) {
        $err['department_id'] = 'Choose an active department.';
    }
    if (mb_strlen($v['location']) > 120) {
        $err['location'] = 'Location: 120 characters at most.';
    }
    foreach (['purchase_date' => 'Purchase date', 'warranty_until' => 'Warranty end'] as $k => $label) {
        if ($v[$k] !== '' && $date($v[$k]) === null) {
            $err[$k] = "{$label}: choose a real date.";
        }
    }
    if (!isset($err['purchase_date'], $err['warranty_until']) && $v['purchase_date'] !== '' && $v['warranty_until'] !== ''
        && $v['warranty_until'] < $v['purchase_date']) {
        $err['warranty_until'] = 'The warranty cannot end before the purchase date.';
    }
    if (mb_strlen($v['notes']) > 1000) {
        $err['notes'] = 'Notes: 1000 characters at most.';
    }
    return [$v, $err];
}

// Adds ($id = 0) or changes an asset. Returns its id. Recorded in the audit log.
function asset_save(array $actor, int $id, array $v): int
{
    $by = (int) $actor['id'];
    $cols = ['asset_tag', 'asset_type', 'name', 'serial_number', 'status', 'assigned_to', 'department_id', 'location',
             'purchase_date', 'warranty_until', 'notes'];
    $vals = array_map(static fn(string $c) => in_array($c, ['assigned_to', 'department_id'], true)
        ? ($v[$c] > 0 ? $v[$c] : null) : ($v[$c] !== '' ? $v[$c] : null), $cols);
    if ($id > 0) {
        db()->prepare('UPDATE assets SET ' . implode(', ', array_map(fn($c) => "{$c} = ?", $cols)) . ', updated_by = ? WHERE id = ?')
            ->execute(array_merge($vals, [$by, $id]));
        audit('settings_changed', $v['assigned_to'] ?: null, mb_substr("Asset changed: {$v['asset_tag']} {$v['name']} (" . ASSET_STATUSES[$v['status']] . ')', 0, 500), $by);
        return $id;
    }
    db()->prepare('INSERT INTO assets (' . implode(', ', $cols) . ', created_by, updated_by) VALUES ('
                  . implode(', ', array_fill(0, count($cols) + 2, '?')) . ')')
        ->execute(array_merge($vals, [$by, $by]));
    audit('settings_changed', $v['assigned_to'] ?: null, mb_substr("Asset added: {$v['asset_tag']} {$v['name']}", 0, 500), $by);
    return (int) db()->lastInsertId();
}

// The tickets about an asset, newest first.
function asset_tickets(int $assetId): array
{
    $st = db()->prepare('SELECT t.reference, t.subject, t.status, t.priority, t.created_at, r.full_name AS requester_name
                         FROM tickets t JOIN users r ON r.id = t.requester_id WHERE t.asset_id = ? ORDER BY t.created_at DESC LIMIT 50');
    $st->execute([$assetId]);
    return $st->fetchAll();
}

// Support staff link a ticket to an asset by its tag ('' = unlink). Returns null or a message.
function link_ticket_asset(array $actor, array $ticket, string $tag): ?string
{
    if (!assets_ready() || !can_edit_ticket($actor, $ticket) || !user_can($actor, 'assets.view')) {
        return 'You cannot change the asset of this ticket.';
    }
    $asset = null;
    if (trim($tag) !== '') {
        $asset = asset_find_by_tag($tag);
        if (!$asset) {
            return 'No asset has the tag "' . mb_substr(trim($tag), 0, 40) . '". Check the sticker, or add it on the Assets page first.';
        }
    }
    $newId = $asset ? (int) $asset['id'] : null;
    if ($newId === ($ticket['asset_id'] !== null ? (int) $ticket['asset_id'] : null)) {
        return $asset ? 'The ticket is already linked to that asset.' : 'The ticket has no asset linked.';
    }
    db()->prepare('UPDATE tickets SET asset_id = ?' . (process_ready() && $asset ? ', affected_asset = ?' : '') . ' WHERE id = ?')
        ->execute(array_merge([$newId], process_ready() && $asset ? [asset_label($asset)] : [], [(int) $ticket['id']]));
    add_event((int) $ticket['id'], (int) $actor['id'], 'asset_linked', null, $asset ? asset_label($asset) : '');
    audit('ticket_asset', null, "{$ticket['reference']}: asset " . ($asset ? $asset['asset_tag'] : 'unlinked'));
    return null;
}
