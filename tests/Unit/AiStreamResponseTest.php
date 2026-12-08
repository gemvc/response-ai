<?php

declare(strict_types=1);

namespace Gemvc\Response\Ai\Tests\Unit;

use Gemvc\Response\Ai\AiStreamResponse;
use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;
use PHPUnit\Framework\TestCase;

final class AiStreamResponseTest extends TestCase
{
    public function testSseStreamsIncrementallyInOpenSwoole(): void
    {
        $gen = (static function (): \Generator {
            yield ['token' => 'Hi'];
            yield '[DONE]';
        })();

        $response = AiStreamResponse::sse($gen, 'delta');

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertInstanceOf(DocumentableResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/event-stream; charset=utf-8', $response->getContentType());
        $this->assertSame('no', $response->getHeaders()['X-Accel-Buffering']);

        $capture = new class {
            public int $status = 0;
            /** @var list<string> */
            public array $writes = [];
            public bool $ended = false;
            /** @var array<string, string> */
            public array $headers = [];
            public function header(string $k, string $v): void { $this->headers[$k] = $v; }
            public function status(int $c): void { $this->status = $c; }
            public function write(string $chunk): void { $this->writes[] = $chunk; }
            public function end(): void { $this->ended = true; }
        };

        $response->showSwoole($capture);

        $this->assertSame(200, $capture->status);
        $this->assertTrue($capture->ended);
        $this->assertSame([
            "event: delta\ndata: {\"token\":\"Hi\"}\n\n",
            "event: delta\ndata: [DONE]\n\n",
        ], $capture->writes);
    }

    public function testNdjsonFormatsEachChunkAsJsonLine(): void
    {
        $response = AiStreamResponse::ndjson([['step' => 1], ['step' => 2]]);

        $this->assertSame('application/x-ndjson; charset=utf-8', $response->getContentType());

        $capture = new class {
            /** @var list<string> */
            public array $writes = [];
            public function header(string $k, string $v): void {}
            public function status(int $c): void {}
            public function write(string $chunk): void { $this->writes[] = $chunk; }
            public function end(): void {}
        };

        $response->showSwoole($capture);
        $this->assertSame(["{\"step\":1}\n", "{\"step\":2}\n"], $capture->writes);
    }

    public function testDocumentExampleMarksStreaming(): void
    {
        $spec = AiStreamResponse::documentExample(['token' => 'Hello']);

        $this->assertSame('text/event-stream; charset=utf-8', $spec->mediaType);
        $this->assertSame(ResponseDocSpec::SYNTAX_SSE, $spec->syntaxHint);
        $this->assertTrue($spec->isStreaming);
        $this->assertFalse($spec->isBinary);
        $this->assertStringContainsString('data: {"token":"Hello"}', $spec->exampleBody);
    }
}
