<?php
// Raise a new ticket (every signed-in role).
// The form is a chain: team (ITG / CCG) → request type → category → sub-category → details.
// Each choice only offers what fits the one before it. The server rebuilds and re-checks the whole chain,
// so routing and approval never depend on the browser. assets/app.js makes the chain update instantly;
// without JavaScript the "Continue" buttons reload the page with the next step.
// "Save as draft" keeps the form for later (table ticket_drafts, once migration 008 has run); ?draft=ID opens it
// again. Sending a ticket from a draft removes the draft. Attachments are not kept in drafts.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('tickets.create');
require __DIR__ . '/../includes/ticket_ui.php';

$catalog = request_catalog();

$form = ['support_group' => '', 'request_type' => '', 'category' => 0, 'subcategory' => 0,
         'subject' => '', 'department_id' => 0, 'priority' => 'medium', 'description' => '',
         'impact' => '', 'urgency' => '', 'location' => '', 'justification' => '',
         'contact_number' => '', 'affected_user' => '', 'affected_asset' => '', 'device_name' => '', 'asset_id' => 0];
$error = '';
$errorField = '';   // which field the error belongs to (UI-REVIEW E5): the message is shown under it
$draftsOn = drafts_available();
// Every account has a department; the ticket takes it from the account instead of asking again (UI-REVIEW E6).
$myDept = (int) ($me['department_id'] ?? 0);
if ($myDept > 0 && !department_is_active($myDept)) {
    $myDept = 0;
}
// Phase 4 (migration 009): Impact x Urgency instead of choosing the priority, plus Location and Justification.
$p4 = phase4_ready();
// Process Map (migration 013): contact number, affected user, affected asset and device name, all optional.
$pm = process_ready();
// Asset inventory (migration 014): the person's own devices, to say which one the ticket is about.
$myAssets = assets_ready() ? assets_of_user((int) $me['id']) : [];
$myAssetIds = array_map('intval', array_column($myAssets, 'id'));

// The Phase 4 answers from $in, cleaned. The priority follows from Impact x Urgency (priority_matrix).
function read_phase4_fields(array $in): array
{
    $impact = (string) ($in['impact'] ?? '');
    $urgency = (string) ($in['urgency'] ?? '');
    $f = [
        'impact'        => in_array($impact, LEVELS, true) ? $impact : '',
        'urgency'       => in_array($urgency, LEVELS, true) ? $urgency : '',
        'location'      => mb_substr(clean_line((string) ($in['location'] ?? '')), 0, LOCATION_MAX + 1),
        'justification' => clean_text((string) ($in['justification'] ?? '')),
    ];
    if ($f['impact'] !== '' && $f['urgency'] !== '') {
        $f['priority'] = priority_from($f['impact'], $f['urgency']);
    }
    return $f;
}
$draft = null;     // the person's own draft being edited, if any

