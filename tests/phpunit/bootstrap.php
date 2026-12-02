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

// このファイルは、定数の定義などの副作用を伴う起動処理そのもの（シンボルの宣言を目的にしない）。
// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

// 未設定だと acmsLink() が「http:///…」のような不正な URL を作る。コアの起動前にホスト名を与える。
$_SERVER['HTTP_HOST'] ??= 'example.test';

// エントリーの複製は、複製したエントリーの所有者へ SUID（ログイン中のユーザー ID）を入れる。
// フレームワークの既定は null で NOT NULL 制約に違反するため、先に定義して、ログイン済みの状態を模す。
define('SUID', 1);
// ログイン中のユーザーの所属ブログ。権限の判定（sessionWith...）は SUID と SBID の両方を見る。
define('SBID', 1);
// 開いているエントリー。表示モジュールや Hook は、これを基準に動く。テストは、この ID のエントリーを作ってから使う
// （フレームワークの乱数の ID は 1,000,000 までなので、重ならない値にする）。
define('EID', 2000000);

require_once __DIR__ . '/../../vendor/ablogcms/testing-framework/bootstrap.php';

// docker-compose.yml は src/ を、本体のプラグイン置き場（ACMS_ROOT/extension/plugins/GoogleTranslate）へも
// マウントする。本体のオートローダーが先に当たると、クラスが「マウント先のパス」から読まれ、
// カバレッジの対象（src/）と食い違う。このリポジトリのオートローダーを先頭に付け直して、常に src/ から読ませる。
foreach (\Composer\Autoload\ClassLoader::getRegisteredLoaders() as $vendorDir => $loader) {
    if (realpath($vendorDir) === realpath(__DIR__ . '/../../vendor')) {
        $loader->unregister();
        $loader->register(true);
    }
}

$runtimeAutoload = __DIR__ . '/../../src/vendor/autoload.php';
if (is_file($runtimeAutoload)) {
    require_once $runtimeAutoload;
} else {
    fwrite(STDERR, "[GoogleTranslate tests] ランタイム依存が未インストールです: {$runtimeAutoload}\n");
    fwrite(STDERR, "[GoogleTranslate tests] 先に `composer install --working-dir=src` を実行してください。\n");
}

// プラグインのテーブルは acms-create-database（本体のスキーマのみ）では作られないため、統合テストの前に
// 作成する。DDL は暗黙コミットを起こしてテストごとのロールバックを壊すので、テスト開始前に一度だけ行う。
\Acms\Plugins\GoogleTranslate\Tests\Support\PluginSchema::ensureInstalled();
