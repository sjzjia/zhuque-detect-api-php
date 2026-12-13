<?php

declare(strict_types=1);

namespace Sbnew\AigcDetect\Tests;

use PHPUnit\Framework\TestCase;
use Sbnew\AigcDetect\Client;
use Sbnew\AigcDetect\Exception\InsufficientBalanceException;
use Sbnew\AigcDetect\Exception\NetworkException;
use Sbnew\AigcDetect\Exception\ServerException;
use Sbnew\AigcDetect\Exception\TaskFailedException;
use Sbnew\AigcDetect\Exception\TaskTimeoutException;
use Sbnew\AigcDetect\Task;

/** 记录调用并按顺序返回预设响应的传输层桩。 */
final class FakeTransport
{
    /** @var array<int, array{status:int, body:string}> */
    private array $responses;

    /** @var array<int, array{method:string, url:string, headers:array<string,string>, body:?string}> */
    public array $calls = [];

    /** @var array<int, \Throwable> 在第 N 次调用前抛出的异常 */
    private array $failures;

    /**
     * @param array<int, array{status:int, body:string}> $responses
     * @param array<int, \Throwable>                     $failures
     */
    public function __construct(array $responses, array $failures = [])
    {
        $this->responses = $responses;
        $this->failures = $failures;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status:int, body:string}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body): array
    {
        $attempt = count($this->calls);
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        if (isset($this->failures[$attempt])) {
            throw $this->failures[$attempt];
        }

        $index = min($attempt, count($this->responses) - 1);

        return $this->responses[$index];
    }
}

class ClientTest extends TestCase
{
    private const TEXT_RESULT = '{"status":"success","softmax_confidence":0.93,"ratio_confidence":0.87,'
        . '"labels_ratio":{"0":0.3,"1":0.55,"2":0.15},'
        . '"segment_labels":['
        . '{"text":"第一段","label":0,"conf":0.91,"order":0,"position":[0,3]},'
        . '{"text":"第二段","label":1,"conf":0.88,"order":1,"position":[3,3]}]}';

