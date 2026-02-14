<?php

declare(strict_types=1);

namespace David\Binaryrouter\Cache;

use David\Binaryrouter\SimpleBinaryRouter;

/**
 * Binary Cache Manager
 * 
 * Caches compiled router binaries to disk to avoid recompilation on each request.
 * Provides persistence and automatic cache invalidation based on route changes.
 */
class BinaryCache
{
    /** @var string Cache directory path */
    private string $cacheDir;
    
    /** @var int Cache TTL in seconds (0 = unlimited) */
    private int $ttl;
    
    /** @var bool Whether to check for route changes */
    private bool $checkChanges;

    public function __construct(string $cacheDir = __DIR__ . '/../../cache', int $ttl = 0, bool $checkChanges = true)
    {
        $this->cacheDir = rtrim($cacheDir, '/\\');
        $this->ttl = $ttl;
        $this->checkChanges = $checkChanges;
        
        // Ensure cache directory exists
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }

    /**
     * Get cached router or create new one
     * 
     * @param string $routesJson JSON routes definition
     * @param string $cacheKey Unique identifier for these routes
     * @return SimpleBinaryRouter
     */
    public function get(string $routesJson, string $cacheKey = 'default'): SimpleBinaryRouter
    {
        $cacheFile = $this->getCacheFile($cacheKey);
        $metadataFile = $this->getMetadataFile($cacheKey);
        
        // Check if valid cache exists
        if ($this->isCacheValid($cacheFile, $metadataFile, $routesJson)) {
            $binary = file_get_contents($cacheFile);
            
            // Create router from cached binary
            $router = SimpleBinaryRouter::fromBinaryFile($cacheFile);
            
            return $router;
        }
        
        // No valid cache, compile new router
        $router = new SimpleBinaryRouter($routesJson);
        
        // Save to cache
        $this->save($router, $routesJson, $cacheKey);
        
        return $router;
    }

    /**
     * Save router to cache
     * 
     * @param SimpleBinaryRouter $router The router to cache
     * @param string $routesJson Original routes JSON
     * @param string $cacheKey Cache identifier
     */
    public function save(SimpleBinaryRouter $router, string $routesJson, string $cacheKey = 'default'): void
    {
        $cacheFile = $this->getCacheFile($cacheKey);
        $metadataFile = $this->getMetadataFile($cacheKey);
        
        // Save binary
        $router->saveToFile($cacheFile);
        
        // Save metadata for validation
        $metadata = [
            'routes_hash' => hash('sha256', $routesJson),
            'created_at' => time(),
            'ttl' => $this->ttl,
            'php_version' => PHP_VERSION,
            'platform' => PHP_OS_FAMILY,
        ];
        
        file_put_contents($metadataFile, json_encode($metadata));
    }

    /**
     * Check if cache is valid
     */
    private function isCacheValid(string $cacheFile, string $metadataFile, string $routesJson): bool
    {
        if (!file_exists($cacheFile) || !file_exists($metadataFile)) {
            return false;
        }
        
        // Check TTL
        if ($this->ttl > 0) {
            $mtime = filemtime($cacheFile);
            if ($mtime === false || (time() - $mtime) > $this->ttl) {
                return false;
            }
        }
        
        // Check if routes have changed
        if ($this->checkChanges) {
            $metadata = json_decode(file_get_contents($metadataFile), true);
            if ($metadata === null) {
                return false;
            }
            
            // Validate routes hash
            if (isset($metadata['routes_hash'])) {
                $currentHash = hash('sha256', $routesJson);
                if ($metadata['routes_hash'] !== $currentHash) {
                    return false;
                }
            }
            
            // Check PHP version compatibility
            if (isset($metadata['php_version'])) {
                $cachedVersion = explode('.', $metadata['php_version'])[0] . '.' . explode('.', $metadata['php_version'])[1];
                $currentVersion = explode('.', PHP_VERSION)[0] . '.' . explode('.', PHP_VERSION)[1];
                if ($cachedVersion !== $currentVersion) {
                    return false;
                }
            }
        }
        
        return true;
    }

    /**
     * Clear cache for specific key or all cache
     */
    public function clear(?string $cacheKey = null): void
    {
        if ($cacheKey !== null) {
            $cacheFile = $this->getCacheFile($cacheKey);
            $metadataFile = $this->getMetadataFile($cacheKey);
            
            if (file_exists($cacheFile)) {
                unlink($cacheFile);
            }
            if (file_exists($metadataFile)) {
                unlink($metadataFile);
            }
        } else {
            // Clear all cache
            $files = glob($this->cacheDir . '/*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * Get cache statistics
     */
    public function getStats(): array
    {
        $files = glob($this->cacheDir . '/*.bin');
        $totalSize = 0;
        $count = 0;
        $oldest = null;
        $newest = null;
        
        foreach ($files as $file) {
            $size = filesize($file);
            $mtime = filemtime($file);
            
            $totalSize += $size;
            $count++;
            
            if ($oldest === null || $mtime < $oldest) {
                $oldest = $mtime;
            }
            if ($newest === null || $mtime > $newest) {
                $newest = $mtime;
            }
        }
        
        return [
            'count' => $count,
            'total_size_bytes' => $totalSize,
            'total_size_mb' => round($totalSize / 1024 / 1024, 2),
            'oldest_cached' => $oldest ? date('Y-m-d H:i:s', $oldest) : null,
            'newest_cached' => $newest ? date('Y-m-d H:i:s', $newest) : null,
            'cache_directory' => $this->cacheDir,
        ];
    }

    /**
     * Get cache file path
     */
    private function getCacheFile(string $cacheKey): string
    {
        $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '_', $cacheKey);
        return $this->cacheDir . '/router_' . $safeKey . '.bin';
    }

    /**
     * Get metadata file path
     */
    private function getMetadataFile(string $cacheKey): string
    {
        $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '_', $cacheKey);
        return $this->cacheDir . '/router_' . $safeKey . '.json';
    }

    /**
     * Get list of cached routes
     */
    public function listCached(): array
    {
        $files = glob($this->cacheDir . '/*.json');
        $cached = [];
        
        foreach ($files as $metadataFile) {
            $cacheKey = basename($metadataFile, '.json');
            $cacheKey = preg_replace('/^router_/', '', $cacheKey);
            
            $metadata = json_decode(file_get_contents($metadataFile), true);
            if ($metadata !== null) {
                $cached[$cacheKey] = [
                    'created_at' => $metadata['created_at'] ?? null,
                    'php_version' => $metadata['php_version'] ?? null,
                    'platform' => $metadata['platform'] ?? null,
                ];
            }
        }
        
        return $cached;
    }
}
