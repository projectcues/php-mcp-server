<?php
namespace MCP\Framework;

class HttpServer
{
    private ToolRegistry $registry;

    public function __construct(private readonly string $name, private readonly string $version)
    {
        $this->registry = new ToolRegistry();
    }

    public function addTool(Tool $tool): self
    {
        $this->registry->register($tool);
        return $this;
    }

    /**
     * Handles a single JSON-RPC request and returns a Response.
     */
    public function handleRequest(string $jsonRpcPayload): Response
    {
        $request = Request::fromJson($jsonRpcPayload);
        if (!$request) {
            return Response::error(null, -32700, 'Parse error');
        }

        try {
            return match ($request->method) {
                'initialize' => $this->handleInitialize($request),
                'tools/list' => $this->handleToolsList($request),
                'tools/call' => $this->handleToolsCall($request),
                default => Response::error($request->id, -32601, 'Method not found'),
            };
        } catch (\Throwable $e) {
            error_log("MCP Server Error: " . $e->getMessage());
            return Response::error($request->id, -32603, 'Internal error');
        }
    }

    private function handleInitialize(Request $request): Response
    {
        return Response::success($request->id, [
            'protocolVersion' => '2024-11-05',
            'capabilities' => ['tools' => []],
            'serverInfo' => ['name' => $this->name, 'version' => $this->version],
        ]);
    }

    private function handleToolsList(Request $request): Response
    {
        return Response::success($request->id, ['tools' => $this->registry->getAll()]);
    }

    private function handleToolsCall(Request $request): Response
    {
        $toolName = $request->params['name'] ?? null;
        $arguments = $request->params['arguments'] ?? [];

        if (!$toolName) {
            return Response::error($request->id, -32602, 'Invalid params: tool name is missing');
        }

        $tool = $this->registry->get($toolName);
        if (!$tool) {
            return Response::error($request->id, -32601, "Tool not found: {$toolName}");
        }
        try {
            $result = $tool->execute($arguments);
            return Response::success($request->id, ['content' => [$result]]);
        } catch (\Throwable $e) {
            $redacted = method_exists($tool, 'redactSecrets') ? $tool->redactSecrets($arguments) : self::redactArray($arguments);
            error_log("Tool execution error in {$toolName}: " . $e->getMessage() . " | args=" . json_encode($redacted));
            return Response::error($request->id, -32000, 'Tool execution failed');
        }
    }

    /** Basic redaction for secrets in arrays */
    private static function redactArray(array $data): array
    {
        $keys = ['api_key','token','authorization','Authorization'];
        $redact = function($arr) use (&$redact, $keys) {
            foreach ($arr as $k => $v) {
                if (in_array($k, $keys, true) && is_string($v)) {
                    $arr[$k] = self::mask($v);
                } elseif (is_array($v)) {
                    $arr[$k] = $redact($v);
                }
            }
            return $arr;
        };
        return $redact($data);
    }

    private static function mask(string $s): string
    {
        if ($s === '') return '';
        $visible = min(4, max(0, (int)floor(strlen($s) * 0.15)));
        $prefix = substr($s, 0, $visible);
        return $prefix . str_repeat('*', max(6, strlen($s) - $visible));
    }
}