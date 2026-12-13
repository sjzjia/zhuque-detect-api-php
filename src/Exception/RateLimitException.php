<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

/** 触发限流配额（429）。 */
class RateLimitException extends AigcDetectException
{
}