    private static function taskJson(string $status, ?string $result = null, ?string $errorCode = null): string
    {
        $payload = [
            'task_id' => '01TEST',
            'provider' => 'zhuque-text',
            'status' => $status,
            'cost' => '0.0100',
            'result' => $result === null ? null : json_decode($result, true),
            'latency_ms' => 1200,
            'created_at' => '2026-10-16T10:00:00+08:00',
            'finished_at' => '2026-10-16T10:00:02+08:00',
        ];
        if ($errorCode !== null) {
            $payload['error_code'] = $errorCode;
            $payload['error_msg'] = 'boom';
        }

        return json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    private static function ok(string $dataJson): array
    {
        return ['status' => 200, 'body' => '{"code":"ok","data":' . $dataJson . '}'];
    }

    private static function client(FakeTransport $transport): Client
    {
        return new Client('sk-zq-test', [
            'baseUrl' => 'https://example.test',
            'pollInterval' => 0.0,
            'transport' => $transport,
        ]);
    }

    public function testDetectTextFullFlow(): void
    {
        $transport = new FakeTransport([
            self::ok(self::taskJson('pending')),
            self::ok(self::taskJson('succeeded', self::TEXT_RESULT)),
        ]);
        $client = self::client($transport);

        $task = $client->detectText('测试文本', ['isMerge' => false]);

        $this->assertTrue($task->isSucceeded());
        $this->assertSame('0.0100', $task->cost);

        $result = $task->textResult();
        $this->assertSame(0.93, $result->softmaxConfidence);
        $this->assertSame(0.15, $result->labelsRatio['2']);
        $this->assertEqualsWithDelta(0.70, $result->aiRatio(), 1e-6);
        $this->assertCount(2, $result->segmentLabels);
        $this->assertSame('人工', $result->segmentLabels[0]->labelName());
        $this->assertSame(3, $result->segmentLabels[1]->start());
        $this->assertSame(3, $result->segmentLabels[1]->length());

        $this->assertSame('POST', $transport->calls[0]['method']);
        $this->assertStringContainsString('/v1/text/classify', $transport->calls[0]['url']);
        $this->assertStringStartsWith('php-', $transport->calls[0]['headers']['Idempotency-Key']);
        $this->assertSame(['text' => '测试文本', 'is_merge' => false], json_decode($transport->calls[0]['body'], true));
        $this->assertSame('GET', $transport->calls[1]['method']);
        $this->assertStringContainsString('/v1/tasks/01TEST', $transport->calls[1]['url']);
    }

    public function testFailedTaskRaises(): void
    {
        $transport = new FakeTransport([
            self::ok(self::taskJson('pending')),
            self::ok(self::taskJson('failed', null, 'timeout')),
        ]);
        $client = self::client($transport);

        try {
            $client->detectText('测试文本');
            $this->fail('应当抛出 TaskFailedException');
        } catch (TaskFailedException $error) {
            $this->assertSame('01TEST', $error->getTaskId());
            $this->assertSame('timeout', $error->getErrorCode());
        }
    }

    public function testFailedTaskCanBeReturned(): void
    {
        $transport = new FakeTransport([
            self::ok(self::taskJson('pending')),
            self::ok(self::taskJson('failed', null, 'timeout')),
        ]);
        $client = self::client($transport);

        $task = $client->detectText('测试文本', ['raiseOnFailure' => false]);
        $this->assertTrue($task->isFailed());
        $this->assertSame('timeout', $task->errorCode);
    }

    public function testIsMergeOmittedByDefault(): void
    {
        $transport = new FakeTransport([self::ok(self::taskJson('pending'))]);
        $client = self::client($transport);

        $client->submitText('文本');
        $this->assertSame(['text' => '文本'], json_decode($transport->calls[0]['body'], true));
    }

    public function testPollTimeoutKeepsTaskId(): void
    {
        $transport = new FakeTransport([self::ok(self::taskJson('pending'))]);
        $client = self::client($transport);

        try {
            $client->detectText('文本', ['maxPollTime' => 0]);
            $this->fail('应当抛出 TaskTimeoutException');
        } catch (TaskTimeoutException $error) {
            $this->assertSame('01TEST', $error->getTaskId());
        }
    }

    public function testImageRequestIsExclusive(): void
    {
        $client = self::client(new FakeTransport([self::ok(self::taskJson('pending'))]));

        $this->expectException(\InvalidArgumentException::class);
        $client->submitImage(['imageUrl' => 'https://a.com/1.png', 'imageBase64' => 'xxx']);
    }

    public function testImageRequestRejectsEmpty(): void
    {
        $client = self::client(new FakeTransport([self::ok(self::taskJson('pending'))]));

        $this->expectException(\InvalidArgumentException::class);
        $client->submitImage([]);
    }

    public function testImageResultReadsNestedConfidence(): void
    {
        $payload = [
            'task_id' => '01IMG',
            'provider' => 'zhuque-image',
            'status' => 'succeeded',
            'cost' => '0.0200',
            'result' => ['status' => 'success', 'data' => ['confidence' => 0.77]],
        ];
        $transport = new FakeTransport([self::ok(json_encode($payload))]);
        $client = self::client($transport);

        $task = $client->detectImage(['imageUrl' => 'https://a.com/1.png', 'wait' => false]);
        $this->assertEqualsWithDelta(0.77, $task->imageResult()->confidence, 1e-9);
        $this->assertSame(['image_url' => 'https://a.com/1.png'], json_decode($transport->calls[0]['body'], true));
    }

    public function testInsufficientBalance(): void
    {
        $transport = new FakeTransport([[
            'status' => 402,
            'body' => '{"code":"insufficient_balance","message":"余额不足，请先充值"}',
        ]]);
        $client = self::client($transport);

        try {
            $client->submitText('文本');
            $this->fail('应当抛出 InsufficientBalanceException');
        } catch (InsufficientBalanceException $error) {
            $this->assertSame(402, $error->getHttpStatus());
            $this->assertSame('insufficient_balance', $error->getErrorCode());
        }
    }

    public function testHtmlErrorPageFallsBackToServerException(): void
    {
        $transport = new FakeTransport([['status' => 502, 'body' => '<html>Bad Gateway</html>']]);
        $client = self::client($transport);

        $this->expectException(ServerException::class);
        $client->getTask('01TEST');
    }

    public function testSubmitRetryReusesIdempotencyKey(): void
    {
        $transport = new FakeTransport(
            [self::ok(self::taskJson('pending'))],
            [0 => new NetworkException('网络错误：connection reset')]
        );
        $client = self::client($transport);

        $task = $client->submitText('文本');

        $this->assertSame('01TEST', $task->taskId);
        $this->assertCount(2, $transport->calls);
        $this->assertSame(
            $transport->calls[0]['headers']['Idempotency-Key'],
            $transport->calls[1]['headers']['Idempotency-Key']
        );
    }

    public function testUsageAndPricing(): void
    {
        $transport = new FakeTransport([
            self::ok('{"list":[' . self::taskJson('succeeded') . '],"total":1,"limit":5,"offset":10}'),
            self::ok('[{"provider":"zhuque-text","charge_mode":"per_unit","unit_size":1000,'
                . '"unit_price":"0.0100","min_charge":"0.0100","enabled":1,'
                . '"updated_at":"2026-10-01T00:00:00+08:00"}]'),
        ]);
        $client = self::client($transport);

        $usage = $client->listUsage(5, 10);
        $this->assertSame(1, $usage->total);
        $this->assertSame('01TEST', $usage->list[0]->taskId);
        $this->assertStringContainsString('limit=5', $transport->calls[0]['url']);
        $this->assertStringContainsString('offset=10', $transport->calls[0]['url']);

        $pricing = $client->getPricing();
        $this->assertCount(1, $pricing);
        $this->assertSame('per_unit', $pricing[0]->chargeMode);
        $this->assertSame('0.0100', $pricing[0]->unitPrice);
    }

    public function testCostStaysString(): void
    {
        $task = Task::fromArray(json_decode(self::taskJson('succeeded'), true));
        $this->assertSame('0.0100', $task->cost);
        $this->assertIsString($task->cost);
    }

    public function testParsingMissingResultThrows(): void
    {
        $task = Task::fromArray(json_decode(self::taskJson('pending'), true));

        $this->expectException(\Sbnew\AigcDetect\Exception\AigcDetectException::class);
        $task->textResult();
    }
}
