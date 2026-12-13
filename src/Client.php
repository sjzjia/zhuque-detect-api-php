<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

use InvalidArgumentException;
use Sbnew\AigcDetect\Exception\AigcDetectException;
use Sbnew\AigcDetect\Exception\Errors;
use Sbnew\AigcDetect\Exception\NetworkException;
use Sbnew\AigcDetect\Exception\TaskFailedException;
use Sbnew\AigcDetect\Exception\TaskTimeoutException;

/**
 * 客户端：提交、幂等重试、轮询与查询。
 *
 * ```php
 * $client = new Sbnew\AigcDetect\Client('sk-zq-xxxx');
 * $task = $client->detectText('待检测的文本', ['isMerge' => false]);
 * $result = $task->textResult();
 * echo $result->softmaxConfidence, $result->aiRatio();
 * ```
 *
 * 两个提交接口（detectText / detectImage）默认内置完整流程：
 *
 * 1. 自动生成 Idempotency-Key（提交即扣费，网络重试复用同一个 Key，
 *    服务端据此去重、不会重复扣费）；
 * 2. 提交成功后自动轮询，直到 succeeded / failed，无需手写循环；
 * 3. 任务失败时抛 TaskFailedException（可关），轮询超时抛 TaskTimeoutException
 *    （任务不丢，可继续查）。
 *
 * 需要自行控制轮询节奏时，用 submitText / submitImage + getTask。
 */
final class Client
{
    public const DEFAULT_BASE_URL = 'https://sbnew.top';
    public const DEFAULT_TIMEOUT = 30.0;
    public const DEFAULT_POLL_INTERVAL = 2.0;
    public const DEFAULT_MAX_POLL_TIME = 180.0;

    /** 提交请求的网络层重试次数（幂等键不变，服务端不会重复扣费）。 */
    private const SUBMIT_RETRIES = 2;
    private const USER_AGENT = 'aigc-detect-php/0.1.0';

    private string $apiKey;

    private string $baseUrl;

    private float $timeout;

    private float $pollInterval;

    private float $maxPollTime;

    /**
     * 传输层实现：function (string $method, string $url, array $headers, ?string $body): array{status:int, body:string}
     *
     * 默认用 cURL；只有需要接管代理 / 测试打桩时才需要替换。
     *
     * @var callable
     */
    private $transport;

