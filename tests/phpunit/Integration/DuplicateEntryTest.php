<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\DuplicateEntry;
use Acms\Plugins\GoogleTranslate\Tests\Support\DuplicateEntryAsUser;
use Acms\Plugins\GoogleTranslate\ServiceProvider;
use Acms\Plugins\GoogleTranslate\Tests\Support\ForgetsConfigCache;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\Services\Facades\Common;
use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\GeoSeeder;
use Acms\TestingFramework\Seeder\TagSeeder;
use Acms\TestingFramework\Seeder\UnitSeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use Field;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

final class DuplicateEntryTest extends DatabaseTestCase
{
    use ForgetsConfigCache;

    private int $englishBlogId;
    private int $userId;

    protected function setUpDatabase(): void
    {
        DB::setThrowException(true);
        (new ServiceProvider())->init();
        $this->englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        $this->userId = UserSeeder::seed(BID);
        PluginSeeder::relatedBlog(BID, $this->englishBlogId, 'English', 'en');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function entry(int $entryId): ?array
    {
        $sql = SQL::newSelect('entry');
        $sql->addWhereOpr('entry_id', $entryId);
        $row = DB::query($sql->get(dsn()), 'row');
        return is_array($row) && $row !== [] ? $row : null;
    }

    private function newEntryId(): int
    {
        return (int)DB::singleton(dsn())->query(SQL::nextval('entry_id', dsn()), 'seq');
    }

    #[Test]
    #[TestDox('dupe は、エントリーを翻訳先ブログへ非公開で複製し、フィールドも引き継ぐ')]
    public function dupesEntryToTranslatedBlog(): void
    {
        $categoryId = CategorySeeder::seed(BID, ['category_code' => 'news']);
        $entryId = EntrySeeder::seed(
            BID,
            $this->userId,
            $categoryId,
            ['entry_title' => '原文', 'entry_status' => 'open']
        );
        $field = new Field();
        $field->add('caption', 'キャプション');
        Common::saveField('eid', $entryId, $field);
        $newEntryId = $this->newEntryId();

        $this->duplicate()->dupe($entryId, $newEntryId, $this->englishBlogId);

        $copy = $this->entry($newEntryId);
        $this->assertNotNull($copy);
        $this->assertSame($this->englishBlogId, (int)$copy['entry_blog_id']);
        $this->assertSame('close', $copy['entry_status']);
        $this->assertStringStartsWith('原文', $copy['entry_title']);
        $this->assertSame($entryId, (int)$this->entry($entryId)['entry_id']);
        $copiedField = loadEntryField($newEntryId);
        $this->assertSame('キャプション', $copiedField->get('caption'));
    }

    #[Test]
    #[TestDox('dupe は、関連エントリー・位置情報も複製する')]
    public function dupesRelationsAndGeo(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null);
        $relatedEntryId = EntrySeeder::seed(BID, $this->userId, null);
        \Acms\TestingFramework\Seeder\RelationshipSeeder::seed($entryId, $relatedEntryId);
        $newEntryId = $this->newEntryId();

        $this->duplicate()->dupe($entryId, $newEntryId, $this->englishBlogId);

        $sql = SQL::newSelect('relationship');
        $sql->addWhereOpr('relation_id', $newEntryId);
        $rows = DB::query($sql->get(dsn()), 'all');
        $this->assertCount(1, $rows);
        $this->assertSame($relatedEntryId, (int)$rows[0]['relation_eid']);
    }

    #[Test]
    #[TestDox('dupe は、タグ・ユニット・位置情報も翻訳先ブログへ複製する')]
    public function dupesTagsUnitsAndGeo(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null);
        TagSeeder::seedMany($entryId, BID, ['tag-a', 'tag-b']);
        UnitSeeder::seedText($entryId, BID, ['column_field_1' => '本文', 'column_field_2' => 'p']);
        GeoSeeder::seed(BID, ['geo_eid' => $entryId]);
        $newEntryId = $this->newEntryId();

        $this->duplicate()->dupe($entryId, $newEntryId, $this->englishBlogId);

        $tagSql = SQL::newSelect('tag');
        $tagSql->addWhereOpr('tag_entry_id', $newEntryId);
        $tags = DB::query($tagSql->get(dsn()), 'all');
        $this->assertSame(['tag-a', 'tag-b'], array_column($tags, 'tag_name'));
        $this->assertSame($this->englishBlogId, (int)$tags[0]['tag_blog_id']);

        $unitSql = SQL::newSelect('column');
        $unitSql->addWhereOpr('column_entry_id', $newEntryId);
        $units = DB::query($unitSql->get(dsn()), 'all');
        $this->assertCount(1, $units);
        $this->assertSame('本文', $units[0]['column_field_1']);
        $this->assertSame($this->englishBlogId, (int)$units[0]['column_blog_id']);

