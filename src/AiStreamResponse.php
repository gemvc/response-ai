<?php

declare(strict_types=1);

namespace Gemvc\Response\Ai;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;

/**
 * Streaming AI / LLM HTTP response supporting Server-Sent Events (`text/event-stream`)
 * and NDJSON (`application/x-ndjson`) across Apache, Nginx PHP-FPM, FrankenPHP, and OpenSwoole.
 */
class AiStreamResponse implements ResponseInterface, DocumentableResponseInterface
{
    public const MODE_SSE = 'sse';
    public const MODE_NDJSON = 'ndjson';

    /** @var iterable<mixed> */
    private iterable $chunks;
    private string $mode;
    private int $statusCode;
    /** @var array<string, string|list<string>> */
    private array $headers;
    private ?string $eventName;

    /**
     * @param iterable<mixed> $chunks Generator or iterable yielding token/message chunks
     * @param self::MODE_SSE|self::MODE_NDJSON $mode Stream wire format
     * @param int $statusCode HTTP status code
     * @param string|null $eventName Optional SSE `event:` name (e.g. `token`, `delta`)
     * @param array<string, string|list<string>> $headers Additional headers
     */
    public function __construct(
        iterable $chunks,
        string $mode = self::MODE_SSE,
        int $statusCode = 200,
        ?string $eventName = null,
        array $headers = [],
    ) {
        $this->chunks = $chunks;
        $this->mode = $mode;
        $this->statusCode = $statusCode;
        $this->eventName = $eventName;

        $contentType = $mode === self::MODE_NDJSON
            ? 'application/x-ndjson; charset=utf-8'
            : self::mediaType();

        $this->headers = array_merge([
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ], $headers);
    }

    /**
     * Create a Server-Sent Events (`text/event-stream`) AI token stream.
     *
     * @param iterable<mixed> $chunks
     * @param array<string, string|list<string>> $headers
     */
    public static function sse(iterable $chunks, ?string $eventName = null, array $headers = []): self
    {
        return new self($chunks, self::MODE_SSE, 200, $eventName, $headers);
    }

    /**
     * Create a newline-delimited JSON (`application/x-ndjson`) AI stream.
     *
     * @param iterable<mixed> $chunks
     * @param array<string, string|list<string>> $headers
     */
    public static function ndjson(iterable $chunks, array $headers = []): self
    {
        return new self($chunks, self::MODE_NDJSON, 200, null, $headers);
    }

    /**
     * @param string|list<string> $value
     */
    public function withHeader(string $name, string|array $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getContentType(): string
    {
        $ct = $this->headers['Content-Type'] ?? self::mediaType();
        return is_string($ct) ? $ct : self::mediaType();
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function show(): void
    {
        http_response_code($this->statusCode);
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    header("{$name}: {$single}", false);
                }
            } else {
                header("{$name}: {$value}", true);
            }
        }

        foreach ($this->chunks as $chunk) {
            echo $this->formatChunk($chunk);
            if (ob_get_level() > 0) {
                @ob_flush();
            }
            flush();
        }
    }

    public function showSwoole(object $response): void
    {
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    // @phpstan-ignore-next-line
                    $response->header($name, $single);
                }
            } else {
                // @phpstan-ignore-next-line
                $response->header($name, $value);
            }
        }
        // @phpstan-ignore-next-line
        $response->status($this->statusCode);

        foreach ($this->chunks as $chunk) {
            // @phpstan-ignore-next-line
            $response->write($this->formatChunk($chunk));
        }

        // @phpstan-ignore-next-line
        $response->end();
    }

    public static function mediaType(): string
    {
        return 'text/event-stream; charset=utf-8';
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        if (is_string($example) && $example !== '') {
            $body = $example;
        } elseif (is_array($example) && $example !== []) {
            $encoded = json_encode($example, JSON_UNESCAPED_UNICODE);
            $payload = is_string($encoded) ? $encoded : '{}';
            $body = "event: delta\ndata: {$payload}\n\nevent: done\ndata: [DONE]\n\n";
        } else {
            $body = "event: delta\ndata: {\"token\":\"Hello\"}\n\nevent: done\ndata: [DONE]\n\n";
        }

        return new ResponseDocSpec(
            mediaType: self::mediaType(),
            syntaxHint: ResponseDocSpec::SYNTAX_SSE,
            exampleBody: $body,
            statusCode: $statusCode,
            headers: [
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
            ],
            isStreaming: true,
            isBinary: false,
        );
    }

    private function formatChunk(mixed $chunk): string
    {
        $payload = is_string($chunk)
            ? $chunk
            : (json_encode($chunk, JSON_UNESCAPED_UNICODE) ?: '');

        if ($this->mode === self::MODE_NDJSON) {
            return $payload . "\n";
        }

        $prefix = $this->eventName !== null && $this->eventName !== ''
            ? "event: {$this->eventName}\n"
            : '';

        $lines = explode("\n", str_replace("\r\n", "\n", $payload));
        $dataLines = array_map(static fn (string $line): string => "data: {$line}", $lines);

        return $prefix . implode("\n", $dataLines) . "\n\n";
    }
}
