<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\Engine;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

final class EngineTest extends DatabaseTestCase
{
    private int $baseBlogId;
    private int $translatedBlogId;
    private int $userId;

    protected function setUpDatabase(): void
    {
        $this->baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $this->translatedBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        $this->userId = UserSeeder::seed($this->baseBlogId);
        PluginSeeder::relatedBlog($this->baseBlogId, $this->translatedBlogId, 'English', 'en');
    }

    #[Test]
    #[TestDox('翻訳先ブログのベースブログ ID を返す')]
    public function returnsBaseBlogIdForTranslatedBlog(): void
    {
        $this->assertSame($this->baseBlogId, (new Engine())->getBaseBlogId($this->translatedBlogId));
    }

    #[Test]
    #[TestDox('関連づけの無いブログは、開いているブログ（BID）を返す')]
    public function fallsBackToCurrentBlog(): void
    {
        $this->assertSame(BID, (new Engine())->getBaseBlogId(999999));
    }

    #[Test]
    #[TestDox('言語コードをブログから引ける')]
    public function findsLangCode(): void
    {
        $engine = new Engine();

        $this->assertSame('en', $engine->getLangCode($this->translatedBlogId));
        $this->assertFalse($engine->getLangCode(999999));
        $this->assertSame('en', $engine->getTargetLangCode($this->baseBlogId, $this->translatedBlogId));
        $this->assertFalse($engine->getTargetLangCode($this->baseBlogId, 999999));
    }

    #[Test]
    #[TestDox('設定画面用に、関連ブログを Field として読み込む')]
    public function loadsConfig(): void
    {
        $config = (new Engine())->loadConfig($this->baseBlogId);

        $this->assertSame([$this->translatedBlogId], $config->getArray('google_translate_relation_bid'));
        $this->assertSame(['English'], $config->getArray('google_translate_lang_label'));
        $this->assertSame(['en'], $config->getArray('google_translate_lang_code'));
    }

    #[Test]
    #[TestDox('翻訳エントリーの状態を返し、存在しなければ例外')]
    public function readsEntryData(): void
    {
        $baseEntryId = EntrySeeder::seed($this->baseBlogId, $this->userId, null);
        $translatedEntryId = EntrySeeder::seed($this->translatedBlogId, $this->userId, null);
        PluginSeeder::relatedEntry($baseEntryId, $translatedEntryId, $this->translatedBlogId, 'complete');
        $engine = new Engine();

        $entry = $engine->getEntryData($translatedEntryId);

        $this->assertSame((string)$baseEntryId, (string)$entry['base_entry_id']);
        $this->assertSame('en', $entry['lang_code']);
        $this->assertSame('complete', $engine->getTranslateStatus($translatedEntryId));

        $this->expectException(\RuntimeException::class);
        $engine->getEntryData(999999);
    }

    #[Test]
    #[TestDox('カテゴリーが無いときは null を返す')]
    public function returnsNullWithoutCategory(): void
    {
        $this->assertNull((new Engine())->checkCategory(0, $this->translatedBlogId));
        $this->assertNull((new Engine())->checkCategory(null, $this->translatedBlogId));
    }

    #[Test]
    #[TestDox('同じコードのカテゴリーが翻訳先ブログにあれば、その ID を返す')]
    public function findsCategoryWithSameCode(): void
    {
        $baseCategoryId = CategorySeeder::seed($this->baseBlogId, ['category_code' => 'news']);
        $translatedCategoryId = CategorySeeder::seed($this->translatedBlogId, ['category_code' => 'news']);

        $found = (new Engine())->checkCategory($baseCategoryId, $this->translatedBlogId);

        $this->assertSame($translatedCategoryId, (int)$found);
    }
}
