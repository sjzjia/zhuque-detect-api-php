<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Exception;

/** 账户余额不足（402），提交即扣费因此请求被拒绝，未产生任务。 */
class InsufficientBalanceException extends AigcDetectException
{
}
