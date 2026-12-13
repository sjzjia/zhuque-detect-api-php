<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

/** 请求参数不合法（400），含缺少 Idempotency-Key 的情况。 */
class ValidationException extends AigcDetectException
{
}
