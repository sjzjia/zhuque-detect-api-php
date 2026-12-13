<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

/**
 * 任务进入 failed 终态。
 *
 * 与"请求失败"不同：请求本身是成功的，任务也在服务端落了终态。
 * 错误码见 getErrorCode()，taskId 见 getTaskId()；是否退款由服务端策略决定。
 */
class TaskFailedException extends AigcDetectException
{
    private string $taskId;

    public function __construct(string $message, string $errorCode = '', string $taskId = '')
    {
        parent::__construct($message, $errorCode, 0);
        $this->taskId = $taskId;
    }

    /** 失败的任务 ID。 */
    public function getTaskId(): string
    {
        return $this->taskId;
    }
}
