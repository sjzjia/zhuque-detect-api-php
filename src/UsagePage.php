<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect;

/** GET /v1/usage 的一页调用记录。 */
final class UsagePage
{
    /** @var Task[] 本页调用记录 */
    public array $list;

    /** 总条数；判断有没有下一页不要靠数条数 */
    public int $total;

    public int $limit;

    public int $offset;

    /**
     * @param Task[] $list
     */
    public function __construct(array $list, int $total, int $limit, int $offset)
    {
        $this->list = $list;
        $this->total = $total;
        $this->limit = $limit;
        $this->offset = $offset;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $tasks = [];
        foreach ((array) ($data['list'] ?? []) as $item) {
            if (is_array($item)) {
                $tasks[] = Task::fromArray($item);
            }
        }

        return new self(
            $tasks,
            (int) ($data['total'] ?? 0),
            (int) ($data['limit'] ?? 0),
            (int) ($data['offset'] ?? 0)
        );
    }
}
