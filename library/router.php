<?php
/**
 * Tiny HTTP router for the CommentsPress REST API.
 *
 * Routes are registered as (method, pattern, handler). Patterns use `{name}`
 * placeholders that match a single path segment, e.g. "/pages/{slug}/comments".
 * Matching is exact on segment count; extracted params are passed to the
 * handler as an associative array.
 *
 * The router is transport-agnostic and side-effect-free so it can be unit
 * tested without a live request. PHP 7.4 compatible.
 */

class Router
{
    /** @var array<int,array{method:string,segments:array,handler:callable}> */
    private $routes = array();

    /**
     * Register a route.
     *
     * @param string   $method  HTTP method (case-insensitive)
     * @param string   $pattern e.g. "/comments/{id}/vote"
     * @param callable $handler fn(array $params, array $context)
     */
    public function add($method, $pattern, $handler)
    {
        $this->routes[] = array(
            'method'   => strtoupper($method),
            'segments' => $this->split($pattern),
            'handler'  => $handler,
        );
        return $this;
    }

    public function get($pattern, $handler)    { return $this->add('GET', $pattern, $handler); }
    public function post($pattern, $handler)   { return $this->add('POST', $pattern, $handler); }
    public function patch($pattern, $handler)  { return $this->add('PATCH', $pattern, $handler); }
    public function put($pattern, $handler)    { return $this->add('PUT', $pattern, $handler); }
    public function delete($pattern, $handler) { return $this->add('DELETE', $pattern, $handler); }

    /** @return string[] non-empty path segments */
    private function split($path)
    {
        $path = trim((string) $path, '/');
        if ($path === '') {
            return array();
        }
        return explode('/', $path);
    }

    /**
     * Match a method + path against the registered routes.
     *
     * @return array{handler:callable,params:array}|null Null if no route matches
     *         the path at all. If the path matches but not the method, returns
     *         array('handler'=>null, 'params'=>array(), 'allowed'=>string[]) so
     *         the caller can emit 405 with an Allow header.
     */
    public function match($method, $path)
    {
        $method = strtoupper($method);
        $parts = $this->split($path);
        $pathMatchedMethods = array();

        foreach ($this->routes as $route) {
            $params = $this->matchSegments($route['segments'], $parts);
            if ($params === null) {
                continue;
            }
            $pathMatchedMethods[] = $route['method'];
            if ($route['method'] === $method) {
                return array('handler' => $route['handler'], 'params' => $params);
            }
        }

        if (!empty($pathMatchedMethods)) {
            // Path exists but method not allowed.
            return array('handler' => null, 'params' => array(), 'allowed' => array_values(array_unique($pathMatchedMethods)));
        }
        return null;
    }

    /**
     * @return array<string,string>|null extracted params, or null if no match
     */
    private function matchSegments(array $pattern, array $parts)
    {
        if (count($pattern) !== count($parts)) {
            return null;
        }
        $params = array();
        foreach ($pattern as $i => $seg) {
            if (strlen($seg) > 1 && $seg[0] === '{' && substr($seg, -1) === '}') {
                $name = substr($seg, 1, -1);
                $params[$name] = urldecode($parts[$i]);
            } elseif ($seg !== $parts[$i]) {
                return null;
            }
        }
        return $params;
    }
}