// Reads the chain from $in (POST or a saved draft) and drops any choice that no longer fits the one above it.
function read_request_chain(array $catalog, array $in): array
{
    $group = (string) ($in['support_group'] ?? '');
    $group = isset(GROUP_REQUEST_TYPES[$group]) ? $group : '';
    $type = (string) ($in['request_type'] ?? '');
    if ($group !== '' && count(GROUP_REQUEST_TYPES[$group]) === 1) {
        $type = GROUP_REQUEST_TYPES[$group][0];  // e.g. CCG and TSG only take service requests
    } elseif ($group === '' || !in_array($type, GROUP_REQUEST_TYPES[$group], true)) {
        $type = '';
    }
    $categoryId = (int) ($in['category'] ?? 0);
    $subId = (int) ($in['subcategory'] ?? 0);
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

// Opening a saved draft (GET ?draft=ID): only the person's own; anything else is "not found".
$draftId = (int) ($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['draft_id'] ?? 0) : ($_GET['draft'] ?? 0));
if ($draftId > 0) {
    $draft = $draftsOn ? find_own_draft($me, $draftId) : null;
    if (!$draft && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        not_found();
    }
    if (!$draft) {
        $draftId = 0;   // deleted meanwhile: saving makes a new draft, sending works as usual
    }
}
// Coming from a team card on the dashboard (?team=ITG): that team is already chosen.
$preTeam = (string) ($_GET['team'] ?? '');
if (!$draft && $_SERVER['REQUEST_METHOD'] !== 'POST' && isset(GROUP_REQUEST_TYPES[$preTeam])) {
    $form = read_request_chain($catalog, ['support_group' => $preTeam]) + $form;
}
if ($draft && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $saved = draft_to_form($draft);
    $form = read_request_chain($catalog, $saved) + [
        'subject'       => $saved['subject'],
        'department_id' => $saved['department_id'],
        'priority'      => in_array($saved['priority'], TICKET_PRIORITIES, true) ? $saved['priority'] : 'medium',
        'description'   => $saved['description'],
    ];
    if ($p4) {
        $form = read_phase4_fields($saved) + $form;
    }
    if ($pm) {
        $form = read_process_fields($saved)[0] + $form;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_was_too_large()) {
        $error = 'Your attachments are too large to send together. Attach fewer or smaller files and try again.';
        $errorField = 'attachments';
    } else {
        csrf_check();
        $form = read_request_chain($catalog, $_POST) + [
            'subject'       => clean_line((string) ($_POST['subject'] ?? '')),
            'department_id' => $myDept ?: (int) ($_POST['department_id'] ?? 0),
            'priority'      => (string) ($_POST['priority'] ?? ''),
            'description'   => clean_text((string) ($_POST['description'] ?? '')),
        ];
        if ($p4) {
            $form = read_phase4_fields($_POST) + $form;
            if ($form['impact'] === '' || $form['urgency'] === '') {
                $form['priority'] = 'medium';   // not used: the check below asks for both answers first
            }
        }
        $processErrors = [];
        if ($pm) {
            [$processValues, $processErrors] = read_process_fields($_POST);
            $form = $processValues + $form;
        }
        $form['asset_id'] = in_array((int) ($_POST['asset_id'] ?? 0), $myAssetIds, true) ? (int) $_POST['asset_id'] : 0;
        if ($pm && $form['asset_id'] > 0 && $form['affected_asset'] === '') {   // the chosen device names the asset
            foreach ($myAssets as $ma) {
                if ((int) $ma['id'] === $form['asset_id']) {
                    $form['affected_asset'] = asset_label($ma);
                }
            }
        }
        $refreshOnly = (string) ($_POST['step'] ?? '') === 'refresh';
        if ($refreshOnly && !in_array($form['priority'], TICKET_PRIORITIES, true)) {
            $form['priority'] = 'medium';
        }

        // "Save as draft": keep everything typed so far, no validation of the request itself.
        if ($draftsOn && ($_POST['save_draft'] ?? '') === '1') {
            if (!in_array($form['priority'], TICKET_PRIORITIES, true)) {
                $form['priority'] = 'medium';
            }
            [$savedId, $draftError] = save_draft($me, $form, $draftId);
            if ($draftError === null) {
                flash_set('ok', 'Draft saved. You can find it under My Tickets → Drafts.'
                    . (uploaded_files('attachments') ? ' Attachments are not saved with drafts; add them when you send it.' : ''));
                redirect('tickets/new.php?draft=' . $savedId);
            }
            $error = $draftError;
            $refreshOnly = true;   // show the form again without checking it as a ticket
        }

        // "Continue" without JavaScript: just show the next step, no validation.
        if (!$refreshOnly) {
            $files = uploaded_files('attachments');
            [$leaf, $error] = resolve_request($form, $catalog);
            if ($error !== null) {
                $errorField = match (true) {
                    str_starts_with($error, 'Choose the team')       => 'support_group',
                    str_starts_with($error, 'Choose a request type') => 'request_type',
                    str_starts_with($error, 'Choose a sub-category') => 'subcategory',
                    default                                          => 'category',
                };
            } else {
                [$errorField, $error] = new_ticket_check($form, (int) ($leaf['requires_approval'] ?? 0) === 1) ?? ['', ''];
                if ((string) $error === '' && $processErrors) {
                    $errorField = (string) array_key_first($processErrors);
                    $error = $processErrors[$errorField];
                }
            }
            $error = (string) $error;
            $valid = [];
            if ($error === '') {
                [$valid, $fileError] = validate_uploads($files);
                $error = (string) $fileError;
                $errorField = $error !== '' ? 'attachments' : '';
            }
            if ($error === '') {
                $ref = create_ticket($me, $form, $leaf, $valid);
                if ($draftId > 0) {
                    delete_own_draft($me, $draftId);   // the draft has become this ticket
                }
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
$matrixJson = json_encode($p4 ? priority_matrix() : new stdClass(), JSON_THROW_ON_ERROR);
$locations = array_values(array_filter(array_map('strval', (array) (cfg('locations') ?? []))));
$groupTypesJson = json_encode(GROUP_REQUEST_TYPES, JSON_THROW_ON_ERROR);
$askType = $group !== '' && count(GROUP_REQUEST_TYPES[$group]) > 1;   // teams with one type skip this question
$categoryLabel = $type === 'incident' ? 'Incident category'
               : (($group !== '' && !$askType) ? 'Request category' : 'Category');
if ($myDept > 0) {
    $form['department_id'] = $myDept;
}

// Field errors (E5): the field gets a red outline and aria-invalid; the message sits right under it.
$fieldErr = static fn(string $f): string => $errorField === $f
    ? '<p class="field-error" id="err-' . e($f) . '">' . icon('alert-circle', 15) . '<span>' . e($error) . '</span></p>' : '';
$invalid = static fn(string $f, string $hint = ''): string => $errorField === $f
    ? ' aria-invalid="true" aria-describedby="err-' . e($f) . ($hint !== '' ? ' ' . e($hint) : '') . '"'
    : ($hint !== '' ? ' aria-describedby="' . e($hint) . '"' : '');
$errClass = static fn(string $f): string => $errorField === $f ? ' has-error' : '';

// Step indicator (E7). app.js keeps it up to date as choices change.
$typeKnown = $type !== '';
$formSteps = [
    'team'     => ['Team', $group !== '' ? 'done' : 'current'],
    'type'     => ['Request type', $typeKnown ? 'done' : ($group !== '' ? 'current' : 'todo')],
    'category' => ['Category', $leafApproval !== null ? 'done' : ($typeKnown ? 'current' : 'todo')],
    'details'  => ['Details', $leafApproval !== null ? 'current' : 'todo'],
];

$page_title = 'Create New Ticket';
$nav = 'new';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <h1>Create New Ticket</h1>
    <p class="sub">Choose the team and the kind of request, then tell us the details. Requests that need approval go to the IT Manager/Admin first.</p>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><strong>Please check your ticket.</strong> <?= e($error) ?>
    <?php if ($errorField !== ''): ?><a href="#err-<?= e($errorField) ?>" data-jump-error>Show me</a><?php endif; ?></div>
<?php endif; ?>
<?php if ($draft): ?>
  <div class="notice notice-info draft-note" role="status">
    <?= icon('file-pen', 16) ?>
    <span>You are working on a <strong>draft</strong> saved <?= time_tag($draft['updated_at']) ?>.
      Sending the ticket removes the draft. <a href="<?= e(url_with('tickets/mine.php', ['show' => 'drafts'])) ?>">All drafts</a></span>
  </div>
<?php endif; ?>

<form method="post" action="<?= e(url('tickets/new.php')) ?>" enctype="multipart/form-data" class="panel form-narrow request-form"
      data-busy-form data-request-form data-catalog="<?= e($catalogJson) ?>" data-group-types="<?= e($groupTypesJson) ?>"
      data-priority-matrix="<?= e($matrixJson) ?>"
      data-warn-unsaved="<?= $error !== '' && ($form['subject'] !== '' || $form['description'] !== '') ? 'dirty' : '1' ?>">
  <?= csrf_field() ?>
  <?php if ($draftId > 0): ?><input type="hidden" name="draft_id" value="<?= (int) $draftId ?>"><?php endif; ?>

  <ol class="form-steps" data-form-steps aria-label="Steps">
    <?php $n = 0; foreach ($formSteps as $sKey => [$sLabel, $sState]): $n++; ?>
      <li class="fstep is-<?= e($sState) ?>" data-fstep="<?= e($sKey) ?>"<?= $sState === 'current' ? ' aria-current="step"' : '' ?>>
        <span class="fstep-num" aria-hidden="true"><?= $sState === 'done' ? icon('check', 13) : $n ?></span>
        <span class="fstep-label"><?= e($sLabel) ?></span></li>
    <?php endforeach; ?>
  </ol>

  <fieldset class="choice-grid<?= $errClass('support_group') ?>" data-step="group"<?= $invalid('support_group') ?>>
    <legend>Which team can help?</legend>
    <?= $fieldErr('support_group') ?>
    <?php foreach (SUPPORT_GROUPS as $g => $label): ?>
      <?php $gName = trim((string) (explode('–', $label, 2)[1] ?? $label)); ?>
      <label class="role-option team-option team-option-<?= e(strtolower($g)) ?>">
        <input type="radio" name="support_group" value="<?= e($g) ?>" <?= $group === $g ? 'checked' : '' ?> required>
        <span class="team-icon" aria-hidden="true"><?= icon(TEAM_ICONS[$g] ?? 'ticket', 22) ?></span>
        <span class="team-body"><strong><span class="team-code"><?= e($g) ?></span><span class="visually-hidden"> – </span><?= e($gName) ?></strong><small><?= e(SUPPORT_GROUP_HELP[$g]) ?></small></span>
        <span class="team-check" aria-hidden="true"><?= icon('check', 14) ?></span>
      </label>
    <?php endforeach; ?>
  </fieldset>

  <fieldset class="choice-grid<?= $errClass('request_type') ?>" data-step="type" <?= $askType ? '' : 'hidden' ?><?= $invalid('request_type') ?>>
    <legend>Request type</legend>
    <?= $fieldErr('request_type') ?>
    <?php foreach (REQUEST_TYPES as $t => $typeLabel): ?>
      <label class="role-option" data-type-option="<?= e($t) ?>" <?= $askType && in_array($t, GROUP_REQUEST_TYPES[$group], true) ? '' : 'hidden' ?>>
        <input type="radio" name="request_type" value="<?= e($t) ?>" <?= $askType && $type === $t ? 'checked' : '' ?>>
        <span><strong><?= e($typeLabel) ?></strong><small><?= e(REQUEST_TYPE_HELP[$t]) ?></small></span>
      </label>
    <?php endforeach; ?>
  </fieldset>

  <div class="cat-row">
    <div data-step="category" <?= $categories ? '' : 'hidden' ?>>
      <label for="category"><span data-category-label><?= e($categoryLabel) ?></span></label>
      <select id="category" name="category"<?= $invalid('category', 'category-hint') ?>>
        <option value="0">Choose a category…</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= $c['id'] === $form['category'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?= $fieldErr('category') ?>
      <p class="hint" id="category-hint" data-category-hint <?= ($category['description'] ?? '') === '' ? 'hidden' : '' ?>><?= e($category['description'] ?? '') ?></p>
    </div>

    <div data-step="subcategory" <?= ($category && $category['children']) ? '' : 'hidden' ?>>
      <label for="subcategory">Sub-category</label>
      <select id="subcategory" name="subcategory"<?= $invalid('subcategory') ?>>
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
      <?= $fieldErr('subcategory') ?>
    </div>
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
           value="<?= e($form['subject']) ?>" placeholder="e.g. Printer on 2nd floor is jammed"<?= $invalid('subject', 'subject-hint') ?>>
    <?= $fieldErr('subject') ?>
    <p class="hint" id="subject-hint">One line that sums up the problem or request.</p>
    <?php if (kb_ready()): /* app.js fills this with knowledge base articles that match the subject (kb_suggest.php) */ ?>
      <div class="kb-suggest" data-kb-suggest="<?= e(url('kb_suggest.php')) ?>" aria-live="polite" hidden>
        <p class="kb-suggest-title"><?= icon('book-open', 15) ?> Maybe this already answers it:</p>
        <ul class="kb-suggest-list" data-kb-suggest-list></ul>
        <p class="hint no-margin">Opens in a new tab, so your ticket stays here.</p>
      </div>
    <?php endif; ?>

    <?php if ($myDept === 0): /* accounts without a department (some staff) may still choose one */ ?>
    <label for="department_id">Your department <span class="muted">(optional)</span></label>
    <select id="department_id" name="department_id"<?= $invalid('department_id') ?>>
      <option value="0">Not specified</option>
      <?php foreach ($departments as $d): ?>
        <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === $form['department_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <?= $fieldErr('department_id') ?>
    <?php endif; ?>

    <?php if ($p4): /* Phase 4: two plain questions; the priority follows from the IT Manager/Admin's matrix */ ?>
      <label for="location">Location <span class="muted">(optional)</span></label>
      <input id="location" name="location" type="text" maxlength="<?= LOCATION_MAX ?>" value="<?= e($form['location']) ?>"
             placeholder="e.g. Head office, 3rd floor"<?= $invalid('location', 'location-hint') ?><?= $locations ? ' list="location-list"' : '' ?>>
      <?= $fieldErr('location') ?>
      <?php if ($locations): ?>
        <datalist id="location-list"><?php foreach ($locations as $loc): ?><option value="<?= e($loc) ?>"><?php endforeach; ?></datalist>
      <?php endif; ?>
      <p class="hint" id="location-hint">Where the problem is, so the team knows where to go.</p>

      <?php if ($myAssets): /* asset inventory: one of the person's own devices */ ?>
        <label for="asset_id">Which of your devices is it about? <span class="muted">(optional)</span></label>
        <select id="asset_id" name="asset_id" aria-describedby="asset_id-hint">
          <option value="0">None, or a device that is not mine</option>
          <?php foreach ($myAssets as $ma): ?>
            <option value="<?= (int) $ma['id'] ?>"<?= (int) $form['asset_id'] === (int) $ma['id'] ? ' selected' : '' ?>><?= e(asset_label($ma)) ?> (<?= e(ASSET_TYPES[$ma['asset_type']] ?? '') ?>)</option>
          <?php endforeach; ?>
        </select>
        <p class="hint" id="asset_id-hint">The devices registered to you. The team then sees the device and its earlier tickets.</p>
      <?php endif; ?>

      <?php if ($pm): /* Process Map "Create ticket" fields, all optional */ ?>
      <div class="grid-2 process-fields">
        <?php foreach (PROCESS_FIELDS as $pk => [$pLabel, $pMax, $pHint]): ?>
          <div>
            <label for="<?= e($pk) ?>"><?= e($pLabel) ?> <span class="muted">(optional)</span></label>
            <input id="<?= e($pk) ?>" name="<?= e($pk) ?>" type="<?= $pk === 'contact_number' ? 'tel' : 'text' ?>" maxlength="<?= (int) $pMax ?>"
                   value="<?= e($form[$pk]) ?>"<?= $pk === 'contact_number' ? ' autocomplete="tel" inputmode="tel"' : ' autocomplete="off"' ?>
                   <?= $invalid($pk, $pk . '-hint') ?>>
            <?= $fieldErr($pk) ?>
            <p class="hint" id="<?= e($pk) ?>-hint"><?= e($pHint) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <fieldset class="choice-grid choice-grid-3<?= $errClass('impact') ?>"<?= $invalid('impact') ?>>
        <legend>How many people are affected?</legend>
        <?= $fieldErr('impact') ?>
        <?php foreach (IMPACT_CHOICES as $lv => [$title, $help]): ?>
          <label class="role-option">
            <input type="radio" name="impact" value="<?= e($lv) ?>" <?= $form['impact'] === $lv ? 'checked' : '' ?> required>
            <span><strong><?= e($title) ?></strong><small><?= e($help) ?></small></span>
          </label>
        <?php endforeach; ?>
      </fieldset>

      <fieldset class="choice-grid choice-grid-3<?= $errClass('urgency') ?>"<?= $invalid('urgency') ?>>
        <legend>How much does it stop your work?</legend>
        <?= $fieldErr('urgency') ?>
        <?php foreach (URGENCY_CHOICES as $lv => [$title, $help]): ?>
          <label class="role-option">
            <input type="radio" name="urgency" value="<?= e($lv) ?>" <?= $form['urgency'] === $lv ? 'checked' : '' ?> required>
            <span><strong><?= e($title) ?></strong><small><?= e($help) ?></small></span>
          </label>
        <?php endforeach; ?>
      </fieldset>
      <p class="priority-preview" data-priority-preview <?= ($form['impact'] && $form['urgency']) ? '' : 'hidden' ?>>
        Priority: <span data-priority-value><?= ($form['impact'] && $form['urgency']) ? priority_badge($form['priority']) : '' ?></span>
        <span class="hint">Worked out from your two answers. The team can change it if needed.</span>
      </p>
    <?php else: ?>
    <fieldset class="choice-grid<?= $errClass('priority') ?>"<?= $invalid('priority') ?>>
      <legend>How urgent is it?</legend>
      <?= $fieldErr('priority') ?>
      <?php foreach (TICKET_PRIORITIES as $p): ?>
        <label class="role-option">
          <input type="radio" name="priority" value="<?= e($p) ?>" <?= $form['priority'] === $p ? 'checked' : '' ?> required>
          <span><strong><?= e(priority_label($p)) ?></strong><small><?= e(priority_help($p)) ?></small></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <?php endif; ?>

    <label for="description">Description</label>
    <textarea id="description" name="description" rows="8" maxlength="<?= TEXT_MAX ?>" required
              <?= $invalid('description', 'description-hint') ?>><?= e($form['description']) ?></textarea>
    <?= $fieldErr('description') ?>
    <p class="hint" id="description-hint">What happened or what you need, when, what you already tried, and any error message.<?php if (!$p4): ?>
      For requests that need approval, say why you need it.<?php endif; ?></p>

    <?php if ($p4): /* Only for requests that need approval (app.js shows it together with the approval note) */ ?>
      <div data-justification <?= $leafApproval ? '' : 'hidden' ?>>
        <label for="justification">Business justification</label>
        <textarea id="justification" name="justification" rows="3" maxlength="<?= JUSTIFICATION_MAX ?>"
                  <?= $invalid('justification', 'justification-hint') ?><?= $leafApproval ? ' required' : '' ?>><?= e($form['justification']) ?></textarea>
        <?= $fieldErr('justification') ?>
        <p class="hint" id="justification-hint">Why you need this, for the IT Manager/Admin who approves it.</p>
      </div>
    <?php endif; ?>

    <?= file_field() ?>
    <?= $fieldErr('attachments') ?>

    <p class="form-actions">
      <button type="submit" class="btn btn-send" data-busy-label="Sending…" data-review-open><?= icon('arrow-right', 16) ?><span>Send ticket</span></button>
      <?php if ($draftsOn): ?>
        <button type="submit" name="save_draft" value="1" class="btn btn-quiet" formnovalidate><?= icon('file-pen', 15) ?> Save as draft</button>
      <?php endif; ?>
      <a class="btn btn-quiet" href="<?= e(url('tickets/mine.php')) ?>">Cancel</a>
    </p>
  </div>

  <?php /* Review screen ("Your request"): app.js fills it from the form after "Proceed" and shows it instead of
           the form. It is part of the same form, so "Send ticket" sends everything, attachments included. */ ?>
  <section class="request-review" data-request-review hidden tabindex="-1" aria-labelledby="review-h">
    <header class="review-head">
      <div>
        <h2 id="review-h">Your request</h2>
        <p class="hint">Check everything below. Nothing is sent until you press <strong>Send ticket</strong>.</p>
      </div>
      <button type="button" class="btn btn-quiet btn-sm" data-review-edit><?= icon('file-pen', 14) ?> Edit details</button>
    </header>
    <div class="review-hero">
      <span class="team-icon" data-rv-icon aria-hidden="true"></span>
      <div class="review-hero-text">
        <p class="review-team" data-rv="team"></p>
        <h3 class="review-subject" data-rv="subject"></h3>
        <p class="review-badges"><span data-rv-badge="approval"></span><span data-rv-badge="priority"></span></p>
      </div>
    </div>
    <dl class="review-grid">
      <div data-rv-row="type"><dt>Request type</dt><dd data-rv="type"></dd></div>
      <div><dt>Category</dt><dd data-rv="category"></dd></div>
      <div data-rv-row="department"><dt>Your department</dt><dd data-rv="department"></dd></div>
      <div data-rv-row="location"><dt>Location</dt><dd data-rv="location"></dd></div>
      <?php if ($pm): foreach (PROCESS_FIELDS as $pk => [$pLabel]): ?>
        <div data-rv-row="<?= e($pk) ?>" hidden><dt><?= e($pLabel) ?></dt><dd data-rv="<?= e($pk) ?>"></dd></div>
      <?php endforeach; endif; ?>
      <div data-rv-row="impact"><dt>People affected</dt><dd data-rv="impact"></dd></div>
      <div data-rv-row="urgency"><dt>Effect on your work</dt><dd data-rv="urgency"></dd></div>
    </dl>
    <div class="review-block"><h4>Description</h4><p class="review-text" data-rv="description"></p></div>
    <div class="review-block" data-rv-row="justification"><h4>Business justification</h4><p class="review-text" data-rv="justification"></p></div>
    <div class="review-block"><h4>Attachments</h4><ul class="review-files" data-rv-files></ul></div>
    <div class="notice notice-info review-route" data-rv="route"></div>
    <p class="form-actions review-actions">
      <button type="submit" class="btn btn-send" data-busy-label="Sending…"><?= icon('arrow-right', 16) ?><span>Send ticket</span></button>
      <a class="btn btn-quiet" href="<?= e(url('tickets/mine.php')) ?>">Cancel</a>
    </p>
  </section>
  <?php if ($draftsOn): /* before the details step is shown: save what is chosen so far */ ?>
    <p class="form-actions early-draft">
      <button type="submit" name="save_draft" value="1" class="btn btn-quiet" formnovalidate><?= icon('file-pen', 15) ?> Save as draft</button>
      <span class="hint">Keep your choices and finish later.</span>
    </p>
  <?php endif; ?>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
