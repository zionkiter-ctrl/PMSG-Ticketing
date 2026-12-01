<?php
declare(strict_types=1);

// Knowledge base (migration 014, 2026-12-01): articles the IT Manager/Admin and support staff with "Knowledge base:
// Manage" write on admin/knowledge.php. Published articles are on Help (help.php) and are suggested on Create New
// Ticket while the subject is typed (kb_suggest.php). Until 014 has run, Help shows its built-in answers.
// Plain functions, no HTML.

const KB_MIGRATION = '014_knowledge_assets';
// Topics, in the order Help shows them: key => [title, icon].
const KB_TOPICS = [
    'raising'   => ['Raising a ticket', 'file-plus'],
    'following' => ['Following your ticket', 'activity'],
    'howto'     => ['How-to guides', 'book-open'],
    'known'     => ['Known problems and fixes', 'alert-triangle'],
    'account'   => ['Your account and privacy', 'user'],
];
const KB_TITLE_MAX = 150;
const KB_BODY_MAX = 10000;
const KB_KEYWORDS_MAX = 255;
// Everyday words that say nothing about the problem, so they never decide which article is suggested.
const KB_IGNORE_WORDS = ['the', 'and', 'for', 'not', 'are', 'was', 'with', 'can', 'cannot', 'cant', 'does', 'doesn', 'don',
    'dont', 'won', 'wont', 'isn', 'has', 'have', 'had', 'our', 'you', 'your', 'this', 'that', 'from', 'but', 'all', 'any',
    'how', 'what', 'why', 'when', 'where', 'who', 'please', 'help', 'need', 'needs', 'want', 'get', 'got', 'its', 'too',
    'issue', 'problem', 'working', 'work', 'works', 'again', 'still', 'there', 'some', 'just', 'now', 'today', 'since',
    'morning', 'yesterday', 'always', 'keeps', 'keep', 'very', 'really', 'also'];

// True once migration 014 (knowledge base and assets) has run.
function kb_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute([KB_MIGRATION]);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

// Articles in Help order. $all: also the unpublished ones (management page).
function kb_articles(bool $all = false): array
{
    $order = implode(',', array_map(fn($k) => db()->quote($k), array_keys(KB_TOPICS)));
    return db()->query('SELECT a.*, u.full_name AS updated_name FROM kb_articles a LEFT JOIN users u ON u.id = a.updated_by'
        . ($all ? '' : ' WHERE a.is_published = 1')
        . " ORDER BY FIELD(a.topic, {$order}), a.sort_order, a.title")->fetchAll();
}

function kb_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM kb_articles WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Checks the posted article. Returns [values, field => message].
function kb_validate(array $in): array
{
    $v = [
        'title'        => clean_line((string) ($in['title'] ?? '')),
        'topic'        => (string) ($in['topic'] ?? ''),
        'body'         => clean_text((string) ($in['body'] ?? '')),
        'keywords'     => clean_line((string) ($in['keywords'] ?? '')),
        'is_published' => !empty($in['is_published']) ? 1 : 0,
    ];
    $err = [];
    if (mb_strlen($v['title']) < 5 || mb_strlen($v['title']) > KB_TITLE_MAX) {
        $err['title'] = 'Give the article a title of 5 to ' . KB_TITLE_MAX . ' characters, e.g. "How to connect to the office Wi-Fi".';
    }
    if (!isset(KB_TOPICS[$v['topic']])) {
        $err['topic'] = 'Choose a topic.';
    }
    if (mb_strlen($v['body']) < 20 || mb_strlen($v['body']) > KB_BODY_MAX) {
        $err['body'] = 'Write the answer: 20 to ' . KB_BODY_MAX . ' characters. Short steps work best.';
    }
    if (mb_strlen($v['keywords']) > KB_KEYWORDS_MAX) {
        $err['keywords'] = 'Keywords: ' . KB_KEYWORDS_MAX . ' characters at most.';
    }
    return [$v, $err];
}

// Adds ($id = 0) or changes an article. Returns its id. Recorded in the audit log.
function kb_save(array $actor, int $id, array $v): int
{
    $by = (int) $actor['id'];
    if ($id > 0) {
        db()->prepare('UPDATE kb_articles SET topic = ?, title = ?, body = ?, keywords = ?, is_published = ?, updated_by = ? WHERE id = ?')
            ->execute([$v['topic'], $v['title'], $v['body'], $v['keywords'] ?: null, $v['is_published'], $by, $id]);
        audit('settings_changed', null, mb_substr("Knowledge base article changed: {$v['title']}", 0, 500), $by);
        return $id;
    }
    $sort = (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM kb_articles WHERE topic = ' . db()->quote($v['topic']))->fetchColumn();
    db()->prepare('INSERT INTO kb_articles (topic, title, body, keywords, is_published, sort_order, created_by, updated_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$v['topic'], $v['title'], $v['body'], $v['keywords'] ?: null, $v['is_published'], $sort, $by, $by]);
    audit('settings_changed', null, mb_substr("Knowledge base article added: {$v['title']}", 0, 500), $by);
    return (int) db()->lastInsertId();
}

function kb_set_published(array $actor, int $id, bool $on): ?string
{
    $a = kb_find($id);
    if (!$a) {
        return 'That article no longer exists.';
    }
    db()->prepare('UPDATE kb_articles SET is_published = ?, updated_by = ? WHERE id = ?')->execute([$on ? 1 : 0, (int) $actor['id'], $id]);
    audit('settings_changed', null, mb_substr('Knowledge base article ' . ($on ? 'published' : 'hidden') . ": {$a['title']}", 0, 500), (int) $actor['id']);
    return null;
}

// Up to $limit published articles that match what someone is typing (Create New Ticket), best first.
// Only letters and digits reach the search, so typed text can never change the query's meaning.
function kb_suggest(string $text, int $limit = 3): array
{
    $words = array_values(array_unique(array_filter(
        preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [],
        fn(string $w): bool => mb_strlen($w) >= 3 && !in_array($w, KB_IGNORE_WORDS, true)
    )));
    if (!$words) {
        return [];
    }
    $q = implode(' ', array_map(fn(string $w): string => $w . '*', array_slice($words, 0, 8)));
    $st = db()->prepare('SELECT id, topic, title, body, MATCH(title, keywords, body) AGAINST (? IN BOOLEAN MODE) AS score
                         FROM kb_articles WHERE is_published = 1 AND MATCH(title, keywords, body) AGAINST (? IN BOOLEAN MODE)
                         ORDER BY score DESC, id LIMIT ' . max(1, min(5, $limit)));
    $st->execute([$q, $q]);
    $rows = $st->fetchAll();
    // Only close matches: an article must score at least half as well as the best one.
    $best = $rows ? (float) $rows[0]['score'] : 0.0;
    return array_values(array_filter($rows, fn(array $r): bool => (float) $r['score'] >= $best / 2));
}

// The first part of an article, for a suggestion.
function kb_snippet(string $body, int $max = 140): string
{
    $flat = trim((string) preg_replace('/\s+/u', ' ', $body));
    return mb_strlen($flat) > $max ? rtrim(mb_substr($flat, 0, $max - 1)) . '…' : $flat;
}
