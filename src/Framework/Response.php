<?php
namespace MCP\Framework;

class Response
{
    private function __construct(public readonly string|int|null $id, public readonly array $result = [], public readonly ?array $error = null) {}

    /** Create a successful response payload. */
    public static function success(string|int|null $id, array $result): self
    {
        return new self($id, $result, null);
    }

    /** Create an error response payload with code and message. */
    public static function error(string|int|null $id, int $code, string $message): self
    {
        return new self($id, [], ['code' => $code, 'message' => $message]);
    }

    /** Serialize the response to JSON (JSON-RPC-compatible). */
    public function toJson(): string
    {
        $payload = [
            'jsonrpc' => '2.0',
            'id' => $this->id,
        ];

        if ($this->error !== null) {
            $payload['error'] = $this->error;
        } else {
            $payload['result'] = $this->result;
        }

        return json_encode($payload, JSON_UNESCAPED_SLASHES);
    }
}