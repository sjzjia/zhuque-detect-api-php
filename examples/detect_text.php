<?php

declare(strict_types=1);

/**
 * 文本检测示例：三分类分段标注 + 标签占比。
 *
 * 跑法：
 *   composer install
 *   export AIGC_DETECT_API_KEY=sk-zq-xxxx   # Windows: set / $env:
 *   php examples/detect_text.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Sbnew\AigcDetect\Client;

$text = "大模型的输出有一个典型特征：句式均匀、缺少具体细节。\n"
    . "而这一段是人随手写的——今天早上出门的时候，楼下的猫又蹲在快递柜上面，\n"
    . "看见我也不跑，就那么看着，好像我欠它一条小鱼干。";

$apiKey = getenv('AIGC_DETECT_API_KEY');
if ($apiKey === false || $apiKey === '') {
    fwrite(STDERR, "请先设置环境变量 AIGC_DETECT_API_KEY\n");
    exit(1);
}

$client = new Client($apiKey);

// isMerge=false 得到细分段：每段独立置信度，落在 segmentLabels
$task = $client->detectText($text, ['isMerge' => false]);
$result = $task->textResult();

printf("task_id:          %s\n", $task->taskId);
printf("扣费:             %s 元\n", $task->cost);
printf("整体置信度:       softmax=%s  ratio=%s\n", $result->softmaxConfidence, $result->ratioConfidence);
printf("标签占比:         %s\n", json_encode($result->labelsRatio, JSON_UNESCAPED_UNICODE));
printf("AI（含疑似）合计: %.0f%%\n", $result->aiRatio() * 100);
echo str_repeat('-', 50), "\n";

foreach ($result->segmentLabels as $segment) {
    // position 是 [start, length]，第二项是段长不是结束下标
    $original = mb_substr($text, $segment->start(), $segment->length(), 'UTF-8');
    printf("  [%s conf=%.2f] %s\n", $segment->labelName(), $segment->conf, $original);
}
