<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Unit\POST;

use Acms\Plugins\GoogleTranslate\GoogleTranslate;
use Acms\Plugins\GoogleTranslate\POST\GoogleTranslate\CreateEntry;
use Acms\Plugins\GoogleTranslate\Tests\Support\FakeTranslationClient;
use Acms\Services\Unit\Models\BlockEditor;
use Acms\Services\Unit\Models\File;
use Acms\Services\Unit\Models\Html;
use Acms\Services\Unit\Models\Image;
use Acms\Services\Unit\Models\Media;
use Acms\Services\Unit\Models\Table;
use Acms\Services\Unit\Models\Text;
use Acms\Services\Unit\UnitCollection;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CreateEntry のうち、DB・セッションに触れない部分（テキストの整形とユニットの翻訳の出し入れ）。
 */
class CreateEntryTest extends TestCase
{
    private function handler(): object
    {
        return new class extends CreateEntry {
            public function format(string $tag): string
            {
                return $this->getTextUnitFormat($tag);
            }

            public function escape(string $text): string
            {
                return $this->newLineEscape($text);
            }

            public function unescape(string $text): string
            {
                return $this->newLineUnEscape($text);
            }

            public function collect(UnitCollection $units, GoogleTranslate $translator): void
            {
                $this->addToTranslationUnits($units, $translator);
            }

            public function apply(UnitCollection $units, GoogleTranslate $translator): void
            {
                $this->getTranslationUnits($units, $translator);
            }
        };
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textFormats(): iterable
    {
        yield 'pre は翻訳しない' => ['pre', 'none'];
        yield 'none は HTML' => ['none', 'html'];
        yield 'wysiwyg は HTML' => ['wysiwyg', 'html'];
        yield 'p は HTML' => ['p', 'html'];
        yield '見出しはテキスト' => ['h2', 'text'];
        yield '空はテキスト' => ['', 'text'];
    }

    #[Test]
    #[DataProvider('textFormats')]
    public function getTextUnitFormat_タグから翻訳の形式を決める(string $tag, string $expected): void
    {
        $this->assertSame($expected, $this->handler()->format($tag));
    }

    #[Test]
    public function newLineEscape_改行を翻訳で壊れないタグにして元へ戻せる(): void
    {
        $handler = $this->handler();
        $escaped = $handler->escape("一行目\r\n二行目\n三行目\r四行目");

        $this->assertSame(
            '一行目<br class="google-translate-br">二行目'
                . '<br class="google-translate-br">三行目<br class="google-translate-br">四行目',
            $escaped
        );
        $this->assertSame("一行目" . PHP_EOL . "二行目" . PHP_EOL . "三行目" . PHP_EOL . "四行目", $handler->unescape($escaped));
    }

    private function text(string $text, string $tag): Text
    {
        $unit = new Text();
        $unit->setField1($text);
        $unit->setField2($tag);
        return $unit;
    }

    #[Test]
    public function ユニットの文言を集めて翻訳し、種類ごとの項目へ書き戻す(): void
    {
        $blockEditor = new BlockEditor();
        $blockEditor->setField1('<p>ブロック</p>');
        $html = $this->text("上\n下", 'p');
        $plain = $this->text('見出し', 'h2');
        $pre = $this->text('コード', 'pre');
        $table = new Table();
        $table->setField1('<table></table>');
        $media = new Media();
        $media->setField2('メディア説明');
        $media->setField3('メディア代替');
        $image = new Image();
        $image->setField1('画像説明');
        $image->setField4('画像代替');
        $file = new File();
        $file->setField1('ファイル説明');
        $other = new Html();
        $other->setField1('<b>対象外</b>');
        $units = new UnitCollection([$blockEditor, $html, $plain, $pre, $table, $media, $image, $file, $other]);
        $translator = new GoogleTranslate(new FakeTranslationClient(), 'parent');
        $translator->setTargetLanguage('en');
        $handler = $this->handler();

        $handler->collect($units, $translator);
        $translator->translate();
        $handler->apply($units, $translator);

        $this->assertSame('[翻訳]<p>ブロック</p>', $blockEditor->getField1());
        $this->assertSame('[翻訳]上' . PHP_EOL . '下', $html->getField1());
        $this->assertSame('[翻訳]見出し', $plain->getField1());
        $this->assertSame('コード', $pre->getField1());
        $this->assertSame('[翻訳]<table></table>', $table->getField1());
        $this->assertSame('[翻訳]メディア説明', $media->getField2());
        $this->assertSame('[翻訳]メディア代替', $media->getField3());
        $this->assertSame('[翻訳]画像説明', $image->getField1());
        $this->assertSame('[翻訳]画像代替', $image->getField4());
        $this->assertSame('[翻訳]ファイル説明', $file->getField1());
        $this->assertSame('<b>対象外</b>', $other->getField1());
    }
}
