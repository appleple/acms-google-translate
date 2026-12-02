<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration\Models;

use Acms\Plugins\GoogleTranslate\Models\Entry;
use Acms\Services\Facades\Application;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

final class EntryTest extends DatabaseTestCase
{
    private int $blogId;
    private int $userId;
    private int $categoryId;

    protected function setUpDatabase(): void
    {
        $this->blogId = BlogSeeder::seed(['blog_name' => 'base']);
        $this->userId = UserSeeder::seed($this->blogId);
        $this->categoryId = CategorySeeder::seed($this->blogId, ['category_name' => 'news']);
    }

    #[Test]
    #[TestDox('find は、無いエントリーなら false を返す')]
    public function findReturnsFalseWhenMissing(): void
    {
        $this->assertFalse(Entry::find(999999));
    }

    #[Test]
    #[TestDox('find は、DB のエントリーを読み込む')]
    public function findLoadsEntry(): void
    {
        $entryId = EntrySeeder::seed($this->blogId, $this->userId, $this->categoryId, ['entry_title' => '元のタイトル']);

        $entry = Entry::find($entryId);

        $this->assertInstanceOf(Entry::class, $entry);
        $this->assertSame($entryId, $entry->id);
        $this->assertSame('元のタイトル', $entry->title);
        $this->assertSame($this->blogId, (int)$entry->blog_id);
    }

    #[Test]
    #[TestDox('引数なしで作ると、新しい ID・コード・並び順を採番する')]
    public function newEntryGetsInitialValues(): void
    {
        $entry = new Entry();

        $this->assertGreaterThan(0, $entry->id);
        $this->assertSame('entry-' . $entry->id . '.html', $entry->code);
        $this->assertSame('csv_import-' . $entry->id, $entry->title);
        $this->assertSame('open', $entry->status);
        $this->assertGreaterThan(0, $entry->sort);
    }

    #[Test]
    #[TestDox('新規エントリーを保存すると、DB に登録される')]
    public function savesNewEntry(): void
    {
        $entry = new Entry();
        $entry->blog_id = $this->blogId;
        $entry->user_id = $this->userId;
        $entry->category_id = $this->categoryId;
        $entry->title = '新しい記事';
        $entry->units = Application::make('unit-repository')->loadUnits(0);

        $entry->save();

        $saved = Entry::find($entry->id);
        $this->assertInstanceOf(Entry::class, $saved);
        $this->assertSame('新しい記事', $saved->title);
    }

    #[Test]
    #[TestDox('既存エントリーを保存すると、同じ行が更新される')]
    public function updatesExistingEntry(): void
    {
        $entryId = EntrySeeder::seed($this->blogId, $this->userId, $this->categoryId, ['entry_title' => '更新前']);
        $entry = Entry::find($entryId);
        $this->assertInstanceOf(Entry::class, $entry);

        $entry->title = '更新後';
        $entry->save();

        $reloaded = Entry::find($entryId);
        $this->assertInstanceOf(Entry::class, $reloaded);
        $this->assertSame('更新後', $reloaded->title);
    }

    #[Test]
    #[TestDox('delete は、エントリーを削除する')]
    public function deletesEntry(): void
    {
        $entryId = EntrySeeder::seed($this->blogId, $this->userId, $this->categoryId);
        $entry = Entry::find($entryId);
        $this->assertInstanceOf(Entry::class, $entry);

        $entry->delete();

        $this->assertFalse(Entry::find($entryId));
    }
}
