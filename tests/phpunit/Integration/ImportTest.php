<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\Exceptions\NotFoundException;
use Acms\Plugins\GoogleTranslate\Import;
use Acms\Plugins\GoogleTranslate\Models\Entry;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use Acms\Services\Facades\Database as DB;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

final class ImportTest extends DatabaseTestCase
{
    private int $baseBlogId;
    private int $englishBlogId;
    private int $userId;
    private int $categoryId;

    protected function setUpDatabase(): void
    {
        $this->baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $this->englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        $this->userId = UserSeeder::seed($this->baseBlogId);
        $this->categoryId = CategorySeeder::seed($this->englishBlogId, ['category_name' => 'news']);
    }

    private function units(int $entryId): mixed
    {
        $entry = Entry::find($entryId);
        $this->assertInstanceOf(Entry::class, $entry);
        return $entry->units;
    }

    #[Test]
    #[TestDox('decode は JSON をオブジェクトにする')]
    public function decodesJson(): void
    {
        $data = (new Import(null))->decode('{"title":"a","langCode":"en"}');

        $this->assertSame('a', $data->title);
    }

    #[Test]
    #[TestDox('日本語（オリジナル）のエントリーは更新させない')]
    public function rejectsOriginalLanguage(): void
    {
        $entryId = EntrySeeder::seed($this->englishBlogId, $this->userId, $this->categoryId);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Can\'t update original entry.');

        (new Import(null))->import($entryId, '{"langCode":"ja","title":"x"}', $this->units($entryId));
    }

    #[Test]
    #[TestDox('対象のエントリーが無ければ NotFoundException を投げる')]
    public function throwsWhenEntryMissing(): void
    {
        $entryId = EntrySeeder::seed($this->englishBlogId, $this->userId, $this->categoryId);
        $units = $this->units($entryId);

        $this->expectException(NotFoundException::class);

        (new Import(null))->import(999999, '{"langCode":"en","title":"x"}', $units);
    }

    #[Test]
    #[TestDox('翻訳結果をエントリー・フィールドへ反映し、ステータスを complete にする')]
    public function importsTranslation(): void
    {
        $entryId = EntrySeeder::seed($this->englishBlogId, $this->userId, $this->categoryId, ['entry_title' => '原文']);
        PluginSeeder::relatedEntry(1, $entryId, $this->englishBlogId, 'candidate');
        $json = json_encode([
            'langCode' => 'en',
            'title' => 'Translated title',
            'fields' => [
                ['key' => 'caption', 'value' => 'Hello', 'search' => 'off'],
                ['key' => 'note', 'value' => 'World'],
            ],
            'fieldGroups' => [
                [
                    'group' => 'items',
                    'items' => [
                        ['fields' => [['key' => 'item_name', 'value' => 'First', 'search' => 'on']]],
                        ['fields' => [['key' => 'item_name', 'value' => 'Second', 'search' => 'on']]],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        (new Import(null))->import($entryId, $json, $this->units($entryId));

        $entry = Entry::find($entryId);
        $this->assertInstanceOf(Entry::class, $entry);
        $this->assertSame('Translated title', $entry->title);
        $this->assertSame('Hello', $entry->fields->get('caption'));
        $this->assertSame('World', $entry->fields->get('note'));
        $this->assertSame(['First', 'Second'], $entry->fields->getArray('item_name'));
        $this->assertSame(['item_name'], $entry->fields->getArray('@items'));

        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('relation_eid', $entryId);
        $row = DB::query($sql->get(dsn()), 'row');
        $this->assertSame('complete', $row['status']);
    }
}