        $geoSql = SQL::newSelect('geo');
        $geoSql->addWhereOpr('geo_eid', $newEntryId);
        $geo = DB::query($geoSql->get(dsn()), 'row');
        $this->assertSame($this->englishBlogId, (int)$geo['geo_blog_id']);
    }

    #[Test]
    #[TestDox('複製先のブログを指定しなければ、同じブログへ複製する')]
    public function dupesIntoSameBlogWithoutTarget(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null);
        $newEntryId = $this->newEntryId();

        $this->duplicate()->dupe($entryId, $newEntryId, 0);

        $this->assertSame(BID, (int)$this->entry($newEntryId)['entry_blog_id']);
    }

    #[Test]
    #[TestDox('approvalDupe は、承認前のエントリーとして複製する')]
    public function approvalDupesAsPreApproval(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_title' => '承認']);
        $newEntryId = $this->newEntryId();

        $this->duplicate()->approvalDupe($entryId, $newEntryId, $this->englishBlogId);

        $copy = $this->entry($newEntryId);
        $this->assertNotNull($copy);
        $this->assertSame('pre_approval', $copy['entry_approval']);
        $this->assertSame('close', $copy['entry_status']);
    }

    #[Test]
    #[TestDox('approvalDupe は、表示順を複製先ブログの末尾にする（dupe と同じ）')]
    public function approvalDupeSortsAtEndOfTargetBlog(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_sort' => 3]);
        EntrySeeder::seed($this->englishBlogId, $this->userId, null, ['entry_sort' => 10]);
        $newEntryId = $this->newEntryId();

        $this->duplicate()->approvalDupe($entryId, $newEntryId, $this->englishBlogId);

        $this->assertSame(11, (int)$this->entry($newEntryId)['entry_sort']);
    }

    #[Test]
    #[TestDox('エントリーIDのフィールドは、翻訳先ブログの対応するエントリーIDへ置き換える')]
    public function convertsEntryIdFields(): void
    {
        $this->seedConfig(BID, 'translationEidFieldName', 'related_entry');
        $baseEntryId = EntrySeeder::seed(BID, $this->userId, null);
        $translatedEntryId = EntrySeeder::seed($this->englishBlogId, $this->userId, null);
        PluginSeeder::relatedEntry($baseEntryId, $translatedEntryId, $this->englishBlogId);
        $untranslatedEntryId = EntrySeeder::seed(BID, $this->userId, null);
        $field = new Field();
        $field->add('related_entry', $baseEntryId);
        $field->add('related_entry', $untranslatedEntryId);
        $field->add('other', $baseEntryId);
        $converter = new class extends DuplicateEntry {
            public function convert(Field $field, string $name, int $blogId): void
            {
                $this->conversionId($field, $name, $blogId);
            }
        };

        $converter->convert($field, 'related_entry', $this->englishBlogId);
        $converter->convert($field, 'other', $this->englishBlogId);

        $this->assertSame(
            [(string)$translatedEntryId, (string)$untranslatedEntryId],
            array_map('strval', $field->getArray('related_entry'))
        );
        $this->assertSame([(string)$baseEntryId], array_map('strval', $field->getArray('other')));
    }

    #[Test]
    #[TestDox('ブログIDのフィールドは、同じ言語の対応するブログIDへ置き換える')]
    public function convertsBlogIdFields(): void
    {
        $this->seedConfig(BID, 'translationBidFieldName', 'related_blog');
        $otherBaseBlogId = BlogSeeder::seed(['blog_name' => 'other-base']);
        $otherEnglishBlogId = BlogSeeder::seed(['blog_name' => 'other-en']);
        PluginSeeder::relatedBlog($otherBaseBlogId, $otherEnglishBlogId, 'English', 'en');
        $untranslatedBlogId = BlogSeeder::seed(['blog_name' => 'untranslated']);
        $field = new Field();
        $field->add('related_blog', $otherBaseBlogId);
        $field->add('related_blog', $untranslatedBlogId);
        $converter = new class extends DuplicateEntry {
            public function convert(Field $field, string $name, int $blogId): void
            {
                $this->conversionId($field, $name, $blogId);
            }
        };

        $converter->convert($field, 'related_blog', $this->englishBlogId);

        $this->assertSame(
            [(string)$otherEnglishBlogId, (string)$untranslatedBlogId],
            array_map('strval', $field->getArray('related_blog'))
        );
    }

    #[Test]
    #[TestDox('カテゴリーIDのフィールドは、翻訳先ブログの対応するカテゴリーIDへ置き換える')]
    public function convertsCategoryIdFields(): void
    {
        $this->seedConfig(BID, 'translationCidFieldName', 'related_category');
        $baseCategoryId = CategorySeeder::seed(BID, ['category_code' => 'news']);
        $translatedCategoryId = CategorySeeder::seed($this->englishBlogId, ['category_code' => 'news']);
        $aloneCategoryId = CategorySeeder::seed(BID, ['category_code' => 'alone']);
        $field = new Field();
        $field->add('related_category', $baseCategoryId);
        $field->add('related_category', $aloneCategoryId);
        $converter = new class extends DuplicateEntry {
            public function convert(Field $field, string $name, int $blogId): void
            {
                $this->conversionId($field, $name, $blogId);
            }
        };

        $converter->convert($field, 'related_category', $this->englishBlogId);

        $this->assertSame(
            [(string)$translatedCategoryId, (string)$aloneCategoryId],
            array_map('strval', $field->getArray('related_category'))
        );
    }

    private function duplicate(): DuplicateEntryAsUser
    {
        return new DuplicateEntryAsUser($this->userId);
    }
}
