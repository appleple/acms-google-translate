<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration\POST;

use Acms\Plugins\GoogleTranslate\Engine;
use Acms\Plugins\GoogleTranslate\GoogleTranslate;
use Acms\Plugins\GoogleTranslate\Models\Entry;
use Acms\Plugins\GoogleTranslate\POST\GoogleTranslate\CreateEntry;
use Acms\Plugins\GoogleTranslate\ServiceProvider;
use Acms\Plugins\GoogleTranslate\Tests\Support\DuplicateEntryAsUser;
use Acms\Plugins\GoogleTranslate\Tests\Support\FakeTranslationClient;
use Acms\Plugins\GoogleTranslate\Tests\Support\ForgetsConfigCache;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\Services\Facades\Application;
use Acms\Services\Facades\Common;
use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\CategorySeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UnitSeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use Field;
use Field_Validation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

final class CreateEntryTest extends DatabaseTestCase
{
    use ForgetsConfigCache;

    private int $englishBlogId;
    private int $userId;

    protected function setUpDatabase(): void
    {
        (new ServiceProvider())->init();
        $this->englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        $this->userId = UserSeeder::seed(BID);
        PluginSeeder::relatedBlog(BID, $this->englishBlogId, 'English', 'en');
    }

    private function handler(): object
    {
        $handler = new class extends CreateEntry {
            /** 操作しているユーザー。本番では定数 SUID で決まり、テストごとに変えられない。 */
            public ?int $actingUserId = null;

            /** false にすると、本体の権限の判定（authorize）をそのまま通す。 */
            public bool $skipAuthorization = true;

            protected function getUserId(): ?int
            {
                return $this->actingUserId;
            }

            protected function getCategoryId(): ?int
            {
                return null;
            }

            protected function requiresApproval(): bool
            {
                return false;
            }

            protected function authorize($originalEid): void
            {
                if (!$this->skipAuthorization) {
                    parent::authorize($originalEid);
                }
            }

            // 複製の可否は本体（ACMS_POST_Entry_Duplicate）の判定で、ログイン中のユーザーに依存するため、常に許可する
            protected function validate($eid)
            {
                return true;
            }

            public function useEngine(Engine $engine): void
            {
                $this->engine = $engine;
            }

            public function validateRequest(int $targetBlogId, int $entryId): void
            {
                $this->customValidate($targetBlogId, $entryId);
            }

            public function saveMetaData(int $originalEntryId, int $newEntryId, int $targetBlogId): void
            {
                $this->createGoogleTranslateMetaData($originalEntryId, $newEntryId, $targetBlogId);
            }

            public function moveCategory(int $entryId, ?int $categoryId, int $targetBlogId): void
            {
                $this->fixCategory($entryId, $categoryId, $targetBlogId);
            }

            /**
             * @param array<string, mixed> $post
             */
            public function setUpRequest(array $post): void
            {
                $this->Post = new Field_Validation();
                foreach ($post as $key => $value) {
                    $this->Post->set($key, $value);
                }
                $this->errors = new Field_Validation();
                $this->messages = new Field_Validation();
            }

            /**
             * @return array<int, mixed>
             */
            public function errorMessages(): array
            {
                return $this->errors->getArray('error');
            }
        };
        $handler->useEngine(new Engine());
        $handler->actingUserId = $this->userId;
        return $handler;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function metaRows(int $baseEntryId): array
    {
        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('base_entry_id', $baseEntryId);
        $sql->setOrder('relation_eid');
        return DB::query($sql->get(dsn()), 'all');
    }

    #[Test]
    #[TestDox('翻訳先ブログが指定されていなければ例外にする')]
    public function validateRejectsMissingTargetBlog(): void
    {
        $this->expectExceptionMessage('対応ブログが指定されていません');

        $this->handler()->validateRequest(0, 1);
    }

    #[Test]
    #[TestDox('エントリーが指定されていなければ例外にする')]
    public function validateRejectsMissingEntry(): void
    {
        $this->expectExceptionMessage('エントリーが指定されていません。');

        $this->handler()->validateRequest($this->englishBlogId, 0);
    }

    #[Test]
    #[TestDox('開いているブログ以外のエントリーは、操作させない')]
    public function validateRejectsEntryOfOtherBlog(): void
    {
        $entryId = EntrySeeder::seed($this->englishBlogId, $this->userId, null);

        $this->expectExceptionMessage('不正なブログからの操作です。');

        $this->handler()->validateRequest($this->englishBlogId, $entryId);
    }

    #[Test]
    #[TestDox('ログインしていなければ、自分のブログのエントリーでも操作させない')]
    public function validateRejectsWithoutPermission(): void
    {
        $entryId = EntrySeeder::seed(BID, $this->userId, null);
        $handler = $this->handler();
        $handler->skipAuthorization = false;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('不正なアクセスです。');

        $handler->validateRequest($this->englishBlogId, $entryId);
    }

    #[Test]
    #[TestDox('管理者なら、翻訳先ブログへ複製したうえで、機械翻訳した内容を取り込む')]
    public function postDuplicatesAndTranslates(): void
    {
        $this->useDuplicateAsLoggedInUser();
        $this->seedConfig(BID, 'translationFieldName', 'caption');
        Application::bind('google_translate.google.translate', function () {
            return new GoogleTranslate(new FakeTranslationClient(), 'parent');
        });
        $originalEntryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_title' => '原文タイトル']);
        UnitSeeder::seedText($originalEntryId, BID, ['column_field_1' => '本文', 'column_field_2' => 'h2']);
        $field = new Field();
        $field->add('caption', 'キャプション');
        Common::saveField('eid', $originalEntryId, $field);
        $handler = $this->handler();
        $handler->setUpRequest([
            'target_bid' => (string)$this->englishBlogId,
            'original_eid' => (string)$originalEntryId,
            'do_google_translate' => '1',
        ]);

        $handler->post();

        $this->assertSame([], $handler->errorMessages());
        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('base_entry_id', $originalEntryId);
        $sql->addWhereOpr('relation_bid', $this->englishBlogId);
        $meta = DB::query($sql->get(dsn()), 'row');
        $this->assertSame('complete', $meta['status']);
        $translated = Entry::find((int)$meta['relation_eid']);
        $this->assertInstanceOf(Entry::class, $translated);
        // 複製時に付く接尾辞（既定は「のコピー」）ごと翻訳される
        $this->assertSame('[翻訳]原文タイトルのコピー', $translated->title);
        $this->assertSame('[翻訳]キャプション', $translated->fields->get('caption'));
    }

    #[Test]
    #[TestDox('複数の値を持つフィールドは、値ごとに翻訳する')]
    public function postTranslatesEveryValueOfMultiValueField(): void
    {
        $this->useDuplicateAsLoggedInUser();
        $this->seedConfig(BID, 'translationFieldName', 'tags');
        Application::bind('google_translate.google.translate', function () {
            return new GoogleTranslate(new FakeTranslationClient(), 'parent');
        });
        $originalEntryId = EntrySeeder::seed(BID, $this->userId, null);
        $field = new Field();
        $field->add('tags', 'one');
        $field->add('tags', 'two');
        Common::saveField('eid', $originalEntryId, $field);
        $handler = $this->handler();
        $handler->setUpRequest([
            'target_bid' => (string)$this->englishBlogId,
            'original_eid' => (string)$originalEntryId,
            'do_google_translate' => '1',
        ]);

        $handler->post();

        $this->assertSame([], $handler->errorMessages());
        $translated = Entry::find($this->translatedEntryId($originalEntryId));
        $this->assertInstanceOf(Entry::class, $translated);
        $this->assertSame(['[翻訳]one', '[翻訳]two'], $translated->fields->getArray('tags'));
    }

    #[Test]
    #[TestDox('翻訳の対象にならない値（0 など）は、そのまま取り込む')]
    public function postKeepsUntranslatableValue(): void
    {
        $this->useDuplicateAsLoggedInUser();
        $this->seedConfig(BID, 'translationFieldName', 'tags');
        Application::bind('google_translate.google.translate', function () {
            return new GoogleTranslate(new FakeTranslationClient(), 'parent');
        });
        $originalEntryId = EntrySeeder::seed(BID, $this->userId, null);
        $field = new Field();
        $field->add('tags', 'one');
        $field->add('tags', '0');
        Common::saveField('eid', $originalEntryId, $field);
        $handler = $this->handler();
        $handler->setUpRequest([
            'target_bid' => (string)$this->englishBlogId,
            'original_eid' => (string)$originalEntryId,
            'do_google_translate' => '1',
        ]);

        $handler->post();

        $translated = Entry::find($this->translatedEntryId($originalEntryId));
        $this->assertInstanceOf(Entry::class, $translated);
        $this->assertSame(['[翻訳]one', '0'], $translated->fields->getArray('tags'));
    }

    #[Test]
    #[TestDox('管理者なら、翻訳せずに複製だけもできる')]
    public function postDuplicatesWithoutTranslation(): void
    {
        $this->useDuplicateAsLoggedInUser();
        $originalEntryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_title' => '原文タイトル']);
        $handler = $this->handler();
        $handler->setUpRequest([
            'target_bid' => (string)$this->englishBlogId,
            'original_eid' => (string)$originalEntryId,
        ]);

        $handler->post();

        $this->assertSame([], $handler->errorMessages());
        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('base_entry_id', $originalEntryId);
        $sql->addWhereOpr('relation_bid', $this->englishBlogId);
        $this->assertSame('candidate', DB::query($sql->get(dsn()), 'row')['status']);
    }

    #[Test]
    #[TestDox('翻訳の処理で例外になれば、エラーを積む')]
    public function postReportsFailureDuringTranslation(): void
    {
        $this->useDuplicateAsLoggedInUser();
        Application::bind('google_translate.google.translate', function () {
            throw new \RuntimeException('translation failed');
        });
        $originalEntryId = EntrySeeder::seed(BID, $this->userId, null, ['entry_title' => '原文タイトル']);
        $handler = $this->handler();
        $handler->setUpRequest([
            'target_bid' => (string)$this->englishBlogId,
            'original_eid' => (string)$originalEntryId,
            'do_google_translate' => '1',
        ]);

        $handler->post();

        $this->assertSame(['translation failed'], $handler->errorMessages());
    }

    #[Test]
    #[TestDox('post は、検証に失敗するとエラーを積み、エントリーを作らない')]
    public function postReportsValidationError(): void
    {
        $handler = $this->handler();
        $handler->setUpRequest(['target_bid' => '0', 'original_eid' => '1']);

        $handler->post();

        $this->assertSame(['対応ブログが指定されていません'], $handler->errorMessages());
    }

    #[Test]
    #[TestDox('メタデータは、オリジナルの行を一度だけ作り、翻訳先の行を追加する')]
    public function savesMetaDataOnce(): void
    {
        $handler = $this->handler();
        $originalEntryId = EntrySeeder::seed(BID, $this->userId, null);
        $firstEntryId = EntrySeeder::seed($this->englishBlogId, $this->userId, null);
        $secondEntryId = EntrySeeder::seed($this->englishBlogId, $this->userId, null);

        $handler->saveMetaData($originalEntryId, $firstEntryId, $this->englishBlogId);
        $handler->saveMetaData($originalEntryId, $secondEntryId, $this->englishBlogId);

        $rows = $this->metaRows($originalEntryId);
        $statuses = array_column($rows, 'status', 'relation_eid');
        $this->assertCount(3, $rows);
        $this->assertSame('original', $statuses[$originalEntryId]);
        $this->assertSame('candidate', $statuses[$firstEntryId]);
        $this->assertSame('candidate', $statuses[$secondEntryId]);
    }

    #[Test]
    #[TestDox('複製したエントリーのカテゴリーを、翻訳先ブログの対応するカテゴリーへ付け替える')]
    public function movesEntryToTranslatedCategory(): void
    {
        $baseCategoryId = CategorySeeder::seed(BID, ['category_code' => 'news']);
        $translatedCategoryId = CategorySeeder::seed($this->englishBlogId, ['category_code' => 'news']);
        $entryId = EntrySeeder::seed($this->englishBlogId, $this->userId, $baseCategoryId);

        $this->handler()->moveCategory($entryId, $baseCategoryId, $this->englishBlogId);

        $sql = SQL::newSelect('entry');
        $sql->addWhereOpr('entry_id', $entryId);
        $this->assertSame($translatedCategoryId, (int)DB::query($sql->get(dsn()), 'row')['entry_category_id']);
    }

    #[Test]
    #[TestDox('対応するカテゴリーが無ければ、カテゴリーは変えない')]
    public function keepsCategoryWhenNoCounterpart(): void
    {
        $baseCategoryId = CategorySeeder::seed(BID, ['category_code' => 'alone']);
        $entryId = EntrySeeder::seed($this->englishBlogId, $this->userId, $baseCategoryId);

        $this->handler()->moveCategory($entryId, $baseCategoryId, $this->englishBlogId);

        $sql = SQL::newSelect('entry');
        $sql->addWhereOpr('entry_id', $entryId);
        $this->assertSame($baseCategoryId, (int)DB::query($sql->get(dsn()), 'row')['entry_category_id']);
    }

    private function useDuplicateAsLoggedInUser(): void
    {
        Application::bind('google_translate.duplicate', fn () => new DuplicateEntryAsUser($this->userId));
    }

    private function translatedEntryId(int $originalEntryId): int
    {
        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('base_entry_id', $originalEntryId);
        $sql->addWhereOpr('relation_bid', $this->englishBlogId);
        return (int)DB::query($sql->get(dsn()), 'row')['relation_eid'];
    }
}
