<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration;

use Acms\Plugins\GoogleTranslate\ServiceProvider;
use Acms\Plugins\GoogleTranslate\Tests\Support\PluginSchema;
use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * install / uninstall は DDL（テーブルの作成・削除）を伴い、暗黙コミットでトランザクションを壊すため、
 * DatabaseTestCase ではなく通常の TestCase で実行する。他のテストのため、最後に必ずテーブルを戻す。
 */
final class ServiceProviderInstallTest extends TestCase
{
    protected function tearDown(): void
    {
        PluginSchema::ensureInstalled();
        parent::tearDown();
    }

    private function tableExists(string $name): bool
    {
        return (bool)DB::query("SHOW TABLES LIKE '" . DB_PREFIX . $name . "'", 'one');
    }

    #[Test]
    #[TestDox('install でプラグインのテーブルを作り、uninstall で削除する')]
    public function installsAndUninstallsTables(): void
    {
        $provider = new ServiceProvider();

        $provider->uninstall();
        $this->assertFalse($this->tableExists('google_translate_blog'));
        $this->assertFalse($this->tableExists('google_translate_entry'));

        $provider->install();
        $this->assertTrue($this->tableExists('google_translate_blog'));
        $this->assertTrue($this->tableExists('google_translate_entry'));
    }
}
