<?php
// Knowledge base (migration 014; IT Manager/Admin, or a role given "Knowledge base: Manage" on Roles & permissions):
// write, change, publish and hide the articles shown on Help and suggested on Create New Ticket.
// Add / Edit open in a dialog (?add=1, ?edit=ID also work without JavaScript). Rules: lib/knowledge.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('faq.manage');
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!kb_ready()) {
    not_found();
}

$errors = [];
$old = [];
$dialog = null;   // ['mode' => 'add'|'edit', 'id' => int]
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'save') {
        if ($id > 0 && !kb_find($id)) {
            flash_set('error', 'That article no longer exists.');
            redirect('admin/knowledge.php');
        }
        [$old, $errors] = kb_validate($_POST);
        if (!$errors) {
            $newId = kb_save($me, $id, $old);
            flash_set('ok', ($id > 0 ? 'Article saved.' : 'Article added.')
                . ($old['is_published'] ? ' It is on Help and can be suggested on new tickets.' : ' It is hidden until you publish it.'));
            redirect('admin/knowledge.php#kb-row-' . $newId);
        }
        $dialog = ['mode' => $id > 0 ? 'edit' : 'add', 'id' => $id];
    } elseif ($action === 'publish' || $action === 'hide') {
        $err = kb_set_published($me, $id, $action === 'publish');
        flash_set($err ? 'error' : 'ok', $err ?? ($action === 'publish' ? 'Article published.' : 'Article hidden. It is no longer on Help.'));
        redirect('admin/knowledge.php#kb-row-' . $id);
    } else {
        flash_set('error', 'That action is not available.');
        redirect('admin/knowledge.php');
    }
}

$articles = kb_articles(true);
$byId = array_column($articles, null, 'id');
if ($dialog === null) {
    if (($_GET['add'] ?? '') === '1') {
        $dialog = ['mode' => 'add', 'id' => 0];
    } elseif (isset($byId[(int) ($_GET['edit'] ?? 0)])) {
        $dialog = ['mode' => 'edit', 'id' => (int) $_GET['edit']];
    }
}
$dEdit = $dialog && $dialog['mode'] === 'edit' ? ($byId[$dialog['id']] ?? null) : null;
// What the dialog shows: the typed values after a mistake, else the article, else empty.
$dv = $errors ? $old : ($dEdit ? ['title' => $dEdit['title'], 'topic' => $dEdit['topic'], 'body' => $dEdit['body'],
                                  'keywords' => (string) $dEdit['keywords'], 'is_published' => (int) $dEdit['is_published']]
                               : ['title' => '', 'topic' => 'howto', 'body' => '', 'keywords' => '', 'is_published' => 1]);
$published = count(array_filter($articles, fn($a) => (int) $a['is_published'] === 1));
$topicCounts = array_fill_keys(array_keys(KB_TOPICS), 0);   // articles per topic, for the filter chips
foreach ($articles as $a) {
    $topicCounts[$a['topic']] = ($topicCounts[$a['topic']] ?? 0) + 1;
}
$topicsUsed = count(array_filter($topicCounts));
$self = url('admin/knowledge.php');
$err = static fn(string $k): string => isset($errors[$k])
    ? '<p class="field-error" id="kb-' . e($k) . '-err" role="alert">' . icon('alert-circle', 14) . ' ' . e($errors[$k]) . '</p>' : '';
$bad = static fn(string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="kb-' . e($k) . '-err"' : '';

$page_title = 'Knowledge Base';
$nav = 'knowledge';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Knowledge &amp; assets</p>
    <h1>Knowledge Base</h1>
    <p class="sub">Answers people can find themselves. Published articles are on Help and are suggested on Create New
      Ticket while the subject is typed, so fewer tickets are needed.</p>
  </div>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url_with('admin/knowledge.php', ['add' => 1])) ?>" data-modal-open="kb-dialog" data-modal-mode="add"
       data-modal-fill='{"id":0,"title":"","topic":"howto","body":"","keywords":"","is_published":true}'><?= icon('file-plus', 15) ?> Add article</a>
    <a class="btn btn-hero btn-hero-ghost" href="<?= e(url('help.php')) ?>"><?= icon('eye', 15) ?> View on Help</a>
  </div>
