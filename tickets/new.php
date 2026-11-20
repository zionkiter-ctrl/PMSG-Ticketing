<?php
// Raise a new ticket (every signed-in role).
require __DIR__ . '/../includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/../includes/ticket_ui.php';

$form = ['subject' => '', 'category_id' => 0, 'department_id' => 0, 'priority' => 'medium', 'description' => ''];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_was_too_large()) {
        $error = 'Your attachments are too large to send together. Attach fewer or smaller files and try again.';
    } else {
        csrf_check();
        $form = [
            'subject'       => clean_line((string) ($_POST['subject'] ?? '')),
            'category_id'   => (int) ($_POST['category_id'] ?? 0),
            'department_id' => (int) ($_POST['department_id'] ?? 0),
            'priority'      => (string) ($_POST['priority'] ?? ''),
            'description'   => clean_text((string) ($_POST['description'] ?? '')),
        ];
        $files = uploaded_files('attachments');
        $error = new_ticket_problem($form) ?? '';
        if ($error === '') {
            [$valid, $fileError] = validate_uploads($files);
            $error = (string) $fileError;
        }
        if ($error === '') {
            $ref = create_ticket($me, $form, $valid);
            flash_set('ok', "Ticket {$ref} was sent to IT support. You can follow it and reply here.");
            redirect('tickets/view.php?ref=' . rawurlencode($ref));
        }
        if ($files) {
            $error .= ' For your security, choose your attachments again.';
        }
    }
}

$categories = category_groups();
$departments = active_departments();

$page_title = 'New ticket';
$nav = 'new';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>New ticket</h1>
    <p class="sub">Tell IT support what is wrong. The more detail you give, the faster we can fix it.</p>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('tickets/new.php')) ?>" enctype="multipart/form-data" class="panel form-narrow" data-busy-form>
  <?= csrf_field() ?>

  <label for="subject">Subject</label>
  <input id="subject" name="subject" type="text" maxlength="<?= SUBJECT_MAX ?>" required
         value="<?= e($form['subject']) ?>" placeholder="e.g. Printer on 2nd floor is jammed" aria-describedby="subject-hint">
  <p class="hint" id="subject-hint">One line that sums up the problem.</p>

  <div class="grid-2">
    <div>
      <label for="category_id">Category</label>
      <select id="category_id" name="category_id" required>
        <option value="">Choose a category…</option>
        <?= category_options($categories, $form['category_id']) ?>
      </select>
    </div>
    <div>
      <label for="department_id">Your department <span class="muted">(optional)</span></label>
      <select id="department_id" name="department_id">
        <option value="0">Not specified</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= (int) $d['id'] ?>" <?= (int) $d['id'] === $form['department_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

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
  <p class="hint" id="description-hint">What happened, when it started, what you already tried, and any error message.</p>

  <?= file_field() ?>

  <p class="form-actions">
    <button type="submit" class="btn" data-busy-label="Sending…">Send ticket</button>
    <a class="btn btn-quiet" href="<?= e(url('tickets/mine.php')) ?>">Cancel</a>
  </p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
