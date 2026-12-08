# gemvc/response-ai

Streaming AI / LLM HTTP response package (`text/event-stream` SSE & `application/x-ndjson`) for [GEMVC](https://gemvc.de), implementing [`gemvc/response-contracts`](https://github.com/gemvc/response-contracts).

- **Apache / Nginx PHP-FPM / FrankenPHP**: sets `Cache-Control: no-cache`, `X-Accel-Buffering: no`, and flushes every token immediately.
- **OpenSwoole**: streams incrementally via `$response->write()` + `$response->end()`.
- **Auto-Documentation**: marks `isStreaming: true` with `SYNTAX_SSE`.

## Installation

```bash
composer require gemvc/response-ai
```

## Usage

```php
use Gemvc\Response\Ai\AiStreamResponse;

public function chat(): AiStreamResponse
{
    $stream = (function (): \Generator {
        yield ['token' => 'Hello'];
        yield ['token' => ' world'];
        yield '[DONE]';
    })();

    return AiStreamResponse::sse($stream, eventName: 'delta');
}
```

## License

MIT
