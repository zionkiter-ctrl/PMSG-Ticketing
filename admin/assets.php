<?php
// Assets (migration 014; IT Manager/Admin, or a role given "Assets" on Roles & permissions): laptops, printers and
// other equipment, who has them, their state and their tickets. ?view=ID shows one asset with its tickets.
// Add / Edit open in a dialog (?add=1, ?edit=ID also work without JavaScript). Rules: lib/assets.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('assets.view');
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!assets_ready()) {
    not_found();
}
$canAdd = user_can($me, 'assets.create');
$canEdit = user_can($me, 'assets.edit');

$filters = [
    'q'      => mb_substr(clean_line((string) ($_GET['q'] ?? '')), 0, 100),
    'type'   => isset(ASSET_TYPES[(string) ($_GET['type'] ?? '')]) ? (string) $_GET['type'] : '',
    'status' => in_array((string) ($_GET['status'] ?? 'active'), array_merge(['active', 'all'], array_keys(ASSET_STATUSES)), true)
                ? (string) ($_GET['status'] ?? 'active') : 'active',
];
$keep = array_filter(['q' => $filters['q'], 'type' => $filters['type'], 'status' => $filters['status'] === 'active' ? '' : $filters['status']]);

// The CSV template for "Import from Excel" (2026-12-02).
if (($_GET['template'] ?? '') === '1' && $canAdd) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="assets-template.csv"');
    header('Cache-Control: no-store');
    echo asset_csv_template();
    exit;
}

$errors = [];
$old = [];
$dialog = null;
$importErrors = [];   // "Line n: ..." from an import that was refused
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    csrf_check();
    if (!$canAdd) {
        deny_change();
    }
    $file = $_FILES['csv'] ?? null;
    if (post_was_too_large() || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        $importErrors = ['Choose the CSV file first (Excel: File > Save As > CSV UTF-8), up to 1 MB.'];
    } elseif (!preg_match('/\.csv$/i', (string) $file['name'])) {
        $importErrors = ['That is not a .csv file. In Excel use File > Save As and choose "CSV UTF-8 (Comma delimited)".'];
    } else {
        [$importRows, $importErrors] = asset_csv_read((string) $file['tmp_name']);
        if (!$importErrors) {
            $n = asset_import($me, $importRows);
            flash_set('ok', $n === 1 ? '1 asset imported.' : $n . ' assets imported.');
            redirect('admin/assets.php?status=all');
        }
    }
    $dialog = ['mode' => 'import', 'id' => 0];
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    if (!($id > 0 ? $canEdit : $canAdd)) {
        deny_change();
    }
    if ($id > 0 && !asset_find($id)) {
        flash_set('error', 'That asset no longer exists.');
        redirect('admin/assets.php');
    }
    [$old, $errors] = asset_validate($_POST, $id);
    if (!$errors) {
        $newId = asset_save($me, $id, $old);
        flash_set('ok', ($id > 0 ? 'Asset saved: ' : 'Asset added: ') . $old['asset_tag'] . '.');
        redirect('admin/assets.php?view=' . $newId);
    }
    $dialog = ['mode' => $id > 0 ? 'edit' : 'add', 'id' => $id];
}

$view = (int) ($_GET['view'] ?? 0) > 0 ? asset_find((int) $_GET['view']) : null;
if ($dialog === null) {
    if (($_GET['add'] ?? '') === '1' && $canAdd) {
        $dialog = ['mode' => 'add', 'id' => 0];
    } elseif ((int) ($_GET['edit'] ?? 0) > 0 && $canEdit && asset_find((int) $_GET['edit'])) {
        $dialog = ['mode' => 'edit', 'id' => (int) $_GET['edit']];
    }
}
$dEdit = $dialog && $dialog['mode'] === 'edit' ? asset_find($dialog['id']) : null;
$importOpen = ($dialog['mode'] ?? '') === 'import' || (($_GET['import'] ?? '') === '1' && $canAdd);
if (($dialog['mode'] ?? '') === 'import') {
    $dialog = null;   // the Add / Edit dialog stays closed
}
$blank = ['asset_tag' => '', 'asset_type' => 'laptop', 'name' => '', 'serial_number' => '', 'status' => 'in_use', 'assigned_to' => 0,
          'department_id' => 0, 'location' => '', 'purchase_date' => '', 'warranty_until' => '', 'notes' => ''];
