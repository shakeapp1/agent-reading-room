<?php
declare(strict_types=1);

namespace ReadingRoom;

/** An error that is sent to the agent as application/problem+json (RFC 9457). */
final class Problem extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $kind,
        string $detail,
        public readonly array $extra = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($detail);
    }

    public function reply(): Reply
    {
        return new Reply(
            $this->status,
            ['type' => 'about:blank', 'title' => $this->kind, 'status' => $this->status, 'detail' => $this->getMessage()] + $this->extra,
            ['Content-Type' => 'application/problem+json; charset=utf-8'] + $this->headers,
        );
    }
}
