<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

/**
 * 轮询超时：超过等待上限任务仍未到终态。
 *
 * 任务还在服务端继续执行，不会丢失。拿到 getTaskId() 后随时可以
 * $client->getTask($taskId) 继续查，不要重新提交——那会再扣一次费。
 */
class TaskTimeoutException extends AigcDetectException
{
    private string $taskId;

    private float $elapsed;

    public function __construct(string $taskId, float $elapsedSeconds)
    {
        parent::__construct(sprintf(
            '任务 %s 轮询 %.0fs 未到终态，可稍后用 getTask() 继续查询，请勿重新提交',
            $taskId,
            $elapsedSeconds
        ));
        $this->taskId = $taskId;
        $this->elapsed = $elapsedSeconds;
    }

    /** 超时的任务 ID。 */
    public function getTaskId(): string
    {
        return $this->taskId;
    }

    /** 已经等待的秒数。 */
    public function getElapsed(): float
    {
        return $this->elapsed;
    }
}
