<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration\GET;

use Acms\Plugins\GoogleTranslate\GET\GoogleTranslate\BlogList;
use Acms\Plugins\GoogleTranslate\GET\GoogleTranslate\CategoryList;
use Acms\Plugins\GoogleTranslate\GET\GoogleTranslate\Config;
use Acms\Plugins\GoogleTranslate\GET\GoogleTranslate\EmptyModule;
use Acms\Plugins\GoogleTranslate\ServiceProvider;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * 表示モジュール（ACMS_GET）。コンストラクターは本体の起動処理（スコープの解決など）を伴うため、
 * 通さずにテンプレートの本文だけを与えて get() を呼ぶ。
 */
final class ModulesTest extends DatabaseTestCase
{
    protected function setUpDatabase(): void
    {
        (new ServiceProvider())->init();
    }

    private function module(string $class, string $template): object
    {
        $module = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty(\ACMS_GET::class, 'tpl');
        $property->setValue($module, $template);
        return $module;
    }

    #[Test]
    #[TestDox('EmptyModule は、テンプレートをそのまま返す')]
    public function emptyModuleRendersTemplate(): void
    {
        $this->assertSame('<p>hello</p>', trim($this->module(EmptyModule::class, '<p>hello</p>')->get()));
    }

    #[Test]
    #[TestDox('BlogList は、ブログの一覧をテンプレートへ渡す')]
    public function blogListRendersBlogs(): void
    {
        BlogSeeder::seed(['blog_name' => 'ListedBlog']);
        $template = '<!-- BEGIN blog:loop -->[{blog_name}]<!-- END blog:loop -->';

        $html = $this->module(BlogList::class, $template)->get();

        $this->assertStringContainsString('[ListedBlog]', $html);
    }

    #[Test]
    #[TestDox('Config は、関連ブログの設定をテンプレートへ渡す')]
    public function configRendersRelatedBlogs(): void
    {
        $baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        $englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
        PluginSeeder::relatedBlog(BID, $englishBlogId, 'English', 'en');
        $template = '<!-- BEGIN google_translate_lang_label:loop -->'
            . '({google_translate_lang_label}:{google_translate_lang_code})'
            . '<!-- END google_translate_lang_label:loop -->';

        $html = $this->module(Config::class, $template)->get();

        $this->assertStringContainsString('English', $html);
        $this->assertGreaterThan(0, $baseBlogId);
    }

    #[Test]
    #[TestDox('CategoryList は、何も出力しない')]
    public function categoryListIsEmpty(): void
    {
        $this->assertSame('', $this->module(CategoryList::class, 'x')->get());
    }
}
