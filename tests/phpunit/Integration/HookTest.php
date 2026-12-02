<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\Hook;
use Acms\Plugins\GoogleTranslate\ServiceProvider;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\EntrySeeder;
use Acms\TestingFramework\Seeder\UserSeeder;
use Field;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

final class HookTest extends DatabaseTestCase
{
    protected function setUpDatabase(): void
    {
        // Hook は、プラグインが登録したサービス（google_translate.engine）を使う
        (new ServiceProvider())->init();
    }

    #[Test]
    #[TestDox('関連づけの無いブログでは、ベース言語をそのまま言語コードにする')]
    public function setsBaseLanguageForBaseBlog(): void
    {
        $globalVars = new Field();

        (new Hook())->extendsGlobalVars($globalVars);

        $this->assertSame('ja', $globalVars->get('TRANSLATION_LANG_BASE_CODE'));
        $this->assertSame('ja', $globalVars->get('TRANSLATION_LANG_CODE'));
    }

    #[Test]
    #[TestDox('翻訳先として登録されたブログでは、その言語コードを返す')]
    public function setsLanguageOfTranslatedBlog(): void
    {
        $baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        PluginSeeder::relatedBlog($baseBlogId, BID, 'English', 'en');
        $globalVars = new Field();

        (new Hook())->extendsGlobalVars($globalVars);

        $this->assertSame('ja', $globalVars->get('TRANSLATION_LANG_BASE_CODE'));
        $this->assertSame('en', $globalVars->get('TRANSLATION_LANG_CODE'));
    }

    #[Test]
    #[TestDox('機械翻訳済みの翻訳先エントリーでは、翻訳元の URL と機械翻訳の印を出し、言語コードに翻訳元を足す')]
    public function marksMachineTranslatedEntry(): void
    {
        $baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $userId = UserSeeder::seed($baseBlogId);
        PluginSeeder::relatedBlog($baseBlogId, BID, 'English', 'en');
        $baseEntryId = EntrySeeder::seed($baseBlogId, $userId, null);
        $entryId = EntrySeeder::seed(BID, $userId, null);
        PluginSeeder::relatedEntry($baseEntryId, $entryId, BID, 'complete');
        $globalVars = new Field();

        $this->hookOpening($entryId)->extendsGlobalVars($globalVars);

        $this->assertSame('en-x-mtfrom-ja', $globalVars->get('TRANSLATION_LANG_CODE'));
        $this->assertSame('yes', $globalVars->get('TRANSLATED_BY_GOOGLE'));
        $this->assertNotEmpty($globalVars->get('TRANSLATION_ORIGIN_URL'));
    }

    #[Test]
    #[TestDox('人力翻訳の途中のエントリーは、機械翻訳の印を付けない')]
    public function doesNotMarkCandidateEntry(): void
    {
        $baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $userId = UserSeeder::seed($baseBlogId);
        PluginSeeder::relatedBlog($baseBlogId, BID, 'English', 'en');
        $baseEntryId = EntrySeeder::seed($baseBlogId, $userId, null);
        $entryId = EntrySeeder::seed(BID, $userId, null);
        PluginSeeder::relatedEntry($baseEntryId, $entryId, BID, 'candidate');
        $globalVars = new Field();

        $this->hookOpening($entryId)->extendsGlobalVars($globalVars);

        $this->assertSame('en', $globalVars->get('TRANSLATION_LANG_CODE'));
        $this->assertSame('', $globalVars->get('TRANSLATED_BY_GOOGLE'));
    }

    #[Test]
    #[TestDox('開いているエントリーが翻訳の管理外でも、例外にせず言語コードだけを返す')]
    public function ignoresEntryOutOfManagement(): void
    {
        $baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        PluginSeeder::relatedBlog($baseBlogId, BID, 'English', 'en');
        $globalVars = new Field();

        $this->hookOpening(PHP_INT_MAX)->extendsGlobalVars($globalVars);

        $this->assertSame('en', $globalVars->get('TRANSLATION_LANG_CODE'));
    }

    /**
     * 指定したエントリーを開いている状態の Hook（開いているエントリーは定数 EID で決まり、テストごとに変えられない）。
     */
    private function hookOpening(?int $entryId): Hook
    {
        return new class ($entryId) extends Hook {
            public function __construct(private readonly ?int $openedEntryId)
            {
            }

            protected function getEntryId(): ?int
            {
                return $this->openedEntryId;
            }
        };
    }
}
