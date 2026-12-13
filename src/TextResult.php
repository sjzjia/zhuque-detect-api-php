<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

/** 文本检测结果（任务 succeeded 后 result 字段的结构）。 */
final class TextResult
{
    /** 上游状态，成功为 "success" */
    public string $status;

    /** 模型对整篇文本的分类置信度 */
    public float $softmaxConfidence;

    /** 与分段标签占比相关的整体置信度 */
    public float $ratioConfidence;

    /**
     * 标签占比，键是字符串数字（"0"/"1"/"2"），全部值相加为 1。
     * 实际出现哪几个键取决于本次检测命中了哪些标签，不要假设固定两个键。
     *
     * @var array<string, float>
     */
    public array $labelsRatio;

    /** 分段标注，isMerge=false 时为细分段 @var SegmentLabel[] */
    public array $segmentLabels;

    /** 上游附加信息，可能不存在 */
    public ?string $msg;

    /**
     * @param array<string, float> $labelsRatio
     * @param SegmentLabel[]       $segmentLabels
     */
    public function __construct(
        string $status,
        float $softmaxConfidence,
        float $ratioConfidence,
        array $labelsRatio,
        array $segmentLabels,
        ?string $msg = null
    ) {
        $this->status = $status;
        $this->softmaxConfidence = $softmaxConfidence;
        $this->ratioConfidence = $ratioConfidence;
        $this->labelsRatio = $labelsRatio;
        $this->segmentLabels = $segmentLabels;
        $this->msg = $msg;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $ratios = [];
        foreach ((array) ($data['labels_ratio'] ?? []) as $key => $value) {
            $ratios[(string) $key] = (float) $value;
        }

        $labels = [];
        foreach ((array) ($data['segment_labels'] ?? []) as $item) {
            if (is_array($item)) {
                $labels[] = SegmentLabel::fromArray($item);
            }
        }

        return new self(
            (string) ($data['status'] ?? ''),
            (float) ($data['softmax_confidence'] ?? 0.0),
            (float) ($data['ratio_confidence'] ?? 0.0),
            $ratios,
            $labels,
            isset($data['msg']) ? (string) $data['msg'] : null
        );
    }

    /** labelsRatio 里 AI（含疑似）的合计占比；缺失的键按 0 计。 */
    public function aiRatio(): float
    {
        return ($this->labelsRatio['1'] ?? 0.0) + ($this->labelsRatio['2'] ?? 0.0);
    }
}
