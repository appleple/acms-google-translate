<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Acms\Services\Facades\Config;
use Acms\Services\Facades\Database as DB;

/**
 * プラグインのテーブルを、本体のテスト用データベースへ作成する。
 */
final class PluginSchema
{
    private const TABLES = ['google_translate_blog', 'google_translate_entry'];

    public static function ensureInstalled(): void
    {
        $pluginRoot = dirname(__DIR__, 3) . '/src';
        $tablesData = self::parse($pluginRoot . '/schema/db-schema.yaml');
        $indexData = self::parse($pluginRoot . '/schema/db-index.yaml');

        foreach (self::TABLES as $table) {
            $fullName = DB_PREFIX . $table;
            if (self::exists($fullName)) {
                continue;
            }
            dbCreateTables($fullName, $tablesData[$fullName], $indexData[$fullName] ?? null);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function parse(string $path): array
    {
        $yaml = preg_replace('/%{PREFIX}/', DB_PREFIX, (string)file_get_contents($path));
        $data = Config::yamlParse((string)$yaml);
        if (!is_array($data)) {
            return [];
        }
        unset($data[0]);

        return $data;
    }

    private static function exists(string $table): bool
    {
        $rows = DB::query("SHOW TABLES LIKE '" . $table . "'", 'all');

        return is_array($rows) && count($rows) > 0;
    }
}
