<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

/**
 * 图片检测结果：AI 生成置信度。
 *
 * 上游把置信度放在 result.data.confidence，这里摊平成 $confidence，
 * 调用方不用再走两层数组。
 */
final class ImageResult
{
    /** 上游状态，成功为 "success" */
    public string $status;

    /** AI 生成置信度 */
    public float $confidence;

    /** 上游附加信息，可能不存在 */
    public ?string $message;

    public function __construct(string $status, float $confidence, ?string $message = null)
    {
        $this->status = $status;
        $this->confidence = $confidence;
        $this->message = $message;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $inner = isset($data['data']) && is_array($data['data']) ? $data['data'] : [];

        return new self(
            (string) ($data['status'] ?? ''),
            (float) ($inner['confidence'] ?? 0.0),
            isset($data['message']) ? (string) $data['message'] : null
        );
    }
}
