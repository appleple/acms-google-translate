<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Unit;

use Acms\Plugins\GoogleTranslate\Engine;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

final class EngineTest extends TestCase
{
    #[Test]
    #[TestDox('ベース言語は未設定なら ja')]
    public function baseLangCodeDefaultsToJapanese(): void
    {
        $this->assertSame('ja', (new Engine())->getBaseLangCode());
    }

    #[Test]
    #[TestDox('設定したベース言語を返す')]
    public function baseLangCodeCanBeChanged(): void
    {
        $engine = new Engine();
        $engine->setBaseLangCode('en');

        $this->assertSame('en', $engine->getBaseLangCode());
    }

    #[Test]
    #[TestDox('言語コードが空のエントリーはベース言語として組み立てる')]
    public function buildEntryDataFallsBackToBaseLanguage(): void
    {
        $engine = new Engine();
        $engine->setBaseLangCode('en');

        $item = $engine->buildEntryData([
            'entry_id' => '10',
            'entry_blog_id' => '2',
            'base_entry_id' => '10',
            'lang_code' => null,
            'entry_title' => 'title',
            'entry_datetime' => '2026-01-01 00:00:00',
            'entry_posted_datetime' => '2026-01-01 00:00:00',
            'entry_updated_datetime' => '2026-01-01 00:00:00',
        ], [], false);

        $this->assertSame('en', $item['langCode']);
        $this->assertSame(10, $item['id']);
        $this->assertSame(2, $item['blog_id']);
        $this->assertArrayNotHasKey('fields', $item);
    }
}
