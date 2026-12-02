<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Acms\TestingFramework\Seeder\BlogSeeder;
use Acms\TestingFramework\Seeder\UserSeeder;

/**
 * ログイン中の管理者（SUID）が、開いているブログ（BID）の管理者である状態を作る。
 *
 * SUID は tests/phpunit/bootstrap.php で定義済み。ブログ・ユーザーの行は、本体が静的キャッシュへ読み込むと
 * そのまま残るため、どのテストでも同じ値で作る。
 */
final class Administrator
{
    public static function seed(): void
    {
        BlogSeeder::seed([
            'blog_id' => BID,
            'blog_name' => 'root',
            'blog_parent' => 0,
            'blog_left' => 1,
            'blog_right' => 2,
        ]);
        UserSeeder::seed(BID, [
            'user_id' => SUID,
            'user_name' => 'admin',
            'user_code' => 'admin',
            'user_mail' => 'admin@example.test',
            'user_auth' => 'administrator',
        ]);
        // 権限の判定結果は関数キャッシュに残るため、直前までのテストの判定を捨てる
        \ACMS_RAM::cacheDelete();
    }
}
