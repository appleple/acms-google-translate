<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration\POST;

use Acms\Plugins\GoogleTranslate\POST\GoogleTranslate\Config;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Field;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

final class ConfigTest extends DatabaseTestCase
{
    private int $baseBlogId;
    private int $englishBlogId;
    private int $frenchBlogId;

    protected function setUpDatabase(): void
    {
        $this->baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $this->englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        $this->frenchBlogId = BlogSeeder::seed(['blog_name' => 'fr']);
    }

    private function handler(): object
    {
        return new class extends Config {
            public function saveFor(Field $config, int $blogId): void
            {
                $this->save($config, $blogId);
            }
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(int $baseBlogId): array
    {
        $sql = SQL::newSelect('google_translate_blog');
        $sql->addWhereOpr('base_blog_id', $baseBlogId);
        $sql->setOrder('relation_bid');
        return DB::query($sql->get(dsn()), 'all');
    }

    #[Test]
    #[TestDox('関連ブログを保存する。必要な項目が欠けた行は保存しない')]
    public function savesOnlyCompleteRows(): void
    {
        $config = new Field();
        $config->add('google_translate_relation_bid', $this->englishBlogId);
        $config->add('google_translate_lang_label', 'English');
        $config->add('google_translate_lang_code', 'en');
        $config->add('google_translate_relation_bid', $this->frenchBlogId);
        $config->add('google_translate_lang_label', '');
        $config->add('google_translate_lang_code', 'fr');
        $config->add('google_translate_relation_bid', '');
        $config->add('google_translate_lang_label', 'Empty');
        $config->add('google_translate_lang_code', 'xx');

        $this->handler()->saveFor($config, $this->baseBlogId);

        $rows = $this->rows($this->baseBlogId);
        $this->assertCount(1, $rows);
        $this->assertSame($this->englishBlogId, (int)$rows[0]['relation_bid']);
        $this->assertSame('English', $rows[0]['lang_label']);
        $this->assertSame('en', $rows[0]['lang_code']);
    }

    #[Test]
    #[TestDox('保存し直すと、以前の関連ブログは置き換わる')]
    public function replacesPreviousRows(): void
    {
        PluginSeeder::relatedBlog($this->baseBlogId, $this->englishBlogId, 'English', 'en');
        PluginSeeder::relatedBlog($this->frenchBlogId, $this->englishBlogId, 'English', 'en');
        $config = new Field();
        $config->add('google_translate_relation_bid', $this->frenchBlogId);
        $config->add('google_translate_lang_label', 'Français');
        $config->add('google_translate_lang_code', 'fr');

        $this->handler()->saveFor($config, $this->baseBlogId);

        $rows = $this->rows($this->baseBlogId);
        $this->assertCount(1, $rows);
        $this->assertSame('fr', $rows[0]['lang_code']);
        // 他のベースブログの設定は消さない
        $this->assertCount(1, $this->rows($this->frenchBlogId));
    }
}
