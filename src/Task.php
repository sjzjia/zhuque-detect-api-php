<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

use Sbnew\AigcDetect\Exception\AigcDetectException;

/**
 * 检测任务。提交接口立即返回，succeeded / failed 是终态。
 *
 * result 只在 succeeded 时非空，用 textResult() / imageResult() 解析。
 *
 * 金额与时间刻意保留为字符串：cost 是十进制字符串（如 "0.0100"，单位元），
 * 服务端用 DECIMAL 存储并原样输出，转 float 会引入误差，做账时对不上。
 */
final class Task
{
    /** 任务状态（与服务端状态机一致）。 */
    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';

    public string $taskId;

    /** "zhuque-text" 或 "zhuque-image" */
    public string $provider;

    /** pending / running / succeeded / failed */
    public string $status;

    /** 本次实际扣费，十进制字符串，单位元（如 "0.0100"） */
    public string $cost;

    /** 终态前为 null；succeeded 后为结果数组 @var array<string, mixed>|null */
    public ?array $result;

    /** 失败时的错误码（如 "timeout"），成功时为 null */
    public ?string $errorCode;

    /** 失败时的错误描述 */
    public ?string $errorMsg;

    public ?int $latencyMs;

    /** RFC3339 字符串 */
    public ?string $createdAt;

    /** RFC3339 字符串 */
    public ?string $finishedAt;

    /**
     * @param array<string, mixed>|null $result
     */
    public function __construct(
        string $taskId,
        string $provider,
        string $status,
        string $cost,
        ?array $result = null,
        ?string $errorCode = null,
        ?string $errorMsg = null,
        ?int $latencyMs = null,
        ?string $createdAt = null,
        ?string $finishedAt = null
    ) {
        $this->taskId = $taskId;
        $this->provider = $provider;
        $this->status = $status;
        $this->cost = $cost;
        $this->result = $result;
        $this->errorCode = $errorCode;
        $this->errorMsg = $errorMsg;
        $this->latencyMs = $latencyMs;
        $this->createdAt = $createdAt;
        $this->finishedAt = $finishedAt;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $result = $data['result'] ?? null;
        $latency = $data['latency_ms'] ?? null;

        return new self(
            (string) ($data['task_id'] ?? ''),
            (string) ($data['provider'] ?? ''),
            (string) ($data['status'] ?? ''),
            (string) ($data['cost'] ?? ''),
            is_array($result) ? $result : null,
            isset($data['error_code']) ? (string) $data['error_code'] : null,
            isset($data['error_msg']) ? (string) $data['error_msg'] : null,
            is_numeric($latency) ? (int) $latency : null,
            isset($data['created_at']) ? (string) $data['created_at'] : null,
            isset($data['finished_at']) ? (string) $data['finished_at'] : null
        );
    }

    /** 是否已到终态（succeeded / failed）。 */
    public function isDone(): bool
    {
        return $this->isSucceeded() || $this->isFailed();
    }

    /** 是否成功终态。 */
    public function isSucceeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    /** 是否失败终态。 */
    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    /** 按文本任务解析 result；任务未成功或结果为空时抛 AigcDetectException。 */
    public function textResult(): TextResult
    {
        if (!$this->isSucceeded() || $this->result === null) {
            throw new AigcDetectException(
                sprintf('任务 %s 没有成功结果（status=%s）', $this->taskId, $this->status)
            );
        }

        return TextResult::fromArray($this->result);
    }

    /** 按图片任务解析 result；任务未成功或结果为空时抛 AigcDetectException。 */
    public function imageResult(): ImageResult
    {
        if (!$this->isSucceeded() || $this->result === null) {
            throw new AigcDetectException(
                sprintf('任务 %s 没有成功结果（status=%s）', $this->taskId, $this->status)
            );
        }

        return ImageResult::fromArray($this->result);
    }
}
