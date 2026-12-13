<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

use Throwable;

/**
 * 网络层错误（超时 / 连接失败），SDK 内部用于判定"提交是否值得重试"。
 *
 * 只有这类错误可以安全重试——请求确实没有拿到响应，幂等键才能兜底。
 * 使用方仍可以按 AigcDetectException 统一捕获。
 */
class NetworkException extends AigcDetectException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, '', 0, $previous);
    }
}
