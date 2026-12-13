<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

/** 把 HTTP 状态码 + 业务错误码映射成具体异常；未知组合落回父类。 */
final class Errors
{
    private function __construct()
    {
    }

    public static function fromHttp(int $status, string $code, string $message): AigcDetectException
    {
        $safeMessage = $message !== '' ? $message : '请求失败';

        if ($status >= 500) {
            return new ServerException($safeMessage, $code, $status);
        }

        switch ($status) {
            case 400:
                return new ValidationException($safeMessage, $code, $status);
            case 401:
                return new AuthenticationException($safeMessage, $code, $status);
            case 402:
                return new InsufficientBalanceException($safeMessage, $code, $status);
            case 403:
                return new ProviderDisabledException($safeMessage, $code, $status);
            case 404:
                return new NotFoundException($safeMessage, $code, $status);
            case 429:
                return new RateLimitException($safeMessage, $code, $status);
            default:
                return new AigcDetectException($safeMessage, $code, $status);
        }
    }
}
