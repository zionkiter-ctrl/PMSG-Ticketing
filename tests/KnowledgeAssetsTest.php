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

    private function csv(string $body): string
    {
        $f = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($f, $body);
        return $f;
    }

    public function testCsvImportReadsGoodLines(): void
    {
        db()->exec("INSERT INTO users (full_name, email, password_hash, role) VALUES ('Csv Person', 'csv.person@test.local', 'x', 'employee')");
        $file = $this->csv("\u{FEFF}tag,type,model,serial,state,user_email,department,location,purchase_date,warranty_until,notes\r\n"
            . "csv-lap-1,Laptop,Dell Latitude 5440,SN1,In use,CSV.PERSON@test.local,,3F,2025-01-10,2028-01-09,\r\n"
            . "CSV-PRN-1,printer,HP LaserJet,,in_stock,,,,,,spare\r\n");
        [$rows, $errors] = asset_csv_read($file);
        $this->assertSame([], $errors);
        $this->assertCount(2, $rows);
        $this->assertSame('CSV-LAP-1', $rows[0]['asset_tag']);
        $this->assertSame('in_use', $rows[0]['status'], 'labels like "In use" are understood');
        $this->assertSame(2, asset_import(['id' => 0], $rows));
        $this->assertNotNull(asset_find_by_tag('CSV-PRN-1'));
    }

    public function testCsvImportListsEveryMistake(): void
    {
        $file = $this->csv("tag;type;model;state;user_email\n"   // semicolons, as some regional Excel settings save
            . "BAD TAG!;laptop;Dell;in_stock;\n"
            . "CSV-X-1;toaster;Dell;in_stock;\n"
            . "CSV-X-2;laptop;Dell;in_use;\n"
            . "CSV-X-3;laptop;Dell;in_stock;\n"
            . "CSV-X-3;laptop;Dell;in_stock;nobody@test.local\n");
        [$rows, $errors] = asset_csv_read($file);
        $this->assertCount(4, $errors, implode("\n", $errors));
        $this->assertStringStartsWith('Line 2', $errors[0]);
        $this->assertStringContainsString('toaster', $errors[1]);
        $this->assertStringContainsString('user_email', $errors[2]);
        $this->assertStringContainsString('also on line 5', $errors[3]);
        $this->assertStringContainsString('nobody@test.local', $errors[3]);

        [, $errors] = asset_csv_read($this->csv("name,serial\nX,1\n"));
        $this->assertStringContainsString('heading line needs', $errors[0]);
    }
}
