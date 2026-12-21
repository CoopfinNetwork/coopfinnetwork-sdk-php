<?php

namespace CoopFinNetwork;

/** Any failed call: an API error (status >= 400 or {"status":"error"}), a network error or a timeout. */
class CoopFinNetworkException extends \RuntimeException
{
    /** @var int HTTP status (0 = network error or timeout) */
    private $httpStatus;
    /** @var array|null Decoded response body, when there is one */
    private $body;

    public function __construct(string $message, int $httpStatus = 0, ?array $body = null)
    {
        parent::__construct($message, $httpStatus);
        $this->httpStatus = $httpStatus;
        $this->body = $body;
    }

    public function getHttpStatus(): int { return $this->httpStatus; }

    public function getBody(): ?array { return $this->body; }
}
