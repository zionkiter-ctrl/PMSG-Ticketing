<?php
// Raise a new ticket (every signed-in role).
// The form is a chain: team (ITG / CCG) → request type → category → sub-category → details.
// Each choice only offers what fits the one before it. The server rebuilds and re-checks the whole chain,
// so routing and approval never depend on the browser. assets/app.js makes the chain update instantly;
// without JavaScript the "Continue" buttons reload the page with the next step.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/../includes/ticket_ui.php';

$catalog = request_catalog();

$form = ['support_group' => '', 'request_type' => '', 'category' => 0, 'subcategory' => 0,
         'subject' => '', 'department_id' => 0, 'priority' => 'medium', 'description' => ''];
$error = '';

// Reads the chain from POST and drops any choice that no longer fits the choice above it.
function read_request_chain(array $catalog): array
{
    $group = (string) ($_POST['support_group'] ?? '');
    $group = isset(GROUP_REQUEST_TYPES[$group]) ? $group : '';
    $type = (string) ($_POST['request_type'] ?? '');
    if ($group !== '' && count(GROUP_REQUEST_TYPES[$group]) === 1) {
        $type = GROUP_REQUEST_TYPES[$group][0];  // e.g. CCG and TSG only take service requests
    } elseif ($group === '' || !in_array($type, GROUP_REQUEST_TYPES[$group], true)) {
        $type = '';
    }
    $categoryId = (int) ($_POST['category'] ?? 0);
    $subId = (int) ($_POST['subcategory'] ?? 0);
    $category = null;
    foreach (($group && $type) ? $catalog[$group][$type] : [] as $c) {
        if ($c['id'] === $categoryId) {
            $category = $c;
        }
    }
    if (!$category) {
        $categoryId = 0;
        $subId = 0;
    } elseif (!in_array($subId, array_column($category['children'], 'id'), true)) {
        $subId = 0;
    }
    return ['support_group' => $group, 'request_type' => $type, 'category' => $categoryId, 'subcategory' => $subId];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_was_too_large()) {
        $error = 'Your attachments are too large to send together. Attach fewer or smaller files and try again.';
    } else {
        csrf_check();
        $form = read_request_chain($catalog) + [
            'subject'       => clean_line((string) ($_POST['subject'] ?? '')),
            'department_id' => (int) ($_POST['department_id'] ?? 0),
            'priority'      => (string) ($_POST['priority'] ?? ''),
            'description'   => clean_text((string) ($_POST['description'] ?? '')),
        ];
        $refreshOnly = (string) ($_POST['step'] ?? '') === 'refresh';
        if ($refreshOnly && !in_array($form['priority'], TICKET_PRIORITIES, true)) {
            $form['priority'] = 'medium';
        }

        // "Continue" without JavaScript: just show the next step, no validation.
        if (!$refreshOnly) {
            $files = uploaded_files('attachments');
            [$leaf, $error] = resolve_request($form, $catalog);
            $error = (string) ($error ?? new_ticket_problem($form) ?? '');
            $valid = [];
            if ($error === '') {
                [$valid, $fileError] = validate_uploads($files);
                $error = (string) $fileError;
            }
            if ($error === '') {
                $ref = create_ticket($me, $form, $leaf, $valid);
                $team = support_group_label($leaf['support_group'], true);
                flash_set('ok', (int) $leaf['requires_approval'] === 1
                    ? "Ticket {$ref} was sent to the IT Manager/Admin for approval. Once approved it goes to {$team} support."
                    : "Ticket {$ref} was sent to {$team} support. You can follow it and reply here.");
                redirect('tickets/view.php?ref=' . rawurlencode($ref));
            }
            if ($files) {
                $error .= ' For your security, choose your attachments again.';
            }
        }
    }
}

// ---- What to show for the current choices ----
$group = $form['support_group'];
$type = $form['request_type'];
$categories = ($group && $type) ? $catalog[$group][$type] : [];
$category = null;
foreach ($categories as $c) {
    if ($c['id'] === $form['category']) {
        $category = $c;
    }
}
$leafApproval = null;   // null = nothing final chosen yet
if ($category && !$category['children']) {
    $leafApproval = $category['approval'];
} elseif ($category) {
    foreach ($category['children'] as $child) {
        if ($child['id'] === $form['subcategory']) {
            $leafApproval = $child['approval'];
        }
    }
}
$departments = active_departments();

// The catalog for app.js: group → type → categories (id, name, description, children with approval flags).
$catalogJson = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$groupTypesJson = json_encode(GROUP_REQUEST_TYPES, JSON_THROW_ON_ERROR);
$askType = $group !== '' && count(GROUP_REQUEST_TYPES[$group]) > 1;   // teams with one type skip this question
$categoryLabel = $type === 'incident' ? 'Incident category'
               : (($group !== '' && !$askType) ? 'Request category' : 'Category');

