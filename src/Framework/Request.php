<?php
namespace MCP\Framework;

class Request
{
    public function __construct(public readonly ?string $id, public readonly string $method, public readonly array $params = []) {}

    /**
     * Parse a JSON-RPC style payload into a Request object.
     * Expected shape: { "id": string|int|null, "method": string, "params": object }
     */
    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }

        $method = $data['method'] ?? null;
        if (!is_string($method) || $method === '') {
            return null;
        }

        $params = $data['params'] ?? [];
        if (!is_array($params)) {
            $params = [];
        }

        $rawId = $data['id'] ?? null;
        $id = null;
        if (is_string($rawId)) {
            $id = $rawId;
        } elseif (is_int($rawId)) {
            // Normalize to string to match the Request id type
            $id = (string) $rawId;
        } // null stays null

        return new self($id, $method, $params);
    }
}