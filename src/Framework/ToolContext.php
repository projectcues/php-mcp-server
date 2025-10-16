<?php
namespace MCP\Framework;

use GuzzleHttp\Client;

class ToolContext
{
    private array $settings;
    private array $httpDefaults;

    public function __construct(array $settings = [], array $httpDefaults = [])
    {
        $this->settings = $settings;
        $this->httpDefaults = $httpDefaults ?: [
            'timeout' => 10.0,
            'connect_timeout' => 5.0,
            'http_errors' => false,
            'headers' => [
                'Accept-Encoding' => 'gzip',
                'Connection' => 'keep-alive',
                'User-Agent' => 'php-mcp-server',
            ],
        ];
    }

    public function get(string $key, $default = null)
    {
        return $this->settings[$key] ?? $default;
    }

    public function getAll(): array
    {
        return $this->settings;
    }

    /** Create a generic HTTP client using provided defaults and options. */
    public function makeClient(array $options = []): Client
    {
        $opts = $this->mergeOptions($this->httpDefaults, $options);
        return new Client($opts);
    }

    /** Create a per-service client using provided options (e.g., base_uri, headers). */
    public function makeServiceClient(string $service, array $options = []): Client
    {
        $opts = $this->mergeOptions($this->httpDefaults, $options);
        return new Client($opts);
    }

    private function mergeOptions(array $a, array $b): array
    {
        foreach ($b as $k => $v) {
            if ($k === 'headers' && isset($a['headers']) && is_array($v)) {
                $a['headers'] = array_merge($a['headers'], $v);
            } else {
                $a[$k] = $v;
            }
        }
        return $a;
    }
}