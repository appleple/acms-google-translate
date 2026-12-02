<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Acms\Services\Facades\Config;
use Acms\TestingFramework\Seeder\ConfigSeeder;

/**
 * config テーブルへ値を入れるテスト用。
 *
 * 設定はキャッシュ（トランザクションのロールバックの対象外）から読まれるため、値を入れたら読み込み済みの
 * キャッシュを捨てる。さもないと、前のテストや前回の実行の値が見えたり、ロールバックされた値が残ったりする。
 */
trait ForgetsConfigCache
{
    /**
     * @param array<string, mixed> $overrides
     */
    protected function seedConfig(int $blogId, string $key, string $value, array $overrides = []): void
    {
        ConfigSeeder::seed($blogId, $key, $value, $overrides);
        Config::cacheClear();
    }

    protected function tearDown(): void
    {
        Config::cacheClear();
        parent::tearDown();
    }
}
