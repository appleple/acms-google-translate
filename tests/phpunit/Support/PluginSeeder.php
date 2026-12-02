<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\Seeder\EntrySeeder;
use SQL;

/**
 * プラグインのテーブルへテストデータを入れる。
 */
final class PluginSeeder
{
    public static function relatedBlog(
        int $baseBlogId,
        int $relationBlogId,
        string $label = 'English',
        string $langCode = 'en'
    ): void {
        $sql = SQL::newInsert('google_translate_blog');
        $sql->addInsert('base_blog_id', $baseBlogId);
        $sql->addInsert('relation_bid', $relationBlogId);
        $sql->addInsert('lang_label', $label);
        $sql->addInsert('lang_code', $langCode);
        DB::query($sql->get(dsn()), 'exec');
    }

    public static function relatedEntry(
        int $baseEntryId,
        int $relationEntryId,
        int $relationBlogId,
        string $status = 'candidate'
    ): void {
        $sql = SQL::newInsert('google_translate_entry');
        $sql->addInsert('base_entry_id', $baseEntryId);
        $sql->addInsert('relation_eid', $relationEntryId);
        $sql->addInsert('relation_bid', $relationBlogId);
        $sql->addInsert('status', $status);
        DB::query($sql->get(dsn()), 'exec');
    }

    /**
     * 開いているエントリー（定数 EID）を作る。
     *
     * 本体は、読み込んだエントリーの行を静的キャッシュに残す。テストごとに値が違うと、先のテストの値が見えてしまうため、
     * どのテストでも同じ値で作る。
     */
    public static function currentEntry(int $blogId, int $userId): int
    {
        return EntrySeeder::seed($blogId, $userId, null, [
            'entry_id' => EID,
            'entry_title' => '開いているエントリー',
            'entry_code' => 'current.html',
            'entry_status' => 'open',
        ]);
    }
}
