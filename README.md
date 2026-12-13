<div align="center">

# aigc-detect

**AIGC 检测 API 的 PHP SDK —— 文本 / 图片 AI 生成内容检测**

提交 · 幂等重试 · 自动轮询 · 结果解析 · 错误分类，几行代码拿到检测结果

[![PHP](https://img.shields.io/badge/PHP-7.4+-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Packagist](https://img.shields.io/badge/Packagist-sbnew%2Faigc--detect-F28D1A?style=flat-square&logo=packagist&logoColor=white)](https://packagist.org/packages/sbnew/aigc-detect)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow?style=flat-square)](LICENSE)

[官网与在线体验](https://sbnew.top) · [接口文档](https://sbnew.top/docs) · [获取 API Key](https://sbnew.top/console/keys)

</div>

## 这是什么

这是 [sbnew.top](https://sbnew.top) 提供的 AIGC 检测 API 的 PHP 客户端。它把「提交检测 → 轮询结果」的异步流程、幂等重试与错误处理封装好，你只需要关心检测结果本身：

- **AI 文本检测**：三分类逐段标注（人工 / AI / 疑似 AI），返回整体置信度与每段在原文中的位置
- **AI 图片检测**：返回 AI 生成置信度，支持公网 URL 与 Base64 两种传参

> **声明**：本 SDK 对接的是 [sbnew.top](https://sbnew.top) 的第三方接口服务。该服务不是腾讯官方产品，也不代表腾讯；它基于腾讯云 EdgeOne（Makers Model Pro AI 网关）接入的朱雀 AIGC 检测能力，在其之上实现了 API Key 鉴权、异步任务队列、按量计费与用量查询。

## 安装

```bash
composer require sbnew/aigc-detect
```

要求 PHP 7.4+，依赖 `ext-curl` 与 `ext-json`（PHP 8 默认都带），无第三方运行时依赖。

## 快速开始

先到 [控制台 - API 密钥](https://sbnew.top/console/keys) 创建一个 Key（形如 `sk-zq-xxxx`），注册即有体验金：

```php
use Sbnew\AigcDetect\Client;

$client = new Client('sk-zq-xxxx');

// 文本检测：isMerge=false 得到细分段（每段独立置信度）
$task = $client->detectText('把待检测的文本粘在这里，支持中英文混排。', ['isMerge' => false]);
$result = $task->textResult();

echo '整体 AI 置信度: ', $result->softmaxConfidence, PHP_EOL;
echo '标签占比: ', json_encode($result->labelsRatio, JSON_UNESCAPED_UNICODE), PHP_EOL;
// {"0":0.3,"1":0.55,"2":0.15}
foreach ($result->segmentLabels as $segment) {
    echo '[', $segment->labelName(), '] ', $segment->text, PHP_EOL; // [人工] / [AI] / [疑似AI]
}

// 图片检测：URL 或 Base64 二选一
$task = $client->detectImage(['imageUrl' => 'https://example.com/a.png']);
echo $task->imageResult()->confidence; // AI 生成置信度
```

`detectText` / `detectImage` 默认会**自动轮询直到出结果**，不用自己写 while 循环。需要自行控制节奏时：

```php
$task = $client->submitText('文本');              // 只提交，立即返回
$latest = $client->getTask($task->taskId);        // 幂等查询，可无限次
$done = $client->waitForTask($task->taskId);      // 或交给 SDK 等到终态
```

## 返回字段怎么读

### labelsRatio（标签占比）

三分类，键是**字符串**数字：`"0"` 人工、`"1"` AI、`"2"` 疑似 AI，值相加为 1。**实际出现哪几个键取决于本次检测命中了哪些标签**——可能只有两个键，不要写死取值逻辑，遍历即可。`$result->aiRatio()` 已经帮你把 `"1"` 与 `"2"` 合计好（缺失的键按 0 计）。

### segmentLabels（分段标注）

`position` 是 `[start, length]`：第一项是段落在全文中的起始位置（按 Unicode 字符计），**第二项是段长而不是结束下标**。已经封装成 `start()` / `length()`：

```php
$original = mb_substr($fullText, $segment->start(), $segment->length(), 'UTF-8');
```

### softmaxConfidence 与 ratioConfidence

都是整体置信度但口径不同：前者是模型对整篇的分类输出，后者与分段标签占比相关。两者明显不一致时，通常说明文本里人工与 AI 内容混杂。上游未公开这两个值的具体计算方式，请以返回值为准，不要当作精确统计公式。

## 幂等与扣费（重要）

两个提交接口**提交即扣费**（按量：文本按千字、图片按张，见[价格](https://sbnew.top/#pricing)）。SDK 的保护机制：

- 每次提交自动生成 `Idempotency-Key`，**网络超时自动重试时复用同一个 Key**，服务端会返回同一个任务，不会重复扣费
- 轮询超时抛出的 `TaskTimeoutException` 任务并没有丢——拿 `getTaskId()` 稍后继续 `getTask()` 即可，**不要重新提交**
- 换内容检测时让 Key 换新的（不传即自动生成）；复用旧 Key 会直接返回上一次的任务
- `cost` 保持十进制字符串（如 `"0.0100"`），不转 float，避免误差影响对账

## 错误处理

```php
use Sbnew\AigcDetect\Exception\AigcDetectException;
use Sbnew\AigcDetect\Exception\InsufficientBalanceException;
use Sbnew\AigcDetect\Exception\RateLimitException;
use Sbnew\AigcDetect\Exception\TaskFailedException;
use Sbnew\AigcDetect\Exception\TaskTimeoutException;

try {
    $task = $client->detectText('文本');
} catch (InsufficientBalanceException $e) {   // 402 余额不足（未产生任务）
    // 去充值
} catch (RateLimitException $e) {              // 429 触发限流配额
    // 稍后重试
} catch (TaskFailedException $e) {             // 任务终态 failed（服务端按规则处理退款）
    echo $e->getTaskId(), ' ', $e->getErrorCode(); // 如 "timeout"
} catch (TaskTimeoutException $e) {            // 轮询超时（任务未丢，继续查询即可）
    $client->getTask($e->getTaskId());
} catch (AigcDetectException $e) {             // 其余错误（400/401/403/404/5xx）
    echo $e->getErrorCode(), ' ', $e->getHttpStatus(), ' ', $e->getMessage();
}
```

任务失败默认抛异常；想拿到失败任务对象自己处理，传 `['raiseOnFailure' => false]`。

业务错误码放在 `getErrorCode()` 里，**没有占用 PHP `Exception` 自带的 `getCode()`**（那个语义上是 int）。

## API 一览

| 方法 | 对应接口 | 说明 |
|---|---|---|
| `detectText($text, ['isMerge' => false])` | `POST /v1/text/classify` | 提交 + 自动等待 |
| `detectImage(['imageUrl' => ..., 'imageBase64' => ...])` | `POST /v1/image/classify` | 提交 + 自动等待 |
| `submitText` / `submitImage` | 同上 | 只提交不等待 |
| `getTask($taskId)` | `GET /v1/tasks/{id}` | 查询状态与结果 |
| `waitForTask($taskId)` | — | 轮询到终态 |
| `listUsage($limit, $offset)` | `GET /v1/usage` | 分页调用记录（含 total） |
| `getPricing()` | `GET /v1/pricing` | 当前计价规则 |

文本上限 20000 字符（按 Unicode 字符计）；图片需 >300×300 像素、≤10MB（jpg/png/webp）。

## 配置项

```php
$client = new Client('sk-zq-xxxx', [
    'baseUrl' => 'https://sbnew.top', // 自建 / 私有部署时改这里
    'timeout' => 30.0,                // 单次请求超时（秒）
    'pollInterval' => 2.0,            // 轮询间隔（秒）
    'maxPollTime' => 180.0,           // 单次等待上限（秒）
]);
```

Laravel / ThinkPHP 等框架里可以直接放进容器单例；`transport` 选项允许替换 cURL 实现（接管代理、接入 Guzzle、测试打桩）：

```php
$client = new Client('sk-zq-xxxx', [
    'transport' => function (string $method, string $url, array $headers, ?string $body): array {
        return ['status' => 200, 'body' => '{"code":"ok","data":{...}}'];
    },
]);
```

## 本地开发

```bash
git clone https://github.com/sjzjia/zhuque-detect-api-php.git
cd zhuque-detect-api-php
composer install
composer test   # 单元测试，用注入的 transport 打桩，不访问真实接口
```

## License

[MIT](LICENSE)