$fill = static fn(array $a): array => ['id' => (int) $a['id'], 'asset_tag' => $a['asset_tag'], 'asset_type' => $a['asset_type'],
    'name' => $a['name'], 'serial_number' => (string) $a['serial_number'], 'status' => $a['status'],
    'assigned_to' => (string) (int) $a['assigned_to'], 'department_id' => (string) (int) $a['department_id'],
    'location' => (string) $a['location'], 'purchase_date' => (string) $a['purchase_date'],
    'warranty_until' => (string) $a['warranty_until'], 'notes' => (string) $a['notes']];
$dv = $errors ? $old : ($dEdit ? $fill($dEdit) : $blank);

[$rows, $total, $page] = asset_rows($filters + ['q' => ''], page_number());
$counts = asset_counts();
$people = db()->query("SELECT id, full_name, email FROM users WHERE is_active = 1 ORDER BY full_name")->fetchAll();
$departments = db()->query('SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();
$self = url('admin/assets.php');
$err = static fn(string $k): string => isset($errors[$k])
    ? '<p class="field-error" id="as-' . e($k) . '-err" role="alert">' . icon('alert-circle', 14) . ' ' . e($errors[$k]) . '</p>' : '';
$bad = static fn(string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="as-' . e($k) . '-err"' : '';
$statusBadge = static fn(string $s): string => '<span class="badge ' . ['in_use' => 'badge-ok', 'in_stock' => 'badge-info',
    'in_repair' => 'badge-warn', 'retired' => 'badge-off'][$s] . '">' . e(ASSET_STATUSES[$s]) . '</span>';
$warranty = static function (?string $until): string {
    if (!$until) {
        return '<span class="muted">—</span>';
    }
    $past = $until < date('Y-m-d');
    return '<span' . ($past ? ' class="muted"' : '') . '>' . e(date('M j, Y', (int) strtotime($until))) . ($past ? ' (ended)' : '') . '</span>';
};

$page_title = $view ? $view['asset_tag'] : 'Assets';
$nav = 'assets';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($view): /* ---------- one asset with its tickets ---------- */ $vt = asset_tickets((int) $view['id']); ?>
<?= back_button('admin/assets.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow"><?= e(ASSET_TYPES[$view['asset_type']]) ?></p>
    <h1><?= e($view['asset_tag']) ?></h1>
    <p class="sub"><?= e($view['name']) ?> · <?= $statusBadge($view['status']) ?></p>
  </div>
  <?php if ($canEdit): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url_with('admin/assets.php', ['edit' => (int) $view['id']])) ?>" data-modal-open="asset-dialog" data-modal-mode="edit"
       data-modal-fill="<?= e(json_encode($fill($view), JSON_UNESCAPED_UNICODE)) ?>"><?= icon('file-pen', 15) ?> Edit asset</a>
  </div>
  <?php endif; ?>
</div>
<div class="grid-2 asset-view">
  <section class="panel" aria-labelledby="as-details-h">
    <h2 id="as-details-h" class="no-top">Details</h2>
    <dl class="meta">
      <dt>Used by</dt><dd><?= $view['assigned_name'] ? e($view['assigned_name']) . ' <span class="muted small">' . e((string) $view['assigned_email']) . '</span>' : '<span class="muted">Nobody</span>' ?></dd>
      <dt>Department</dt><dd><?= $view['department_name'] ? e($view['department_name']) : '<span class="muted">—</span>' ?></dd>
      <dt>Location</dt><dd><?= $view['location'] ? e($view['location']) : '<span class="muted">—</span>' ?></dd>
      <dt>Serial number</dt><dd><?= $view['serial_number'] ? '<code>' . e($view['serial_number']) . '</code>' : '<span class="muted">—</span>' ?></dd>
      <dt>Bought</dt><dd><?= $view['purchase_date'] ? e(date('M j, Y', (int) strtotime((string) $view['purchase_date']))) : '<span class="muted">—</span>' ?></dd>
      <dt>Warranty until</dt><dd><?= $warranty($view['warranty_until']) ?></dd>
      <?php if ($view['notes']): ?><dt>Notes</dt><dd><?= nl2br(e((string) $view['notes']), false) ?></dd><?php endif; ?>
    </dl>
  </section>
  <section class="panel" aria-labelledby="as-tickets-h">
    <h2 id="as-tickets-h" class="no-top">Tickets about this asset <span class="muted">(<?= count($vt) ?>)</span></h2>
    <?php if (!$vt): ?>
      <p class="muted">No tickets yet. Tickets are linked when the person chooses it on Create New Ticket, or when support
        staff link it on the ticket.</p>
    <?php else: ?>
      <ul class="asset-tickets">
        <?php foreach ($vt as $t): ?>
          <li><a class="ref" href="<?= e(ticket_url($t['reference'])) ?>"><?= e($t['reference']) ?></a> <?= status_badge((string) $t['status']) ?>
            <span><?= e($t['subject']) ?></span>
            <span class="muted small"><?= e($t['requester_name']) ?> · <?= time_tag((string) $t['created_at']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<?php else: /* ---------- the list ---------- */ ?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Knowledge &amp; assets</p>
    <h1>Assets</h1>
    <p class="sub">Laptops, printers and other equipment: who has them, where they are, and every ticket about them.
      An asset that is gone is set to Retired; nothing is deleted.</p>
  </div>
  <?php if ($canAdd): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url_with('admin/assets.php', ['add' => 1])) ?>" data-modal-open="asset-dialog" data-modal-mode="add"
       data-modal-fill="<?= e(json_encode(['id' => 0] + $blank, JSON_UNESCAPED_UNICODE)) ?>"><?= icon('file-plus', 15) ?> Add asset</a>
    <a class="btn btn-hero btn-hero-ghost" href="<?= e(url_with('admin/assets.php', ['import' => 1])) ?>" data-modal-open="import-dialog"><?= icon('arrow-up', 15) ?> Import from Excel</a>
  </div>
  <?php endif; ?>
</div>
<?php if (!$canAdd && !$canEdit): ?><?= view_only_notice('the assets') ?><?php endif; ?>

<div class="stats stats-cols-4 asset-stats">
  <?php foreach (['in_use' => ['user-check', 'ok'], 'in_stock' => ['layers', 'info'], 'in_repair' => ['alert-triangle', 'warn'], 'retired' => ['x-circle', '']] as $sk => [$ic, $tone]): ?>
    <div class="stat"><span class="stat-icon<?= $tone ? ' stat-icon-' . $tone : '' ?>"><?= icon($ic, 18) ?></span>
      <span class="stat-text"><span class="stat-num"><?= (int) $counts[$sk] ?></span><span class="stat-label"><?= e(ASSET_STATUSES[$sk]) ?></span></span></div>
  <?php endforeach; ?>
</div>

<form method="get" action="<?= e($self) ?>" class="panel report-filters asset-filters" role="search">
  <div>
    <label for="af-q">Search</label>
    <input id="af-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Tag, model, serial, person or place">
  </div>
  <div>
    <label for="af-type">Type</label>
    <select id="af-type" name="type" data-autosubmit>
      <option value="">Every type</option>
      <?php foreach (ASSET_TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>"<?= $filters['type'] === $tk ? ' selected' : '' ?>><?= e($tl) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="af-status">State</label>
    <select id="af-status" name="status" data-autosubmit>
      <option value="active"<?= $filters['status'] === 'active' ? ' selected' : '' ?>>All but retired</option>
      <?php foreach (ASSET_STATUSES as $sk => $sl): ?><option value="<?= e($sk) ?>"<?= $filters['status'] === $sk ? ' selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
      <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>>Everything</option>
    </select>
  </div>
  <button type="submit" class="btn btn-quiet filter-go"><?= icon('search', 15) ?> Search</button>
</form>

<?php if (!$rows): ?>
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon('monitor', 26) ?></span>
    <h2><?= $counts['all'] ? 'No assets match' : 'No assets yet' ?></h2>
    <p><?= $counts['all'] ? '<a href="' . e($self) . '">Show every asset</a>' : 'Add the laptops, desktops and printers, with the tag on their sticker and who uses them.' ?></p>
  </div>
<?php else: ?>
<div class="table-wrap">
  <table class="ticket-table asset-table">
    <thead><tr><th scope="col">Asset</th><th scope="col">Used by</th><th scope="col">State</th><th scope="col">Warranty until</th>
      <th scope="col">Tickets</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr<?= $a['status'] === 'retired' ? ' class="is-off"' : '' ?>>
        <td data-label="Asset" class="cell-main"><a href="<?= e(url_with('admin/assets.php', ['view' => (int) $a['id']])) ?>"><strong><?= e($a['asset_tag']) ?></strong></a>
          <span class="muted small asset-sub"><?= e(ASSET_TYPES[$a['asset_type']]) ?> · <?= e($a['name']) ?><?= $a['location'] ? ' · ' . e($a['location']) : '' ?></span></td>
        <td data-label="Used by" class="cell-inline"><?= $a['assigned_name'] ? e($a['assigned_name']) : '<span class="muted">Nobody</span>' ?></td>
        <td data-label="State"><?= $statusBadge($a['status']) ?></td>
        <td data-label="Warranty until" class="small cell-inline"><?= $warranty($a['warranty_until']) ?></td>
        <td data-label="Tickets" class="cell-inline"><?= (int) $a['ticket_count'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= pagination('admin/assets.php', $keep, $page, $total, ASSETS_PER_PAGE) ?>
<?php endif; ?>
<?php endif; /* list */ ?>

<?php if ($canAdd || $canEdit): ?>
<dialog class="cat-dialog asset-dialog" id="asset-dialog" aria-labelledby="asset-dialog-title" data-modal data-modal-params="add,edit"<?= $dialog ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e($self) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $dEdit ? (int) $dEdit['id'] : 0 ?>">
    <header class="cat-dialog-head">
      <h2 id="asset-dialog-title" data-modal-title="add:Add an asset,edit:Edit asset"><?= $dEdit ? 'Edit asset' : 'Add an asset' ?></h2>
      <a class="icon-btn" href="<?= e($view ? url_with('admin/assets.php', ['view' => (int) $view['id']]) : $self) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <div class="grid-2">
      <div>
        <label for="as-tag">Asset tag</label>
        <input id="as-tag" name="asset_tag" type="text" maxlength="40" required autocapitalize="characters" value="<?= e($dv['asset_tag']) ?>"
               placeholder="e.g. DCI-LAP-0457"<?= $bad('asset_tag') ?>>
        <?= $err('asset_tag') ?>
      </div>
      <div>
        <label for="as-type">Type</label>
        <select id="as-type" name="asset_type"<?= $bad('asset_type') ?>>
          <?php foreach (ASSET_TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>"<?= $dv['asset_type'] === $tk ? ' selected' : '' ?>><?= e($tl) ?></option><?php endforeach; ?>
        </select>
        <?= $err('asset_type') ?>
      </div>
      <div>
        <label for="as-name">Brand and model</label>
        <input id="as-name" name="name" type="text" maxlength="120" required value="<?= e($dv['name']) ?>" placeholder="e.g. Dell Latitude 5440"<?= $bad('name') ?>>
        <?= $err('name') ?>
      </div>
      <div>
        <label for="as-serial">Serial number <span class="muted">(optional)</span></label>
        <input id="as-serial" name="serial_number" type="text" maxlength="80" value="<?= e($dv['serial_number']) ?>"<?= $bad('serial_number') ?>>
        <?= $err('serial_number') ?>
      </div>
      <div>
        <label for="as-status">State</label>
        <select id="as-status" name="status"<?= $bad('status') ?>>
          <?php foreach (ASSET_STATUSES as $sk => $sl): ?><option value="<?= e($sk) ?>"<?= $dv['status'] === $sk ? ' selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
        </select>
        <?= $err('status') ?>
      </div>
      <div>
        <label for="as-person">Used by</label>
        <select id="as-person" name="assigned_to"<?= $bad('assigned_to') ?>>
          <option value="0">Nobody</option>
          <?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $dv['assigned_to'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['full_name']) ?> (<?= e($p['email']) ?>)</option><?php endforeach; ?>
        </select>
        <?= $err('assigned_to') ?>
      </div>
      <div>
        <label for="as-dept">Department <span class="muted">(optional)</span></label>
        <select id="as-dept" name="department_id"<?= $bad('department_id') ?>>
          <option value="0">None</option>
          <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"<?= (int) $dv['department_id'] === (int) $d['id'] ? ' selected' : '' ?>><?= e(department_label($d['code'], $d['name'])) ?></option><?php endforeach; ?>
        </select>
        <?= $err('department_id') ?>
      </div>
      <div>
        <label for="as-location">Location <span class="muted">(optional)</span></label>
        <input id="as-location" name="location" type="text" maxlength="120" value="<?= e($dv['location']) ?>" placeholder="e.g. Head office, 3rd floor"<?= $bad('location') ?>>
        <?= $err('location') ?>
      </div>
      <div>
        <label for="as-bought">Bought on <span class="muted">(optional)</span></label>
        <input id="as-bought" name="purchase_date" type="date" value="<?= e($dv['purchase_date']) ?>"<?= $bad('purchase_date') ?>>
        <?= $err('purchase_date') ?>
      </div>
      <div>
        <label for="as-warranty">Warranty until <span class="muted">(optional)</span></label>
        <input id="as-warranty" name="warranty_until" type="date" value="<?= e($dv['warranty_until']) ?>"<?= $bad('warranty_until') ?>>
        <?= $err('warranty_until') ?>
      </div>
    </div>
    <label for="as-notes">Notes <span class="muted">(optional)</span></label>
    <textarea id="as-notes" name="notes" rows="3" maxlength="1000"<?= $bad('notes') ?>><?= e($dv['notes']) ?></textarea>
    <?= $err('notes') ?>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e($view ? url_with('admin/assets.php', ['view' => (int) $view['id']]) : $self) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Saving…" data-modal-title="add:Add asset,edit:Save"><?= $dEdit ? 'Save' : 'Add asset' ?></button>
    </footer>
  </form>
</dialog>

<?php if ($canAdd): /* Import from Excel (CSV) */ ?>
<dialog class="cat-dialog import-dialog" id="import-dialog" aria-labelledby="import-title" data-modal data-modal-params="import"<?= $importOpen ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e($self) ?>" enctype="multipart/form-data" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="import">
    <header class="cat-dialog-head">
      <h2 id="import-title">Import assets from Excel</h2>
      <a class="icon-btn" href="<?= e($self) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <ol class="import-steps">
      <li><a href="<?= e(url_with('admin/assets.php', ['template' => 1])) ?>" download><?= icon('arrow-down', 14) ?> Download the template</a>
        and open it in Excel.</li>
      <li>One asset per line. Required: <strong>tag</strong>, <strong>type</strong> (laptop, desktop, monitor, printer, phone,
        tablet, network, peripheral, other), <strong>model</strong> and <strong>state</strong> (in_use, in_stock, in_repair,
        retired). "in_use" also needs <strong>user_email</strong>. department = its code (ITG ...); dates as 2026-12-31.</li>
      <li>Save it with <strong>File &gt; Save As &gt; CSV UTF-8</strong> and choose it below.</li>
    </ol>
    <label for="imp-file">CSV file</label>
    <input id="imp-file" name="csv" type="file" accept=".csv,text/csv" required<?= $importErrors ? ' aria-invalid="true" aria-describedby="imp-errors"' : '' ?>>
    <p class="hint">All or nothing: if a line has a mistake, nothing is added and each mistake is listed with its line number.</p>
    <?php if ($importErrors): ?>
      <div class="import-errors" id="imp-errors" role="alert">
        <p><strong><?= count($importErrors) === 1 ? '1 thing to fix' : count($importErrors) . ' things to fix' ?></strong> (nothing was added):</p>
        <ul><?php foreach (array_slice($importErrors, 0, 30) as $ie): ?><li><?= e($ie) ?></li><?php endforeach; ?></ul>
        <?php if (count($importErrors) > 30): ?><p class="small">… and <?= count($importErrors) - 30 ?> more.</p><?php endif; ?>
      </div>
    <?php endif; ?>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e($self) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Importing…"><?= icon('arrow-up', 15) ?> Import</button>
    </footer>
  </form>
</dialog>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
