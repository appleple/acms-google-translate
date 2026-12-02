<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\Engine;
use Acms\Plugins\GoogleTranslate\Tests\Support\ForgetsConfigCache;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\Services\Facades\Common;
use Acms\Services\Facades\Database as DB;
use Acms\Services\Unit\UnitCollection;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use Field;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

/**
 * Engine のうち、カテゴリーの対応づけ・複製と、エントリーのレスポンス組み立て。
 */
final class EngineCategoryTest extends DatabaseTestCase
{
    use ForgetsConfigCache;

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

    /**
     * @return array<string, mixed>|null
     */
    private function category(int $categoryId): ?array
    {
        $sql = SQL::newSelect('category');
        $sql->addWhereOpr('category_id', $categoryId);
        $row = DB::query($sql->get(dsn()), 'row');
        return is_array($row) && $row !== [] ? $row : null;
    }

    #[Test]
    #[TestDox('カテゴリーのフィールドで対応先のコードを指定していれば、そのコードのカテゴリーを返す')]
    public function usesExceptionCodeFromCategoryField(): void
    {
        $baseCategoryId = CategorySeeder::seed($this->baseBlogId, ['category_code' => 'news']);
        $translatedCategoryId = CategorySeeder::seed($this->translatedBlogId, ['category_code' => 'information']);
        $field = new Field();
        $field->add('google_translate_relation_category_en_code', 'information');
        Common::saveField('cid', $baseCategoryId, $field);

        $found = (new Engine())->checkCategory($baseCategoryId, $this->translatedBlogId);

        $this->assertSame($translatedCategoryId, (int)$found);
    }

    #[Test]
    #[TestDox('全体で共有するカテゴリーは、翻訳先ブログが所属ブログの配下なら、そのまま使う')]
    public function usesGlobalCategoryOfAncestorBlog(): void
    {
        $parentBlogId = BlogSeeder::seed(['blog_name' => 'parent', 'blog_left' => 1, 'blog_right' => 10]);
        $childBlogId = BlogSeeder::seed(['blog_name' => 'child', 'blog_left' => 2, 'blog_right' => 3]);
        PluginSeeder::relatedBlog($parentBlogId, $childBlogId, 'English', 'en');
        $globalCategoryId = CategorySeeder::seed($parentBlogId, [
            'category_code' => 'shared',
            'category_scope' => 'global',
        ]);

        $found = (new Engine())->checkCategory($globalCategoryId, $childBlogId);

        $this->assertSame($globalCategoryId, (int)$found);
    }

    #[Test]
    #[TestDox('対応するカテゴリーが無く、作成する設定でもなければ false を返す')]
    public function returnsFalseWhenNoCategoryAndNoCreation(): void
    {
        $baseCategoryId = CategorySeeder::seed($this->baseBlogId, ['category_code' => 'only-base']);

        $this->assertFalse((new Engine())->checkCategory($baseCategoryId, $this->translatedBlogId));
    }

    #[Test]
    #[TestDox('「作成する」設定なら、親カテゴリーごと翻訳先ブログに複製する')]
    public function copiesCategoryTreeWhenConfigured(): void
    {
        $this->seedConfig(BID, 'google_translate_create_category', 'create');
        $parentCategoryId = CategorySeeder::seed($this->baseBlogId, [
            'category_code' => 'parent',
            'category_name' => '親',
            'category_left' => 1,
            'category_right' => 4,
        ]);
        $childCategoryId = CategorySeeder::seed($this->baseBlogId, [
            'category_code' => 'child',
            'category_name' => '子',
            'category_parent' => $parentCategoryId,
            'category_left' => 2,
            'category_right' => 3,
        ]);

        $createdId = (new Engine())->checkCategory($childCategoryId, $this->translatedBlogId);

        $created = $this->category((int)$createdId);
        $this->assertNotNull($created);
        $this->assertSame('child', $created['category_code']);
        $this->assertSame($this->translatedBlogId, (int)$created['category_blog_id']);
        $parent = $this->category((int)$created['category_parent']);
        $this->assertNotNull($parent);
        $this->assertSame('parent', $parent['category_code']);
        $this->assertSame($this->translatedBlogId, (int)$parent['category_blog_id']);
        // 入れ子集合: 親が子を内側に含む
        $this->assertLessThan((int)$created['category_left'], (int)$parent['category_left']);
        $this->assertGreaterThan((int)$created['category_right'], (int)$parent['category_right']);
    }

    #[Test]
    #[TestDox('複製済みのカテゴリーは、二重には作らない')]
    public function doesNotDuplicateCopiedCategory(): void
    {
        $this->seedConfig(BID, 'google_translate_create_category', 'create');
        $baseCategoryId = CategorySeeder::seed($this->baseBlogId, ['category_code' => 'once']);
        $engine = new Engine();

        $first = $engine->checkCategory($baseCategoryId, $this->translatedBlogId);
        $second = $engine->checkCategory($baseCategoryId, $this->translatedBlogId);

        $this->assertSame((int)$first, (int)$second);
    }

