<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

use RuntimeException;
use Throwable;

/**
 * 所有 SDK 异常的父类。
 *
 * 错误码取值与服务端一一对应：
 *   invalid_param / missing_idempotency_key   400 ValidationException
 *   invalid_api_key                            401 AuthenticationException
 *   insufficient_balance                       402 InsufficientBalanceException
 *   provider_disabled                          403 ProviderDisabledException
 *   not_found                                  404 NotFoundException
 *   quota_exceeded                             429 RateLimitException
 *   timeout / internal_error / 5xx             ServerException
 *
 * 不认识的错误码落回本类，getErrorCode() / getHttpStatus() 仍然保留。
 *
 * 注意：业务错误码放在 errorCode 属性里，没有占用 PHP Exception 自带的 code
 * （那个属性语义上是 int，混用会让调用方踩坑）。
 */
class AigcDetectException extends RuntimeException
{
    private string $errorCode;

    private int $httpStatus;

    public function __construct(string $message, string $errorCode = '', int $httpStatus = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
    }

    /** 业务错误码，如 "insufficient_balance"；网络层错误为空串。 */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** HTTP 状态码，网络层错误为 0。 */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