    /**
     * @param string               $apiKey  控制台创建的 API Key，形如 sk-zq-xxxx
     * @param array<string, mixed> $options baseUrl / timeout / pollInterval / maxPollTime / transport
     */
    public function __construct(string $apiKey, array $options = [])
    {
        if (trim($apiKey) === '') {
            throw new InvalidArgumentException('apiKey 不能为空：在控制台「API 密钥」页创建');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim((string) ($options['baseUrl'] ?? self::DEFAULT_BASE_URL), '/');
        $this->timeout = (float) ($options['timeout'] ?? self::DEFAULT_TIMEOUT);
        $this->pollInterval = (float) ($options['pollInterval'] ?? self::DEFAULT_POLL_INTERVAL);
        $this->maxPollTime = (float) ($options['maxPollTime'] ?? self::DEFAULT_MAX_POLL_TIME);

        $transport = $options['transport'] ?? null;
        if ($transport !== null && !is_callable($transport)) {
            throw new InvalidArgumentException('transport 必须是可调用对象');
        }
        $this->transport = $transport ?? $this->defaultTransport();
    }

    // ------------------------------------------------------------------
    // 高层 API：提交 + 自动等待
    // ------------------------------------------------------------------

    /**
     * 提交文本检测并等待结果（默认）。
     *
     * @param string               $text    待检测文本，上限 20000 字符（按 Unicode 字符计）
     * @param array<string, mixed> $options isMerge / idempotencyKey / wait / raiseOnFailure / maxPollTime
     *
     * isMerge 语义容易记反——**false 才是细分段**（每段独立置信度，落在
     * segmentLabels）；不传或 true 走上游默认的粗粒度合并。
     *
     * @throws \Sbnew\AigcDetect\Exception\ValidationException         文本为空或超长（未扣费）
     * @throws \Sbnew\AigcDetect\Exception\InsufficientBalanceException 余额不足（未扣费）
     * @throws TaskFailedException                                     任务终态 failed
     * @throws TaskTimeoutException                                    等待超时（任务不丢，继续 getTask）
     */
    public function detectText(string $text, array $options = []): Task
    {
        $task = $this->submitText($text, $options);
        if (!(bool) ($options['wait'] ?? true)) {
            return $task;
        }

        return $this->waitForTask($task->taskId, $options);
    }

    /**
     * 提交图片检测并等待结果（默认）。
     *
     * @param array<string, mixed> $options imageUrl 或 imageBase64（二选一），
     *                                      以及 idempotencyKey / wait / raiseOnFailure / maxPollTime
     */
    public function detectImage(array $options = []): Task
    {
        $task = $this->submitImage($options);
        if (!(bool) ($options['wait'] ?? true)) {
            return $task;
        }

        return $this->waitForTask($task->taskId, $options);
    }

    // ------------------------------------------------------------------
    // 低层 API：只提交 / 只查询 / 只等待
    // ------------------------------------------------------------------

    /**
     * 提交文本检测，立即返回 pending / running 状态的 Task，不等待结果。
     *
     * @param array<string, mixed> $options isMerge / idempotencyKey
     */
    public function submitText(string $text, array $options = []): Task
    {
        $body = ['text' => $text];
        if (array_key_exists('isMerge', $options) && $options['isMerge'] !== null) {
            $body['is_merge'] = (bool) $options['isMerge'];
        }

        return $this->submit('/v1/text/classify', $body, $this->stringOption($options, 'idempotencyKey'));
    }

    /**
     * 提交图片检测，立即返回 Task，不等待结果。imageUrl / imageBase64 二选一。
     *
     * @param array<string, mixed> $options imageUrl / imageBase64 / idempotencyKey
     */
    public function submitImage(array $options = []): Task
    {
        $imageUrl = $this->stringOption($options, 'imageUrl');
        $imageBase64 = $this->stringOption($options, 'imageBase64');

        if (($imageUrl === null) === ($imageBase64 === null)) {
            throw new InvalidArgumentException('imageUrl 与 imageBase64 必须二选一');
        }

        $body = $imageUrl !== null ? ['image_url' => $imageUrl] : ['image_base64' => $imageBase64];

        return $this->submit('/v1/image/classify', $body, $this->stringOption($options, 'idempotencyKey'));
    }

    /** 查询单个任务的当前状态与结果。幂等 GET，可无限次调用。 */
    public function getTask(string $taskId): Task
    {
        if (trim($taskId) === '') {
            throw new InvalidArgumentException('taskId 不能为空');
        }

        return Task::fromArray($this->request('GET', '/v1/tasks/' . rawurlencode($taskId)));
    }

    /**
     * 轮询任务直到终态。
     *
     * 失败任务默认抛 TaskFailedException；raiseOnFailure=false 时返回
     * status="failed" 的 Task，由调用方自行处理。
     *
     * @param array<string, mixed> $options maxPollTime / raiseOnFailure
     */
    public function waitForTask(string $taskId, array $options = []): Task
    {
        $budget = isset($options['maxPollTime']) ? (float) $options['maxPollTime'] : $this->maxPollTime;
        $raiseOnFailure = (bool) ($options['raiseOnFailure'] ?? true);
        $started = microtime(true);

        while (true) {
            $task = $this->getTask($taskId);
            if ($task->isDone()) {
                if ($task->isFailed() && $raiseOnFailure) {
                    $code = $task->errorCode ?? '';
                    throw new TaskFailedException(
                        sprintf('任务 %s 失败：%s %s', $taskId, $code, (string) ($task->errorMsg ?? '')),
                        $code,
                        $taskId
                    );
                }

                return $task;
            }

            $elapsed = microtime(true) - $started;
            if ($elapsed >= $budget) {
                throw new TaskTimeoutException($taskId, $elapsed);
            }

            usleep((int) round($this->pollInterval * 1000000));
        }
    }

    /** 分页查询调用记录，响应含 total（判断有没有下一页不要靠数条数）。 */
    public function listUsage(int $limit = 20, int $offset = 0): UsagePage
    {
        return UsagePage::fromArray($this->request('GET', '/v1/usage', null, [
            'limit' => $limit,
            'offset' => $offset,
        ]));
    }

    /**
     * 查询当前计价规则（公开接口，Key 无效也能调用）。
     *
     * @return PricingRule[]
     */
    public function getPricing(): array
    {
        $data = $this->request('GET', '/v1/pricing');
        $rules = [];
        foreach ((array) $data as $item) {
            if (is_array($item)) {
                $rules[] = PricingRule::fromArray($item);
            }
        }

        return $rules;
    }

    // ------------------------------------------------------------------
    // 内部实现
    // ------------------------------------------------------------------

    /**
     * 带网络重试的提交：重试复用同一 Idempotency-Key，服务端返回同一任务。
     *
     * 只有超时 / 连接失败会重试——请求确实没有到达或没有得到响应，幂等键才能兜底。
     * HTTP 4xx/5xx 是服务端的明确答复，重试没有意义。
     *
     * @param array<string, mixed> $body
     */
    private function submit(string $path, array $body, ?string $idempotencyKey): Task
    {
        $key = ($idempotencyKey !== null && $idempotencyKey !== '')
            ? $idempotencyKey
            : 'php-' . bin2hex(random_bytes(16));

        $lastError = null;
        for ($attempt = 0; $attempt <= self::SUBMIT_RETRIES; $attempt++) {
            try {
                $data = $this->request('POST', $path, $body, null, ['Idempotency-Key' => $key]);

                return Task::fromArray($data);
            } catch (NetworkException $error) {
                $lastError = $error;
                usleep(500000);
            }
        }

        throw new AigcDetectException(sprintf(
            '提交失败（已重试 %d 次）：%s',
            self::SUBMIT_RETRIES,
            $lastError !== null ? $lastError->getMessage() : ''
        ));
    }

    /**
     * 发请求并解包统一响应体 {code, message, data}。
     *
     * 成功（code === "ok"）返回 data；否则按 HTTP 状态码映射异常。
     * 带错误响应的 HTTP 状态由服务端保证与 code 一致，但这里以响应体为准解析，
     * 避免个别网关把 4xx/5xx 改写成自己的 HTML 错误页时误判成功。
     *
     * @param array<string, mixed>|null  $body
     * @param array<string, scalar>|null $query
     * @param array<string, string>      $headers
     *
     * @return mixed
     */
    private function request(string $method, string $path, ?array $body = null, ?array $query = null, array $headers = [])
    {
        $url = $this->baseUrl . $path;
        if ($query !== null && $query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $requestHeaders = array_merge([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json; charset=utf-8',
            'Accept' => 'application/json',
            'User-Agent' => self::USER_AGENT,
        ], $headers);

        $payload = $body === null
            ? null
            : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = ($this->transport)($method, $url, $requestHeaders, $payload);
        $status = (int) ($response['status'] ?? 0);
        $raw = (string) ($response['body'] ?? '');

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            if ($this->isOk($status)) {
                throw new AigcDetectException(sprintf('响应不是合法 JSON（HTTP %d）', $status), '', $status);
            }

            throw Errors::fromHttp($status, 'bad_gateway', substr($raw, 0, 200));
        }

        $code = isset($decoded['code']) ? (string) $decoded['code'] : '';
        if ($code === 'ok') {
            return $decoded['data'] ?? [];
        }

        $message = isset($decoded['message']) ? (string) $decoded['message'] : '';
        if ($this->isOk($status)) {
            // HTTP 200 但 code !== ok：异常状态，不要吞
            throw new AigcDetectException($message !== '' ? $message : '请求失败', $code, $status);
        }

        throw Errors::fromHttp($status, $code, $message);
    }

    private function isOk(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    /**
     * 默认传输层：cURL。
     *
     * @return callable
     */
    private function defaultTransport(): callable
    {
        return function (string $method, string $url, array $headers, ?string $body): array {
            $handle = curl_init($url);
            if ($handle === false) {
                throw new NetworkException('网络错误：cURL 初始化失败');
            }

            $headerLines = [];
            foreach ($headers as $name => $value) {
                $headerLines[] = $name . ': ' . $value;
            }

            $timeoutMs = (int) round($this->timeout * 1000);
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headerLines,
                CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
                CURLOPT_TIMEOUT_MS => $timeoutMs,
            ]);
            if ($body !== null) {
                curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
            }

            $raw = curl_exec($handle);
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);

            if ($raw === false || $errno !== 0) {
                throw new NetworkException('网络错误：' . ($error !== '' ? $error : '请求失败'));
            }

            return ['status' => $status, 'body' => (string) $raw];
        };
    }

    /**
     * @param array<string, mixed> $options
     */
    private function stringOption(array $options, string $key): ?string
    {
        if (!array_key_exists($key, $options) || $options[$key] === null) {
            return null;
        }

        $value = (string) $options[$key];

        return $value === '' ? null : $value;
    }
}
