<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Knowledge base and asset inventory (migration 014): search suggestions, article and asset rules.
final class KnowledgeAssetsTest extends TestCase
{
    // The test database copies the tables empty; once 014 has run on the real database it is not run again here,
    // so the twelve starting articles are added from the migration's own seed statement.
    public static function setUpBeforeClass(): void
    {
        $sql = (string) file_get_contents(__DIR__ . '/../database/migrations/014_knowledge_assets.sql');
        if (preg_match('/INSERT INTO kb_articles .*?WHERE NOT EXISTS \(SELECT 1 FROM kb_articles\);/s', $sql, $m)) {
            db()->exec($m[0]);
        }
    }

    public function testTheBuiltInAnswersBecameArticles(): void
    {
        $this->assertTrue(kb_ready());
        $titles = array_column(kb_articles(), 'title');
        $this->assertGreaterThanOrEqual(12, count($titles));
        $this->assertContains('How do I change my password?', $titles);
    }

    public function testSuggestionsMatchWhatIsTyped(): void
    {
        $found = array_column(kb_suggest('forgot my password'), 'title');
        $this->assertContains('How do I change my password?', $found);
        $this->assertLessThanOrEqual(3, count(kb_suggest('ticket team password approval screenshot draft')));
        $this->assertSame([], kb_suggest('ab'), 'words shorter than 3 letters are ignored');
        $this->assertSame([], kb_suggest('+-*"()<>~@'), 'search operators are never passed on');
    }

    public function testHiddenArticlesAreNotSuggested(): void
    {
        db()->exec("INSERT INTO kb_articles (topic, title, body, is_published) VALUES
                    ('howto', 'Configure the zyxelrouter', 'Steps for the zyxelrouter in the server room only.', 0)");
        $this->assertSame([], kb_suggest('zyxelrouter'));
        db()->exec("UPDATE kb_articles SET is_published = 1 WHERE title = 'Configure the zyxelrouter'");
        $this->assertCount(1, kb_suggest('zyxelrouter'));
    }

    public function testArticleRules(): void
    {
        [, $err] = kb_validate(['title' => 'Wifi', 'topic' => 'nowhere', 'body' => 'too short']);
        $this->assertArrayHasKey('title', $err);
        $this->assertArrayHasKey('topic', $err);
        $this->assertArrayHasKey('body', $err);
        [$v, $err] = kb_validate(['title' => 'How do I connect to the Wi-Fi?', 'topic' => 'howto',
                                  'body' => "1. Open Wi-Fi settings.\n2. Choose DCI-Staff.", 'is_published' => '1']);
        $this->assertSame([], $err);
        $this->assertSame(1, $v['is_published']);
    }

    public function testAssetRules(): void
    {
        [$v, $err] = asset_validate(['asset_tag' => ' dci-lap-0457 ', 'asset_type' => 'laptop', 'name' => 'Dell Latitude 5440',
                                     'status' => 'in_stock'], 0);
        $this->assertSame([], $err);
        $this->assertSame('DCI-LAP-0457', $v['asset_tag'], 'tags are kept in capitals');

        [, $err] = asset_validate(['asset_tag' => 'bad tag!', 'asset_type' => 'toaster', 'name' => 'X', 'status' => 'lost'], 0);
        foreach (['asset_tag', 'asset_type', 'name', 'status'] as $k) {
            $this->assertArrayHasKey($k, $err, $k);
        }
        [, $err] = asset_validate(['asset_tag' => 'DCI-LAP-1', 'asset_type' => 'laptop', 'name' => 'Dell', 'status' => 'in_use'], 0);
        $this->assertArrayHasKey('assigned_to', $err, '"In use" needs a person');
        [, $err] = asset_validate(['asset_tag' => 'DCI-LAP-2', 'asset_type' => 'laptop', 'name' => 'Dell', 'status' => 'in_stock',
                                   'purchase_date' => '2026-05-01', 'warranty_until' => '2025-05-01'], 0);
        $this->assertArrayHasKey('warranty_until', $err);
    }

    public function testAssetTagsAreUnique(): void
    {
        db()->exec("INSERT INTO assets (asset_tag, asset_type, name, status) VALUES ('DCI-PRN-0001', 'printer', 'HP LaserJet', 'in_use')");
        $id = (int) db()->lastInsertId();
        [, $err] = asset_validate(['asset_tag' => 'dci-prn-0001', 'asset_type' => 'printer', 'name' => 'Another', 'status' => 'in_stock'], 0);
        $this->assertArrayHasKey('asset_tag', $err, 'another asset with the same tag');
        [, $err] = asset_validate(['asset_tag' => 'DCI-PRN-0001', 'asset_type' => 'printer', 'name' => 'HP LaserJet', 'status' => 'in_stock'], $id);
        $this->assertArrayNotHasKey('asset_tag', $err, 'the asset keeps its own tag');
        $this->assertSame('DCI-PRN-0001 · HP LaserJet', asset_label(asset_find_by_tag('dci-prn-0001')));
    }
}
