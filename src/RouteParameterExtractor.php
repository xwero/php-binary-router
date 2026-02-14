<?php

declare(strict_types=1);

namespace David\Binaryrouter;

/**
 * Route Parameter Extractor
 * 
 * Extracts named parameters from URL paths based on route patterns.
 * Works alongside SimpleBinaryRouter to provide full route matching with parameter extraction.
 */
class RouteParameterExtractor
{
    /** @var array<string, string> Route patterns indexed by name */
    private array $routes;

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    /**
     * Extract parameters from a path based on matched route
     * 
     * @param string $path The URL path to parse
     * @param string $routeName The matched route name
     * @return array<string, string> Extracted parameters
     */
    public function extract(string $path, string $routeName): array
    {
        if (!isset($this->routes[$routeName])) {
            return [];
        }

        $pattern = $this->routes[$routeName];
        return $this->extractFromPattern($path, $pattern);
    }

    /**
     * Extract parameters matching any route pattern
     * Returns the first matching route with its parameters
     * 
     * @param string $path The URL path to parse
     * @return array|null ['route' => name, 'params' => [...]] or null if no match
     */
    public function extractFirstMatch(string $path): ?array
    {
        $normalizedPath = '/' . ltrim($path, '/');
        
        foreach ($this->routes as $routeName => $pattern) {
            $params = $this->extractFromPattern($normalizedPath, $pattern);
            if ($params !== null) {
                return [
                    'route' => $routeName,
                    'params' => $params,
                ];
            }
        }
        
        return null;
    }

    /**
     * Extract parameters from a specific pattern
     * 
     * @param string $path The URL path
     * @param string $pattern The route pattern (e.g., "/users/{id}/posts/{postId}")
     * @return array<string, string>|null Parameters if pattern matches, null otherwise
     */
    public function extractFromPattern(string $path, string $pattern): ?array
    {
        $normalizedPath = '/' . ltrim($path, '/');
        $normalizedPattern = '/' . ltrim($pattern, '/');
        
        // Parse pattern to identify parameter positions
        $patternParts = $this->parsePattern($normalizedPattern);
        $pathParts = explode('/', trim($normalizedPath, '/'));
        
        if (count($patternParts) !== count($pathParts)) {
            return null;
        }
        
        $params = [];
        
        foreach ($patternParts as $index => $part) {
            if ($part['type'] === 'literal') {
                if (!isset($pathParts[$index]) || $pathParts[$index] !== $part['value']) {
                    return null;
                }
            } elseif ($part['type'] === 'param') {
                if (!isset($pathParts[$index])) {
                    return null;
                }
                
                $paramName = $part['name'];
                $paramValue = $pathParts[$index];
                
                // Validate parameter if constraints exist
                if (isset($part['constraint'])) {
                    if (!preg_match($part['constraint'], $paramValue)) {
                        return null;
                    }
                }
                
                $params[$paramName] = $paramValue;
            }
        }
        
        return $params;
    }

    /**
     * Parse a route pattern into segments
     * 
     * Supports:
     * - Literal segments: "users", "posts"
     * - Named parameters: "{id}", "{slug}"
     * - Parameters with constraints: "{id:\d+}", "{slug:[a-z-]+}"
     * 
     * @param string $pattern Route pattern
     * @return array Parsed segments
     */
    private function parsePattern(string $pattern): array
    {
        $parts = explode('/', trim($pattern, '/'));
        $result = [];
        
        foreach ($parts as $part) {
            if (empty($part)) {
                continue;
            }
            
            // Check if it's a parameter
            if (preg_match('/^\{([^}]+)\}$/', $part, $matches)) {
                $paramDef = $matches[1];
                
                // Check for constraint: {id:\d+}
                if (strpos($paramDef, ':') !== false) {
                    list($name, $constraint) = explode(':', $paramDef, 2);
                    $result[] = [
                        'type' => 'param',
                        'name' => $name,
                        'constraint' => '/' . $constraint . '/',
                    ];
                } else {
                    $result[] = [
                        'type' => 'param',
                        'name' => $paramDef,
                        'constraint' => null,
                    ];
                }
            } else {
                $result[] = [
                    'type' => 'literal',
                    'value' => $part,
                ];
            }
        }
        
        return $result;
    }

    /**
     * Get all parameters for a route
     * 
     * @param string $routeName Route name
     * @return array Parameter names for the route
     */
    public function getRouteParameters(string $routeName): array
    {
        if (!isset($this->routes[$routeName])) {
            return [];
        }
        
        $pattern = $this->routes[$routeName];
        $patternParts = $this->parsePattern($pattern);
        
        $params = [];
        foreach ($patternParts as $part) {
            if ($part['type'] === 'param') {
                $params[] = $part['name'];
            }
        }
        
        return $params;
    }

    /**
     * Check if a route has parameters
     * 
     * @param string $routeName Route name
     * @return bool True if route has parameters
     */
    public function hasParameters(string $routeName): bool
    {
        return count($this->getRouteParameters($routeName)) > 0;
    }

    /**
     * Build URL from route name and parameters
     * 
     * @param string $routeName Route name
     * @param array $params Route parameters
     * @return string|null Built URL or null if route not found
     */
    public function buildUrl(string $routeName, array $params = []): ?string
    {
        if (!isset($this->routes[$routeName])) {
            return null;
        }
        
        $pattern = $this->routes[$routeName];
        $url = $pattern;
        
        // Replace parameters in pattern
        foreach ($params as $name => $value) {
            // Handle both {name} and {name:constraint} formats
            $url = preg_replace('/\{' . preg_quote($name, '/') . '(:[^}]*)?\}/', $value, $url);
        }
        
        return $url;
    }
}