$page_title = 'New ticket';
$nav = 'new';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>New ticket</h1>
    <p class="sub">Choose the team and the kind of request, then tell us the details. Requests that need approval go to the IT Manager/Admin first.</p>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('tickets/new.php')) ?>" enctype="multipart/form-data" class="panel form-narrow request-form"
      data-busy-form data-request-form data-catalog="<?= e($catalogJson) ?>" data-group-types="<?= e($groupTypesJson) ?>">
  <?= csrf_field() ?>

  <fieldset class="choice-grid" data-step="group">
    <legend>Which team can help?</legend>
    <?php foreach (SUPPORT_GROUPS as $g => $label): ?>
      <label class="role-option">
        <input type="radio" name="support_group" value="<?= e($g) ?>" <?= $group === $g ? 'checked' : '' ?> required>
        <span><strong><?= e($label) ?></strong><small><?= e(SUPPORT_GROUP_HELP[$g]) ?></small></span>
      </label>
    <?php endforeach; ?>
  </fieldset>

  <fieldset class="choice-grid" data-step="type" <?= $askType ? '' : 'hidden' ?>>
    <legend>Request type</legend>
    <?php foreach (REQUEST_TYPES as $t => $typeLabel): ?>
      <label class="role-option" data-type-option="<?= e($t) ?>" <?= $askType && in_array($t, GROUP_REQUEST_TYPES[$group], true) ? '' : 'hidden' ?>>
        <input type="radio" name="request_type" value="<?= e($t) ?>" <?= $askType && $type === $t ? 'checked' : '' ?>>
        <span><strong><?= e($typeLabel) ?></strong><small><?= e(REQUEST_TYPE_HELP[$t]) ?></small></span>
      </label>
    <?php endforeach; ?>
  </fieldset>

  <div data-step="category" <?= $categories ? '' : 'hidden' ?>>
    <label for="category"><span data-category-label><?= e($categoryLabel) ?></span></label>
    <select id="category" name="category" aria-describedby="category-hint">
      <option value="0">Choose a category…</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= $c['id'] === $form['category'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="hint" id="category-hint" data-category-hint <?= ($category['description'] ?? '') === '' ? 'hidden' : '' ?>><?= e($category['description'] ?? '') ?></p>
  </div>

  <div data-step="subcategory" <?= ($category && $category['children']) ? '' : 'hidden' ?>>
    <label for="subcategory">Sub-category</label>
    <select id="subcategory" name="subcategory">
      <option value="0">Choose a sub-category…</option>
      <?php if ($category): ?>
        <?php foreach ([false => 'No approval needed', true => 'IT Manager/Admin approval required'] as $needs => $heading):
              $opts = array_filter($category['children'], fn($ch) => $ch['approval'] === (bool) $needs);
              if (!$opts) continue; ?>
          <optgroup label="<?= e($heading) ?>">
            <?php foreach ($opts as $ch): ?>
              <option value="<?= (int) $ch['id'] ?>" <?= $ch['id'] === $form['subcategory'] ? 'selected' : '' ?>><?= e($ch['name']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      <?php endif; ?>
    </select>
  </div>

  <p class="form-actions" data-nojs>
    <button type="submit" name="step" value="refresh" class="btn btn-quiet" formnovalidate>Continue</button>
    <span class="hint">Shows the choices for what you picked.</span>
  </p>

  <div class="notice notice-info" role="status" data-approval-note <?= $leafApproval === null ? 'hidden' : '' ?>>
    <?php if ($leafApproval): ?>
      <strong>IT Manager/Admin approval required.</strong> Your ticket goes to the IT Manager/Admin first, then to <?= e($group) ?> support once approved.
    <?php elseif ($leafApproval === false): ?>
      <strong>No approval needed.</strong> Your ticket goes straight to <?= e($group) ?> support.
    <?php endif; ?>
  </div>

  <div data-step="details" <?= $leafApproval === null ? 'hidden' : '' ?>>
    <label for="subject">Subject</label>
    <input id="subject" name="subject" type="text" maxlength="<?= SUBJECT_MAX ?>" required
           value="<?= e($form['subject']) ?>" placeholder="e.g. Printer on 2nd floor is jammed" aria-describedby="subject-hint">
    <p class="hint" id="subject-hint">One line that sums up the problem or request.</p>

    <label for="department_id">Your department <span class="muted">(optional)</span></label>
    <select id="department_id" name="department_id">
      <option value="0">Not specified</option>
      <?php foreach ($departments as $d): ?>
        <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === $form['department_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
      <?php endforeach; ?>
    </select>

    <fieldset class="choice-grid">
      <legend>How urgent is it?</legend>
      <?php foreach (TICKET_PRIORITIES as $p): ?>
        <label class="role-option">
          <input type="radio" name="priority" value="<?= e($p) ?>" <?= $form['priority'] === $p ? 'checked' : '' ?> required>
          <span><strong><?= e(priority_label($p)) ?></strong><small><?= e(priority_help($p)) ?></small></span>
        </label>
      <?php endforeach; ?>
    </fieldset>

    <label for="description">Description</label>
    <textarea id="description" name="description" rows="8" maxlength="<?= TEXT_MAX ?>" required
              aria-describedby="description-hint"><?= e($form['description']) ?></textarea>
    <p class="hint" id="description-hint">What happened or what you need, when, what you already tried, and any error message.
      For requests that need approval, say why you need it.</p>

    <?= file_field() ?>

    <p class="form-actions">
      <button type="submit" class="btn" data-busy-label="Sending…">Send ticket</button>
      <a class="btn btn-quiet" href="<?= e(url('tickets/mine.php')) ?>">Cancel</a>
    </p>
  </div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
