<?php

declare(strict_types=1);

/**
 * 图片检测示例：URL 与 Base64 两种传参。
 *
 * 跑法：
 *   composer install
 *   export AIGC_DETECT_API_KEY=sk-zq-xxxx   # Windows: set / $env:
 *   php examples/detect_image.php https://example.com/a.png
 *   php examples/detect_image.php ./local.png
 */

require __DIR__ . '/../vendor/autoload.php';

use Sbnew\AigcDetect\Client;

$apiKey = getenv('AIGC_DETECT_API_KEY');
if ($apiKey === false || $apiKey === '') {
    fwrite(STDERR, "请先设置环境变量 AIGC_DETECT_API_KEY\n");
    exit(1);
}

$target = $argv[1] ?? '';
if ($target === '') {
    fwrite(STDERR, "用法: php examples/detect_image.php <图片 URL 或本地路径>\n");
    exit(1);
}

$client = new Client($apiKey);

if (preg_match('#^https?://#i', $target) === 1) {
    $task = $client->detectImage(['imageUrl' => $target]);
} else {
    $raw = file_get_contents($target);
    if ($raw === false) {
        fwrite(STDERR, "读取本地图片失败: {$target}\n");
        exit(1);
    }
    $task = $client->detectImage(['imageBase64' => base64_encode($raw)]);
}

printf("task_id:      %s\n", $task->taskId);
printf("扣费:         %s 元\n", $task->cost);
printf("AI 生成置信度: %s\n", $task->imageResult()->confidence);