</div>

<div class="stats stats-cols-4 kb-stats">
  <?php foreach ([[count($articles), 'Articles', 'book-open', 'info', 'Written so far'],
                  [$published, 'Published', 'check-circle', 'ok', 'On Help and suggested'],
                  [count($articles) - $published, 'Hidden', 'eye-off', '', 'Only here, not on Help'],
                  [$topicsUsed, 'Topics', 'layers', 'progress', 'of ' . count(KB_TOPICS) . ' have articles']] as [$n, $label, $ic, $tone, $detail]): ?>
    <div class="stat">
      <span class="stat-icon<?= $tone ? ' stat-icon-' . $tone : '' ?>"><?= icon($ic, 18) ?></span>
      <span class="stat-text"><span class="stat-num"><?= (int) $n ?></span><span class="stat-label"><?= e($label) ?></span>
        <span class="stat-detail"><?= e($detail) ?></span></span>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($articles): ?>
<div class="panel kb-toolbar">
  <div class="kb-topic-chips" role="group" aria-label="Show a topic" data-kb-topics>
    <button type="button" class="kb-chip is-active" data-kb-topic="" aria-pressed="true">All <span class="count"><?= count($articles) ?></span></button>
    <?php foreach (KB_TOPICS as $tk => [$tLabel, $tIcon]): if (!$topicCounts[$tk]) continue; ?>
      <button type="button" class="kb-chip" data-kb-topic="<?= e($tk) ?>" aria-pressed="false"><?= icon($tIcon, 14) ?> <?= e($tLabel) ?>
        <span class="count"><?= (int) $topicCounts[$tk] ?></span></button>
    <?php endforeach; ?>
  </div>
  <span class="search-field kb-search"><?= icon('search', 16) ?><label for="kb-find" class="visually-hidden">Find an article</label>
    <input id="kb-find" type="search" placeholder="Find an article…" data-filter="#kb-table tbody tr" autocomplete="off"></span>
</div>
<?php endif; ?>

<?php if (!$articles): ?>
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon('book-open', 26) ?></span>
    <h2>No articles yet</h2>
    <p>Add the answers to the questions people ask most, e.g. "How do I connect to the office Wi-Fi?".</p>
  </div>
<?php else: ?>
<div class="table-wrap">
  <table id="kb-table" class="ticket-table kb-table">
    <thead><tr><th scope="col">Article</th><th scope="col">Topic</th><th scope="col">Status</th><th scope="col">Last changed</th>
      <th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($articles as $a): $aid = (int) $a['id']; $on = (int) $a['is_published'] === 1; ?>
      <tr id="kb-row-<?= $aid ?>" data-topic="<?= e($a['topic']) ?>" data-search="<?= e(mb_strtolower($a['title'] . ' ' . $a['keywords'] . ' ' . $a['body'])) ?>"<?= $on ? '' : ' class="is-off"' ?>>
        <td data-label="Article" class="cell-main"><strong><?= e($a['title']) ?></strong>
          <span class="muted small kb-snippet"><?= e(kb_snippet((string) $a['body'], 110)) ?></span></td>
        <td data-label="Topic" class="cell-inline"><span class="topic-chip topic-<?= e($a['topic']) ?>"><?= icon(KB_TOPICS[$a['topic']][1] ?? 'book-open', 13) ?>
          <?= e(KB_TOPICS[$a['topic']][0] ?? $a['topic']) ?></span></td>
        <td data-label="Status"><?= $on ? '<span class="badge badge-ok">Published</span>' : '<span class="badge badge-off">Hidden</span>' ?></td>
        <td data-label="Last changed" class="small cell-inline"><?= time_tag((string) $a['updated_at']) ?><?= $a['updated_name'] ? ' · ' . e($a['updated_name']) : '' ?></td>
        <td class="cell-full">
          <div class="dept-action-row">
            <a class="btn btn-quiet btn-sm" href="<?= e(url_with('admin/knowledge.php', ['edit' => $aid])) ?>" data-modal-open="kb-dialog" data-modal-mode="edit"
               data-modal-fill="<?= e(json_encode(['id' => $aid, 'title' => $a['title'], 'topic' => $a['topic'], 'body' => $a['body'],
                                                   'keywords' => (string) $a['keywords'], 'is_published' => $on], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('file-pen', 14) ?> Edit<span class="visually-hidden"> <?= e($a['title']) ?></span></a>
            <form method="post" action="<?= e($self) ?>"<?= $on ? ' data-confirm="Hide &quot;' . e($a['title']) . '&quot;? It disappears from Help and from suggestions."' : '' ?>>
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= $aid ?>"><input type="hidden" name="action" value="<?= $on ? 'hide' : 'publish' ?>">
              <button type="submit" class="btn btn-quiet btn-sm"><?= $on ? 'Hide' : 'Publish' ?><span class="visually-hidden"> <?= e($a['title']) ?></span></button>
            </form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<div class="empty panel kb-none" id="no-results" hidden><?= icon('search', 20) ?> No articles match. Try other words or another topic.</div>
