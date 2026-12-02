<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Google\Cloud\Translate\V3\TranslateTextRequest;
use Google\Cloud\Translate\V3\TranslateTextResponse;
use Google\Cloud\Translate\V3\Translation;

/**
 * Google Cloud の TranslationServiceClient の代役。
 *
 * 通信せずに、受け取ったリクエストを記録し、各文を「[翻訳]原文」に置き換えて返す。
 */
final class FakeTranslationClient
{
    /** @var list<TranslateTextRequest> */
    public array $requests = [];

    public function translateText(TranslateTextRequest $request): TranslateTextResponse
    {
        $this->requests[] = $request;
        $translations = [];
        foreach ($request->getContents() as $content) {
            $translation = new Translation();
            $translation->setTranslatedText('[翻訳]' . $content);
            $translations[] = $translation;
        }
        $response = new TranslateTextResponse();
        $response->setTranslations($translations);
        return $response;
    }
}
