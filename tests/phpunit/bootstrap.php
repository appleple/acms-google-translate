<?php

/**
 * PHPUnit 用ブートストラップ。
 *
 * ablogcms/testing-framework の共有ブートストラップが a-blog cms 本体（ACMS_ROOT。phpunit.xml で指定）を
 * 起動し、コアのオートロード・定数・Application コンテナを用意する。その上で、配布物として src/vendor に
 * 同梱される実行時依存（google/cloud-translate 等）を、実行時と同じ経路で読み込む。
 *
 * プラグイン本体のクラス（Acms\Plugins\GoogleTranslate\...）は composer の PSR-4（autoload）で解決される。
 */

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/ablogcms/testing-framework/bootstrap.php';

$runtimeAutoload = __DIR__ . '/../../src/vendor/autoload.php';
if (is_file($runtimeAutoload)) {
    require_once $runtimeAutoload;
} else {
    fwrite(STDERR, "[GoogleTranslate tests] ランタイム依存が未インストールです: {$runtimeAutoload}\n");
    fwrite(STDERR, "[GoogleTranslate tests] 先に `composer install --working-dir=src` を実行してください。\n");
}
