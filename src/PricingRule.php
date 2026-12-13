<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

/** 计价规则，来自 GET /v1/pricing。 */
final class PricingRule
{
    public string $provider;

    /** per_unit（按量：每 unitSize 个字符/张收 unitPrice）或 per_call（按次） */
    public string $chargeMode;

    public int $unitSize;

    /** 单价（元），十进制字符串 */
    public string $unitPrice;

    /** 保底价（元），十进制字符串；实际扣费 max(minCharge, 应收) */
    public string $minCharge;

    /** 1 启用 / 0 停用 */
    public int $enabled;

    public ?string $updatedAt;

    public function __construct(
        string $provider,
        string $chargeMode,
        int $unitSize,
        string $unitPrice,
        string $minCharge,
        int $enabled,
        ?string $updatedAt = null
    ) {
        $this->provider = $provider;
        $this->chargeMode = $chargeMode;
        $this->unitSize = $unitSize;
        $this->unitPrice = $unitPrice;
        $this->minCharge = $minCharge;
        $this->enabled = $enabled;
        $this->updatedAt = $updatedAt;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['provider'] ?? ''),
            (string) ($data['charge_mode'] ?? ''),
            (int) ($data['unit_size'] ?? 0),
            (string) ($data['unit_price'] ?? ''),
            (string) ($data['min_charge'] ?? ''),
            (int) ($data['enabled'] ?? 0),
            isset($data['updated_at']) ? (string) $data['updated_at'] : null
        );
    }
}
