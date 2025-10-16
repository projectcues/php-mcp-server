<?php
// src/Tools/SampleTools.php

namespace MCP\Tools;

use MCP\Framework\Tool;
use MCP\Framework\ToolContext;
use GuzzleHttp\Exception\RequestException;

class EchoTool extends Tool
{
    private ToolContext $ctx;

    public static function create(ToolContext $ctx): self
    {
        $inst = new self();
        $inst->ctx = $ctx;
        return $inst;
    }

    public function getName(): string { return 'sample_echo'; }
    public function getDescription(): string { return 'Echo back provided text.'; }
    public function getRequirements(): array { return []; }
    public function getInputSchema(): array {
        return ['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text']];
    }
    public function execute(array $arguments): array
    {
        $text = (string)($arguments['text'] ?? '');
        return ['type' => 'text', 'text' => $text];
    }
}

class TimeTool extends Tool
{
    private ToolContext $ctx;

    public static function create(ToolContext $ctx): self
    {
        $inst = new self();
        $inst->ctx = $ctx;
        return $inst;
    }

    public function getName(): string { return 'sample_time'; }
    public function getDescription(): string { return 'Return current server time in ISO 8601.'; }
    public function getRequirements(): array { return []; }
    public function getInputSchema(): array { return ['type' => 'object', 'properties' => []]; }
    public function execute(array $arguments): array
    {
        $now = date('c');
        return ['type' => 'text', 'text' => $now];
    }
}

class WeatherCurrent extends Tool
{
    private \GuzzleHttp\Client $client;

    public static function create(ToolContext $ctx): self
    {
        $inst = new self();
        // Explicitly set service base URI; no server-side overrides
        $inst->client = $ctx->makeServiceClient('weather', [
            'base_uri' => 'https://api.open-meteo.com/v1/',
        ]);
        return $inst;
    }

    public function getName(): string { return 'weather_current'; }
    public function getDescription(): string { return 'Get current weather by coordinates.'; }
    public function getRequirements(): array { return ['service' => 'weather']; }
    public function getInputSchema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'latitude' => ['type' => 'number'],
                'longitude' => ['type' => 'number'],
            ],
            'required' => ['latitude','longitude']
        ];
    }
    public function execute(array $arguments): array
    {
        try {
            $lat = $arguments['latitude'];
            $lon = $arguments['longitude'];
            $resp = $this->client->get('forecast', [
                'query' => [
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'current_weather' => true,
                ],
            ]);
            return ['type' => 'text', 'text' => $resp->getBody()->getContents()];
        } catch (RequestException $e) {
            return ['type' => 'text', 'text' => 'Weather error: ' . $e->getMessage()];
        }
    }
}

class GithubRepoInfo extends Tool
{
    private \GuzzleHttp\Client $client;

    public static function create(ToolContext $ctx): self
    {
        $inst = new self();
        $headers = ['User-Agent' => 'php-mcp-server'];
        $inst->client = $ctx->makeServiceClient('github', [
            'base_uri' => 'https://api.github.com/',
            'headers' => $headers,
        ]);
        return $inst;
    }

    public function getName(): string { return 'github_repo_info'; }
    public function getDescription(): string { return 'Fetch GitHub repo details (owner/repo). Requires token.'; }
    public function getRequirements(): array { return ['credentials' => ['token'], 'service' => 'github']; }
    public function getInputSchema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'token' => ['type' => 'string'],
                'owner' => ['type' => 'string'],
                'repo' => ['type' => 'string'],
            ],
            'required' => ['token','owner','repo']
        ];
    }
    public function execute(array $arguments): array
    {
        try {
            $token = (string)($arguments['token'] ?? '');
            if ($token === '') { return ['type' => 'text', 'text' => 'Missing token']; }
            $owner = $arguments['owner'];
            $repo = $arguments['repo'];
            // Reuse client; inject per-request Authorization header
            $resp = $this->client->get("repos/$owner/$repo", [
                'headers' => [ 'Authorization' => 'Bearer ' . $token ],
            ]);
            return ['type' => 'text', 'text' => $resp->getBody()->getContents()];
        } catch (RequestException $e) {
            return ['type' => 'text', 'text' => 'GitHub error: ' . $e->getMessage()];
        }
    }
}