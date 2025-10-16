<?php
// src/Framework/ToolLoader.php

namespace MCP\Framework;

use Composer\Autoload\ClassLoader;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use GuzzleHttp\Client;

class ToolLoader
{
    private ToolContext $context;
    private string $cacheFile;

    public function __construct(ToolContext $context)
    {
        $this->context = $context;
        $storageDir = dirname(__DIR__, 2) . '/storage';
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }
        $this->cacheFile = $storageDir . '/tools.cache.php';
    }

    /**
     * Scans a given namespace for tool classes and returns an array of instantiated tools.
     *
     * @param string $namespace The PSR-4 namespace to scan (e.g., 'MCP\Tools').
     * @return Tool[] An array of discovered and instantiated tool objects.
     */
    public function loadFromNamespace(string $namespace): array
    {
        $tools = [];
        $instantiated = [];

        // Get the Composer autoloader and resolve the directory for the namespace
        /** @var ClassLoader $autoloader */
        $autoloader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
        $prefixes = $autoloader->getPrefixesPsr4();

        // Support sub-namespaces: find the longest PSR-4 prefix that matches
        $matchedPrefix = null;
        $matchedBaseDir = null;
        foreach ($prefixes as $prefix => $dirs) {
            if (str_starts_with($namespace, $prefix)) {
                if ($matchedPrefix === null || strlen($prefix) > strlen($matchedPrefix)) {
                    $matchedPrefix = $prefix;
                    $matchedBaseDir = $dirs[0] ?? null;
                }
            }
        }
        if (!$matchedBaseDir) {
            @error_log("ToolLoader: no PSR-4 mapping for namespace={$namespace}");
            return $tools; // Namespace not mapped by Composer
        }

        // Compute subpath under the base directory for the requested namespace
        $subPath = substr($namespace, strlen($matchedPrefix));
        $subPath = str_replace('\\', DIRECTORY_SEPARATOR, $subPath);
        // Normalize base dir to absolute if Composer returned a relative path
        if (!str_starts_with($matchedBaseDir, DIRECTORY_SEPARATOR)) {
            $matchedBaseDir = rtrim(dirname(__DIR__, 2), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($matchedBaseDir, DIRECTORY_SEPARATOR);
        }
        $toolDirectory = rtrim($matchedBaseDir, DIRECTORY_SEPARATOR) . ($subPath !== '' ? DIRECTORY_SEPARATOR . $subPath : '');
        $resolved = @realpath($toolDirectory);
        if ($resolved !== false && is_dir($resolved)) {
            $toolDirectory = $resolved;
        }
        @error_log("ToolLoader: matchedPrefix={$matchedPrefix} baseDir={$matchedBaseDir} subPath={$subPath} toolDirectory={$toolDirectory}");
        if (!is_dir($toolDirectory)) {
            @error_log("ToolLoader: toolDirectory missing: {$toolDirectory}");
            return $tools; // Target directory does not exist
        }

        // Determine directory mtime for informational purposes (cache disabled)
        $dirMtime = $this->getDirectoryMtime($toolDirectory);

        // Scan the directory for PHP files and load all classes within it
        foreach (scandir($toolDirectory) as $file) {
            $fullPath = $toolDirectory . DIRECTORY_SEPARATOR . $file;
            if (is_file($fullPath) && pathinfo($file, PATHINFO_EXTENSION) === 'php') {
                @error_log("ToolLoader: including {$fullPath}");
                require_once $fullPath;
            }
        }

        // After including all files, gather declared classes under the namespace
        $classes = [];
        foreach (get_declared_classes() as $declared) {
            if (!str_starts_with($declared, $namespace . '\\')) {
                continue;
            }
            if (!is_subclass_of($declared, Tool::class)) {
                continue;
            }
            $ref = new ReflectionClass($declared);
            if ($ref->isAbstract()) {
                continue;
            }
            if (isset($instantiated[$declared])) {
                continue;
            }
            $instantiated[$declared] = true;
            $classes[] = $declared;
        }

        // Persist cache
        $this->saveCache($namespace, $dirMtime, $classes);

        // Instantiate now
        foreach ($classes as $className) {
            $instance = $this->instantiateTool($className);
            if ($instance) {
                $tools[] = $instance;
            }
        }

        return $tools;
    }

    /**
     * Instantiate a tool class using one of the supported patterns:
     * - static create(ToolContext $context)
     * - __construct(ToolContext $context)
     * - parameterless constructor
     */
    private function instantiateTool(string $className): ?Tool
    {
        // Static factory
        if (method_exists($className, 'create')) {
            $method = new ReflectionMethod($className, 'create');
            if ($method->isStatic()) {
                $params = $method->getParameters();
                if (count($params) >= 1) {
                    $type = $params[0]->getType();
                    if ($type instanceof ReflectionNamedType && $type->getName() === ToolContext::class) {
                        return $className::create($this->context);
                    }
                }
            }
        }

        // Constructor-based instantiation
        $ref = new ReflectionClass($className);
        $ctor = $ref->getConstructor();
        if (!$ctor) {
            // parameterless
            return $ref->newInstance();
        }

        $params = $ctor->getParameters();
        if (count($params) >= 1) {
            $t0 = $params[0]->getType();
            if ($t0 instanceof ReflectionNamedType && $t0->getName() === ToolContext::class) {
                return $ref->newInstance($this->context);
            }
        }

        // No legacy constructor support; tools must use ToolContext patterns

        // Fallback: try parameterless
        if ($ctor->getNumberOfRequiredParameters() === 0) {
            return $ref->newInstance();
        }

        return null;
    }

    private function getDirectoryMtime(string $dir): int
    {
        $mtime = 0;
        foreach (scandir($dir) as $file) {
            $full = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_file($full)) {
                $mtime = max($mtime, (int)@filemtime($full));
            }
        }
        return $mtime;
    }

    private function loadCache(string $namespace): ?array
    {
        if (!file_exists($this->cacheFile)) {
            return null;
        }
        $data = @include $this->cacheFile;
        if (!is_array($data)) {
            return null;
        }
        return $data[$namespace] ?? null;
    }

    private function saveCache(string $namespace, int $dirMtime, array $classes): void
    {
        $existing = [];
        if (file_exists($this->cacheFile)) {
            $loaded = @include $this->cacheFile;
            if (is_array($loaded)) {
                $existing = $loaded;
            }
        }
        // Avoid persisting an empty class list which can cause repeated empty loads
        if (!empty($classes)) {
            $existing[$namespace] = [
                'dir_mtime' => $dirMtime,
                'classes' => array_values(array_unique($classes)),
            ];
        } else {
            unset($existing[$namespace]);
        }
        $export = '<?php return ' . var_export($existing, true) . ';';
        @file_put_contents($this->cacheFile, $export, LOCK_EX);
    }
}