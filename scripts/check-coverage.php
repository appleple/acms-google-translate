<?php

/**
 * PHPUnit の clover 形式のカバレッジ（行）が、しきい値以上かを検査する。
 *
 * 使い方: php scripts/check-coverage.php <clover.xml> <しきい値（%）>
 *
 * Why not PHPUnit 側のしきい値に任せない: PHPUnit 10 には、カバレッジが下回ったら失敗にする
 * 標準の設定が無いため、clover の集計を読んで終了コードで知らせる。
 */

declare(strict_types=1);

if ($argc !== 3 || !is_numeric($argv[2])) {
    fwrite(STDERR, "usage: php scripts/check-coverage.php <clover.xml> <threshold-percent>\n");
    exit(2);
}

[, $path, $threshold] = $argv;
if (!is_file($path)) {
    fwrite(STDERR, "clover ファイルが見つかりません: {$path}\n");
    exit(2);
}

$xml = simplexml_load_file($path);
if ($xml === false || !isset($xml->project->metrics)) {
    fwrite(STDERR, "clover ファイルを読めません: {$path}\n");
    exit(2);
}

$metrics = $xml->project->metrics;
$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
if ($statements === 0) {
    fwrite(STDERR, "計測対象の行がありません（カバレッジの対象が空です）\n");
    exit(2);
}

$percent = $covered / $statements * 100;
printf("行カバレッジ: %.2f%% (%d/%d)、しきい値: %s%%\n", $percent, $covered, $statements, $threshold);

if ($percent < (float) $threshold) {
    fwrite(STDERR, "カバレッジがしきい値を下回っています\n");
    exit(1);
}
