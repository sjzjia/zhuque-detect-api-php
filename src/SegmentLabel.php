<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

/** 文本分段检测结果。 */
final class SegmentLabel
{
    /** 人工 */
    public const LABEL_HUMAN = 0;
    /** AI */
    public const LABEL_AI = 1;
    /** 疑似 AI */
    public const LABEL_SUSPECTED = 2;

    /** 分段原文 */
    public string $text;

    /** 标签，见 LABEL_HUMAN / LABEL_AI / LABEL_SUSPECTED */
    public int $label;

    /** 该分段的置信度 */
    public float $conf;

    /** 分段序号 */
    public int $order;

    /**
     * [start, length]：第一项是全文中的起始位置（按 Unicode 字符计），
     * 第二项是段长——不是结束下标。
     *
     * @var int[]
     */
    public array $position;

    /**
     * @param int[] $position
     */
    public function __construct(string $text, int $label, float $conf, int $order, array $position = [])
    {
        $this->text = $text;
        $this->label = $label;
        $this->conf = $conf;
        $this->order = $order;
        $this->position = array_values($position);
    }

    /** @param array<string, mixed> $data 接口原始 JSON（已 json_decode 成数组） */
    public static function fromArray(array $data): self
    {
        $position = isset($data['position']) && is_array($data['position']) ? $data['position'] : [];

        return new self(
            (string) ($data['text'] ?? ''),
            (int) ($data['label'] ?? -1),
            (float) ($data['conf'] ?? 0.0),
            (int) ($data['order'] ?? 0),
            array_map('intval', $position)
        );
    }

    /** 标签中文名：人工 / AI / 疑似AI；未知标签返回"未知"。 */
    public function labelName(): string
    {
        switch ($this->label) {
            case self::LABEL_HUMAN:
                return '人工';
            case self::LABEL_AI:
                return 'AI';
            case self::LABEL_SUSPECTED:
                return '疑似AI';
            default:
                return '未知';
        }
    }

    /** 分段在全文中的起始位置（按 Unicode 字符计）。 */
    public function start(): int
    {
        return $this->position[0] ?? 0;
    }

    /** 分段长度（不是结束下标）。 */
    public function length(): int
    {
        return $this->position[1] ?? 0;
    }
}
