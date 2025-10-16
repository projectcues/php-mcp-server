<?php
namespace MCP\Framework;

abstract class Tool
{
    abstract public function getName(): string;
    abstract public function getDescription(): string;
    abstract public function getInputSchema(): array;
    abstract public function execute(array $arguments): array;

    /** Optional: declare what this tool requires to run (e.g., credentials). */
    public function getRequirements(): array
    {
        // Example shape: [ 'credentials' => ['api_key'], 'service' => 'vbout' ]
        return [];
    }

    public function getDefinition(): array
    {
        return [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'inputSchema' => $this->getInputSchema(),
            'requirements' => $this->getRequirements(),
        ];
    }

    /** Convenience helpers for standardized results */
    protected function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }

    protected function json(array $data): array
    {
        return ['type' => 'json', 'data' => $data];
    }

    /** Redact common secret fields from arrays */
    public function redactSecrets(array $data): array
    {
        $keys = ['api_key','token','authorization','Authorization'];
        $mask = function(string $s): string {
            if ($s === '') return '';
            $visible = min(4, max(0, (int)floor(strlen($s) * 0.15)));
            $prefix = substr($s, 0, $visible);
            return $prefix . str_repeat('*', max(6, strlen($s) - $visible));
        };
        $redact = function($arr) use (&$redact, $keys, $mask) {
            foreach ($arr as $k => $v) {
                if (in_array($k, $keys, true) && is_string($v)) {
                    $arr[$k] = $mask($v);
                } elseif (is_array($v)) {
                    $arr[$k] = $redact($v);
                }
            }
            return $arr;
        };
        return $redact($data);
    }
}