<?php endif; ?>

<dialog class="cat-dialog kb-dialog" id="kb-dialog" aria-labelledby="kb-dialog-title" data-modal data-modal-params="add,edit"<?= $dialog ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e($self) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $dEdit ? (int) $dEdit['id'] : 0 ?>">
    <header class="cat-dialog-head">
      <h2 id="kb-dialog-title" data-modal-title="add:Add an article,edit:Edit article"><?= $dEdit ? 'Edit article' : 'Add an article' ?></h2>
      <a class="icon-btn" href="<?= e($self) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <label for="kb-title">Title <span class="muted">(a question or a task)</span></label>
    <input id="kb-title" name="title" type="text" maxlength="<?= KB_TITLE_MAX ?>" required value="<?= e($dv['title']) ?>"
           placeholder="e.g. How do I connect to the office Wi-Fi?"<?= $bad('title') ?>>
    <?= $err('title') ?>
    <label for="kb-topic">Topic</label>
    <select id="kb-topic" name="topic"<?= $bad('topic') ?>>
      <?php foreach (KB_TOPICS as $tk => [$tLabel]): ?>
        <option value="<?= e($tk) ?>"<?= $dv['topic'] === $tk ? ' selected' : '' ?>><?= e($tLabel) ?></option>
      <?php endforeach; ?>
    </select>
    <?= $err('topic') ?>
    <label for="kb-body">Answer</label>
    <textarea id="kb-body" name="body" rows="9" maxlength="<?= KB_BODY_MAX ?>" required aria-describedby="kb-body-hint"
              placeholder="Short steps work best: 1. Open … 2. Choose … 3. …"<?= $bad('body') ?>><?= e($dv['body']) ?></textarea>
    <p class="hint" id="kb-body-hint">Plain text; line breaks are kept. Write for someone who is not technical.</p>
    <?= $err('body') ?>
    <label for="kb-keywords">Extra search words <span class="muted">(optional)</span></label>
    <input id="kb-keywords" name="keywords" type="text" maxlength="<?= KB_KEYWORDS_MAX ?>" value="<?= e($dv['keywords']) ?>"
           placeholder="e.g. wifi wireless internet hotspot"<?= $bad('keywords') ?> aria-describedby="kb-keywords-hint">
    <p class="hint" id="kb-keywords-hint">Words people might type that are not in the title, so the article is suggested.</p>
    <?= $err('keywords') ?>
    <label class="check"><input type="checkbox" name="is_published" value="1"<?= $dv['is_published'] ? ' checked' : '' ?>>
      <span>Published <span class="muted">— shown on Help and suggested on new tickets</span></span></label>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e($self) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Saving…" data-modal-title="add:Add article,edit:Save">
        <?= $dEdit ? 'Save' : 'Add article' ?></button>
    </footer>
  </form>
</dialog>
<?php require __DIR__ . '/../includes/footer.php'; ?>