    #[Test]
    #[TestDox('エントリーのレスポンスには、対象のフィールドとユニットだけを含める')]
    public function buildsEntryDataWithTargetFields(): void
    {
        $baseEntryId = EntrySeeder::seed($this->baseBlogId, $this->userId, null);
        $translatedEntryId = EntrySeeder::seed($this->translatedBlogId, $this->userId, null, ['entry_title' => 'タイトル']);
        PluginSeeder::relatedEntry($baseEntryId, $translatedEntryId, $this->translatedBlogId);
        $field = new Field();
        $field->add('caption', 'キャプション');
        $field->add('ignored', '対象外');
        $field->add('empty', '');
        Common::saveField('eid', $translatedEntryId, $field);
        $engine = new Engine();
        $entry = $engine->getEntryData($translatedEntryId);

        $item = $engine->buildEntryData($entry, ['caption', 'empty']);

        $this->assertSame($translatedEntryId, $item['id']);
        $this->assertSame('タイトル', $item['title']);
        $this->assertSame('en', $item['langCode']);
        $this->assertSame([['key' => 'caption', 'value' => ['キャプション']]], $item['fields']);
        $this->assertInstanceOf(UnitCollection::class, $item['units']);
    }

    #[Test]
    #[TestDox('翻訳対象のフィールド名は、翻訳先エントリーなら日本語ブログの設定から引く')]
    public function readsTranslationFieldNamesFromBaseBlog(): void
    {
        $this->seedConfig($this->baseBlogId, 'translationFieldName', 'caption');
        $this->seedConfig($this->baseBlogId, 'translationFieldName', 'note', ['config_sort' => 2]);
        $baseEntryId = EntrySeeder::seed($this->baseBlogId, $this->userId, null);
        $translatedEntryId = EntrySeeder::seed($this->translatedBlogId, $this->userId, null);
        PluginSeeder::relatedEntry($baseEntryId, $translatedEntryId, $this->translatedBlogId);
        $engine = new Engine();

        $this->assertSame(['caption', 'note'], $engine->getTranslationFieldFromEid($translatedEntryId));
        $this->assertSame(['caption', 'note'], $engine->getTranslationFieldFromEid($baseEntryId));
    }

    /**
     * 翻訳先ブログに、兄弟のカテゴリー A（左 1・右 2）と B（左 3・右 4）を作る。
     *
     * @return array{int, int} [A の ID, B の ID]
     */
    private function siblingCategories(): array
    {
        $a = CategorySeeder::seed($this->translatedBlogId, [
            'category_code' => 'a', 'category_sort' => 1, 'category_left' => 1, 'category_right' => 2,
        ]);
        $b = CategorySeeder::seed($this->translatedBlogId, [
            'category_code' => 'b', 'category_sort' => 2, 'category_left' => 3, 'category_right' => 4,
        ]);
        return [$a, $b];
    }

    private function mover(): object
    {
        return new class extends Engine {
            public function move(int $categoryId, int $parentId, int $blogId): mixed
            {
                return $this->changeParentCategory($categoryId, $parentId, $blogId);
            }
        };
    }

    #[Test]
    #[TestDox('カテゴリーを後ろの兄弟の子へ移すと、入れ子集合の左右値と親が更新される')]
    public function movesCategoryUnderEarlierSibling(): void
    {
        [$a, $b] = $this->siblingCategories();

        $this->mover()->move($b, $a, $this->translatedBlogId);

        $parent = $this->category($a);
        $child = $this->category($b);
        $this->assertSame([1, 4], [(int)$parent['category_left'], (int)$parent['category_right']]);
        $this->assertSame([2, 3], [(int)$child['category_left'], (int)$child['category_right']]);
        $this->assertSame($a, (int)$child['category_parent']);
    }

    #[Test]
    #[TestDox('カテゴリーを前の兄弟の下へ入れ子にしても、入れ子集合が崩れない')]
    public function movesCategoryUnderLaterSibling(): void
    {
        [$a, $b] = $this->siblingCategories();

        $this->mover()->move($a, $b, $this->translatedBlogId);

        $parent = $this->category($b);
        $child = $this->category($a);
        $this->assertSame([1, 4], [(int)$parent['category_left'], (int)$parent['category_right']]);
        $this->assertSame([2, 3], [(int)$child['category_left'], (int)$child['category_right']]);
        $this->assertSame($b, (int)$child['category_parent']);
    }

    #[Test]
    #[TestDox('親を 0 にすると、カテゴリーを最上位の末尾へ移す')]
    public function movesCategoryToTopLevel(): void
    {
        [$a, $b] = $this->siblingCategories();
        $mover = $this->mover();
        $mover->move($b, $a, $this->translatedBlogId);

        $mover->move($b, 0, $this->translatedBlogId);

        $child = $this->category($b);
        $this->assertSame(0, (int)$child['category_parent']);
        $this->assertGreaterThan((int)$this->category($a)['category_right'], (int)$child['category_left']);
    }

    #[Test]
    #[TestDox('移せない指定（ID なし・自分自身・別ブログ・同じ親・子孫の下）では、何も変えない')]
    public function ignoresInvalidMoves(): void
    {
        [$a, $b] = $this->siblingCategories();
        $mover = $this->mover();

        $this->assertFalse($mover->move(0, $a, $this->translatedBlogId));
        $this->assertFalse($mover->move($a, $a, $this->translatedBlogId));
        $this->assertFalse($mover->move($a, $b, $this->baseBlogId));
        $this->assertFalse($mover->move($a, 0, $this->translatedBlogId));

        $mover->move($b, $a, $this->translatedBlogId);
        // A の子孫 B の下へ A は移せない
        $this->assertFalse($mover->move($a, $b, $this->translatedBlogId));
        $unchanged = $this->category($a);
        $this->assertSame([1, 4], [(int)$unchanged['category_left'], (int)$unchanged['category_right']]);
    }
}
