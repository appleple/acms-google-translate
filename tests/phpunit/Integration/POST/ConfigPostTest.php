<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Integration\POST;

use Acms\Plugins\GoogleTranslate\POST\GoogleTranslate\Config;
use Acms\Plugins\GoogleTranslate\Tests\Support\ForgetsConfigCache;
use Acms\Services\Facades\Database as DB;
use Acms\TestingFramework\DatabaseTestCase;
use Acms\TestingFramework\Seeder\BlogSeeder;
use Field_Validation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use SQL;

/**
 * 設定画面の保存（post）。管理者として扱い、フォームの送信内容を与えて確かめる。
 */
final class ConfigPostTest extends DatabaseTestCase
{
    use ForgetsConfigCache;

    private int $englishBlogId;

    protected function setUpDatabase(): void
    {
        $this->englishBlogId = BlogSeeder::seed(['blog_name' => 'en']);
    }

    /**
     * @param array<string, mixed> $post
     */
    private function handler(array $post): Config
    {
        $app = \App::getInstance();
        $postParameter = &$app->getPostParameter();
        $postParameter = new Field_Validation();
        foreach ($post as $key => $value) {
            $postParameter->set($key, $value);
        }
        // 管理者かどうかの判定はログイン中のユーザーの定数（SUID / SBID）に依存し、テストごとに変えられないため、許可する
        $handler = new class extends Config {
            protected function isAdministrator(): bool
            {
                return true;
            }
        };
        $handler->Post = $postParameter;
        $reflection = new \ReflectionClass(\ACMS_POST::class);
        foreach (['errors', 'messages', 'systemErrors'] as $property) {
            $reflection->getProperty($property)->setValue($handler, new Field_Validation());
        }
        return $handler;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        $sql = SQL::newSelect('google_translate_blog');
        $sql->addWhereOpr('base_blog_id', BID);
        return DB::query($sql->get(dsn()), 'all');
    }

    #[Test]
    #[TestDox('入力が正しければ、関連ブログとコンフィグを保存する')]
    public function savesConfig(): void
    {
        $handler = $this->handler([
            'field' => ['google_translate_relation_bid', 'google_translate_lang_label', 'google_translate_lang_code'],
            'google_translate_relation_bid' => [(string)$this->englishBlogId],
            'google_translate_lang_label' => ['English'],
            'google_translate_lang_code' => ['en'],
            'config' => ['google_translate_create_category'],
            'google_translate_create_category' => 'create',
        ]);

        $handler->post();

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('en', $rows[0]['lang_code']);
    }

    #[Test]
    #[TestDox('検証に失敗すれば、保存しない')]
    public function rejectsInvalidInput(): void
    {
        $handler = $this->handler([
            'field' => ['google_translate_relation_bid', 'google_translate_lang_label', 'google_translate_lang_code'],
            'google_translate_relation_bid' => [(string)$this->englishBlogId],
            'google_translate_lang_label' => ['English'],
            'google_translate_lang_code' => ['en'],
            'config' => ['google_translate_create_category'],
            'google_translate_create_category' => '',
            'google_translate_create_category:v#required' => 'true',
        ]);

        $handler->post();

        $this->assertSame([], $this->rows());
    }
}
