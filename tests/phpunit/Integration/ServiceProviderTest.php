<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\DuplicateEntry;
use Acms\Plugins\GoogleTranslate\Engine;
use Acms\Plugins\GoogleTranslate\GoogleTranslate;
use Acms\Plugins\GoogleTranslate\Import;
use Acms\Plugins\GoogleTranslate\ServiceProvider;
use Acms\Plugins\GoogleTranslate\Tests\Support\ForgetsConfigCache;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSeeder;
use Acms\Services\Facades\Application;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

final class ServiceProviderTest extends DatabaseTestCase
{
    use ForgetsConfigCache;

    protected function setUpDatabase(): void
    {
    }

    #[Test]
    #[TestDox('init は、プラグインのサービスをコンテナへ登録する')]
    public function initRegistersServices(): void
    {
        (new ServiceProvider())->init();

        $this->assertInstanceOf(Engine::class, Application::make('google_translate.engine'));
        $this->assertInstanceOf(DuplicateEntry::class, Application::make('google_translate.duplicate'));
        $this->assertInstanceOf(Import::class, Application::make('google_translate.import'));
    }

    #[Test]
    #[TestDox('ベースブログの設定で、ベース言語を切り替えられる')]
    public function initUsesBaseLanguageFromBlogConfig(): void
    {
        $baseBlogId = BlogSeeder::seed(['blog_name' => 'base']);
        PluginSeeder::relatedBlog($baseBlogId, BID, 'English', 'en');
        $this->seedConfig($baseBlogId, 'google_translate_base_lang', 'ko');

        (new ServiceProvider())->init();

        $engine = Application::make('google_translate.engine');
        $this->assertInstanceOf(Engine::class, $engine);
        $this->assertSame('ko', $engine->getBaseLangCode());
    }

    #[Test]
    #[TestDox('google_translate.google.translate は、設定した認証情報で翻訳クライアントを作る')]
    public function translatorIsBoundWithClient(): void
    {
        $credentials = $this->createTempFile(json_encode([
            'type' => 'service_account',
            'project_id' => 'test-project',
            'private_key_id' => 'dummy',
            'private_key' => 'dummy',
            'client_email' => 'test@test-project.iam.gserviceaccount.com',
            'client_id' => '1',
        ], JSON_THROW_ON_ERROR), 'gt_credentials_', '.json');
        $this->seedConfig(BID, 'google_translate_project_id', 'test-project');
        $this->seedConfig(BID, 'google_translate_service_account_json_path', $credentials);

        (new ServiceProvider())->init();

        $this->assertInstanceOf(GoogleTranslate::class, Application::make('google_translate.google.translate'));
    }

    #[Test]
    #[TestDox('導入・有効化・更新などのライフサイクルは、常に成功を返す')]
    public function lifecycleAlwaysSucceeds(): void
    {
        $provider = new ServiceProvider();

        $this->assertTrue($provider->checkRequirements());
        $this->assertTrue($provider->update());
        $this->assertTrue($provider->activate());
        $this->assertTrue($provider->deactivate());
    }
}
