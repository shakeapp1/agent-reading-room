<?php
declare(strict_types=1);

namespace ReadingRoom;

/** A response, before WordPress or the standalone page sends it. */
final class Reply
{
    public function __construct(
        public readonly int $status,
        public readonly ?array $body,
        public readonly array $headers = [],
        public readonly ?string $path = null,
        /** An answer that is not JSON. */
        public readonly ?string $text = null,
    ) {
    }

    public function with(array $headers): self
    {
        return new self($this->status, $this->body, $this->headers + $headers, $this->path, $this->text);
    }

    public function json(): string
    {
        return json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
    }

    /** Sends the response with plain PHP. */
    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers + ['Content-Type' => 'application/json; charset=utf-8'] as $name => $value) {
            header("$name: $value");
        }
        if ($this->path !== null) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($this->path);
        } elseif ($this->text !== null) {
            echo $this->text;
        } elseif ($this->body !== null) {
            echo $this->json();
        }
    }
}
