<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Acms\Plugins\GoogleTranslate\GET\GoogleTranslate\EntryList;

/**
 * EntryList の protected メソッドを、テストから呼べるようにする。
 *
 * ACMS_GET のコンストラクターは本体の起動処理を伴うため、ReflectionClass::newInstanceWithoutConstructor() で
 * 生成する前提（匿名クラスは new で生成するしかなく、コンストラクターを通ってしまう）。
 */
final class ExposedEntryList extends EntryList
{
    /**
     * 開いているエントリー（本番では定数 EID で決まり、テストごとに変えられない）。
     */
    public ?int $openedEntryId = null;

    protected function getEntryId(): ?int
    {
        return $this->openedEntryId;
    }

    /**
     * @return array{label: string, code: string}
     */
    public function label(string $status): array
    {
        return $this->getStatusLabel($status);
    }

    /**
     * @param array<string, mixed> $lang
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function vars(array $lang, array $entry): array
    {
        return $this->addVars($lang, $entry);
    }

    public function search(int $entryId, int $blogId): mixed
    {
        return $this->searchLocalizationData($entryId, $blogId);
    }

    public function baseBlogId(): mixed
    {
        return $this->getJaBlogId();
    }

    public function baseEntryId(): mixed
    {
        return $this->getJaEntryId();
    }
}
