<?php
namespace MCP\Framework;

class ToolRegistry
{
    private array $tools = [];
    public function register(Tool $tool): void { $this->tools[$tool->getName()] = $tool; }
    public function get(string $name): ?Tool { return $this->tools[$name] ?? null; }
    public function getAll(): array { return array_map(fn($tool) => $tool->getDefinition(), $this->tools); }
}