<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration\GET;

use Acms\Plugins\GoogleTranslate\Tests\Support\ExposedEntryList;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

/**
 * EntryList の内部処理と get() の出力。開いているエントリーは、差し替え用のメソッド経由で与える。
 */
final class EntryListTest extends DatabaseTestCase
{
    private const LIST_TEMPLATE = '<!-- BEGIN lang:loop -->[{label}|{status}|{title}]<!-- END lang:loop -->';

    private int $baseBlogId;
    private int $englishBlogId;
    private int $userId;

    protected function setUpDatabase(): void
    {
        $this->baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $this->englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        $this->userId = UserSeeder::seed($this->baseBlogId);
    }

    private function module(?int $openedEntryId = null): ExposedEntryList
    {
        // ACMS_GET のコンストラクターは本体の起動処理を伴うため、通さずに生成する
        $module = (new \ReflectionClass(ExposedEntryList::class))->newInstanceWithoutConstructor();
        $module->openedEntryId = $openedEntryId;
        return $module;
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function statuses(): iterable
    {
        yield 'オリジナル' => ['original', 'オリジナル', 'info'];
        yield '人力翻訳' => ['candidate', '人力翻訳', 'warning'];
        yield '機械翻訳' => ['complete', '機械翻訳', 'success'];
        yield '未知の状態は依頼前' => ['unknown', '依頼前', 'danger'];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function getStatusLabel_状態をラベルと色へ変換する(string $status, string $label, string $code): void
    {
        $this->assertSame(['label' => $label, 'code' => $code], $this->module()->label($status));
    }

    #[Test]
    #[TestDox('翻訳先のエントリーがあれば、結合した行を返す')]
    public function searchLocalizationDataReturnsLinkedEntry(): void
    {
        $baseEntryId = EntrySeeder::seed($this->baseBlogId, $this->userId, null);
        $englishEntryId = EntrySeeder::seed(
            $this->englishBlogId,
            $this->userId,
            null,
            ['entry_title' => 'English entry']
        );
        PluginSeeder::relatedEntry($baseEntryId, $englishEntryId, $this->englishBlogId, 'complete');

        $row = $this->module()->search($baseEntryId, $this->englishBlogId);

        $this->assertIsArray($row);
        $this->assertSame($englishEntryId, (int)$row['entry_id']);
        $this->assertSame('English entry', $row['entry_title']);
        $this->assertSame('complete', $row['status']);
    }

    #[Test]
    #[TestDox('翻訳先のエントリーが削除されていれば、残った対応づけを消して false を返す')]
    public function searchLocalizationDataRemovesStaleRelation(): void
    {
        $baseEntryId = EntrySeeder::seed($this->baseBlogId, $this->userId, null);
        PluginSeeder::relatedEntry($baseEntryId, 987654, $this->englishBlogId);

        $this->assertFalse($this->module()->search($baseEntryId, $this->englishBlogId));

        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('relation_eid', 987654);
        $this->assertEmpty(DB::query($sql->get(dsn()), 'row'));
    }

    #[Test]
    #[TestDox('対応づけが無ければ false を返す')]
    public function searchLocalizationDataReturnsFalseWithoutRelation(): void
    {
        $this->assertFalse($this->module()->search(123456, $this->englishBlogId));
    }

    #[Test]
    #[TestDox('addVars は、テンプレートへ渡す変数を組み立てる')]
    public function addVarsBuildsTemplateVariables(): void
    {
        $categoryId = CategorySeeder::seed($this->englishBlogId, ['category_name' => 'ニュース']);
        $entry = [
            'status' => 'candidate',
            'entry_id' => 10,
            'entry_title' => 'Title',
            'entry_code' => 'title.html',
            'entry_status' => 'open',
            'entry_category_id' => $categoryId,
            'entry_blog_id' => $this->englishBlogId,
        ];

        $vars = $this->module()->vars(['label' => 'English'], $entry);

        $this->assertSame('English', $vars['label']);
        $this->assertSame('Title', $vars['title']);
        $this->assertSame(10, $vars['relation_eid']);
        $this->assertSame('title.html', $vars['code']);
        $this->assertSame('人力翻訳', $vars['status']);
        $this->assertSame('warning', $vars['status_code']);
        $this->assertSame('ニュース', $vars['category_label']);
        $this->assertArrayHasKey('url', $vars);
        $this->assertStringContainsString('entry_editor', (string)$vars['edit_url']);
        $this->assertStringContainsString('category_edit', (string)$vars['category_editUrl']);
    }

    #[Test]
    #[TestDox('ベースブログは、翻訳先として登録されていれば登録元、そうでなければ開いているブログ')]
    public function baseBlogIdFollowsRelation(): void
    {
        $this->assertSame(BID, (int)$this->module()->baseBlogId());

        PluginSeeder::relatedBlog($this->baseBlogId, BID, 'English', 'en');

        $this->assertSame($this->baseBlogId, (int)$this->module()->baseBlogId());
    }

    #[Test]
    #[TestDox('ベースエントリーは、開いているエントリーが翻訳先でなければ開いているエントリー自身')]
    public function baseEntryIdFallsBackToCurrentEntry(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null);

        $this->assertSame($entryId, $this->module($entryId)->baseEntryId());
    }

    private function render(string $template, ?int $openedEntryId): string
    {
        $module = $this->module($openedEntryId);
        $property = new \ReflectionProperty(\ACMS_GET::class, 'tpl');
        $property->setValue($module, $template);
        return $module->get();
    }

    #[Test]
    #[TestDox('get は、日本語と翻訳先の言語ごとに、エントリーの状態を出力する')]
    public function getListsEveryLanguage(): void
    {
        $currentEntryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_title' => '開いているエントリー']);
        $englishEntryId = EntrySeeder::seed(
            $this->englishBlogId,
            $this->userId,
            null,
            ['entry_title' => 'English entry']
        );
        $frenchBlogId = BlogSeeder::seed(['blog_name' => 'fr']);
        PluginSeeder::relatedBlog(BID, $this->englishBlogId, 'English', 'en');
        PluginSeeder::relatedBlog(BID, $frenchBlogId, 'Français', 'fr');
        PluginSeeder::relatedEntry($currentEntryId, $englishEntryId, $this->englishBlogId, 'complete');

        $html = $this->render(self::LIST_TEMPLATE, $currentEntryId);

        $this->assertStringContainsString('[日本語|オリジナル|開いているエントリー]', $html);
        $this->assertStringContainsString('[English|機械翻訳|English entry]', $html);
        $this->assertStringContainsString('[Français|未作成|]', $html);
    }

    #[Test]
    #[TestDox('翻訳先のエントリーを開いているときも、日本語（ベース）側を含めて出力する')]
    public function getListsFromTranslatedEntry(): void
    {
        $baseEntryId = EntrySeeder::seed($this->baseBlogId, $this->userId, null, ['entry_title' => 'ベース記事']);
        $currentEntryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_title' => '開いているエントリー']);
        PluginSeeder::relatedBlog($this->baseBlogId, BID, 'English', 'en');
        PluginSeeder::relatedEntry($baseEntryId, $currentEntryId, BID, 'candidate');

        $html = $this->render(self::LIST_TEMPLATE, $currentEntryId);

        $this->assertStringContainsString('[日本語|', $html);
        $this->assertStringContainsString('[English|人力翻訳|開いているエントリー]', $html);
    }

    #[Test]
    #[TestDox('get は、エントリーを開いていないとき何も出力しない')]
    public function getReturnsNothingWithoutOpenedEntry(): void
    {
        $this->assertSame('', $this->render('<!-- BEGIN lang:loop -->x<!-- END lang:loop -->', null));
    }
}
