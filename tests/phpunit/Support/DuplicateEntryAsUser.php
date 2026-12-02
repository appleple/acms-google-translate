<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Support;

use Acms\Plugins\GoogleTranslate\DuplicateEntry;

/**
 * 指定したユーザーがログインしている状態の DuplicateEntry。
 *
 * ログイン中のユーザーは本番では定数 SUID で決まり、テストごとに変えられない。
 */
final class DuplicateEntryAsUser extends DuplicateEntry
{
    public function __construct(private readonly int $loggedInUserId)
    {
        parent::__construct();
    }

    protected function getUserId(): int
    {
        return $this->loggedInUserId;
    }
}
