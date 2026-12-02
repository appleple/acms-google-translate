<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Unit;

use Acms\Plugins\GoogleTranslate\GoogleTranslate;
use Acms\Plugins\GoogleTranslate\Tests\Support\FakeTranslationClient;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Google Cloud への通信は、代役のクライアント（FakeTranslationClient）に差し替えて確かめる。
 */
class GoogleTranslateTest extends TestCase
{
    #[Test]
    public function translate_テキストとHTMLを別々のリクエストで翻訳する(): void
    {
        $client = new FakeTranslationClient();
        $translator = new GoogleTranslate($client, 'projects/p/locations/global');
        $translator->setTargetLanguage('en');
        $translator->addText('title', 'こんにちは');
        $translator->addHtml('body', '<p>本文</p>');

        $translator->translate();

        $this->assertCount(2, $client->requests);
        $this->assertSame('text/plain', $client->requests[0]->getMimeType());
        $this->assertSame('text/html', $client->requests[1]->getMimeType());
        $this->assertSame('projects/p/locations/global', $client->requests[0]->getParent());
        $this->assertSame('en', $client->requests[0]->getTargetLanguageCode());
        $this->assertSame('[翻訳]こんにちは', $translator->getText('title'));
        $this->assertSame('[翻訳]<p>本文</p>', $translator->getHtml('body'));
    }

    #[Test]
    public function translate_追加した順に対応するキーで結果を取り出せる(): void
    {
        $translator = new GoogleTranslate(new FakeTranslationClient(), 'parent');
        $translator->setTargetLanguage('en');
        $translator->addText('a', 'A');
        $translator->addText('b', 'B');
        $translator->addHtml('c', '<i>C</i>');
        $translator->addHtml('d', '<b>D</b>');

        $translator->translate();

        $this->assertSame('[翻訳]A', $translator->getText('a'));
        $this->assertSame('[翻訳]B', $translator->getText('b'));
        $this->assertSame('[翻訳]<i>C</i>', $translator->getHtml('c'));
        $this->assertSame('[翻訳]<b>D</b>', $translator->getHtml('d'));
    }

    #[Test]
    public function translate_空文字は翻訳対象に含めずAPIも呼ばない(): void
    {
        $client = new FakeTranslationClient();
        $translator = new GoogleTranslate($client, 'parent');
        $translator->addText('empty', '');
        $translator->addHtml('empty', '');

        $translator->translate();

        $this->assertSame([], $client->requests);
        $this->assertFalse($translator->getText('empty'));
        $this->assertFalse($translator->getHtml('empty'));
    }

    #[Test]
    public function getText_未登録のキーはfalseを返す(): void
    {
        $translator = new GoogleTranslate(new FakeTranslationClient(), 'parent');

        $this->assertFalse($translator->getText('unknown'));
        $this->assertFalse($translator->getHtml('unknown'));
    }

    #[Test]
    public function getText_翻訳前はfalseを返す(): void
    {
        $translator = new GoogleTranslate(new FakeTranslationClient(), 'parent');
        $translator->addText('title', 'こんにちは');
        $translator->addHtml('body', '<p>本文</p>');

        $this->assertFalse($translator->getText('title'));
        $this->assertFalse($translator->getHtml('body'));
    }

    #[Test]
    public function translate_テキストだけのときはテキストのリクエストだけ送る(): void
    {
        $client = new FakeTranslationClient();
        $translator = new GoogleTranslate($client, 'parent');
        $translator->setTargetLanguage('fr');
        $translator->addText('title', 'やあ');

        $translator->translate();

        $this->assertCount(1, $client->requests);
        $this->assertSame('text/plain', $client->requests[0]->getMimeType());
    }
}
