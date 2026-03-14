<?php

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class TyUpyun_Url
{
    /**
     * 生成 Token 防盗链 _upt 参数
     * _upt = substr(md5(key & etime & uriPath), 12, 8) + etime
     */
    public static function makeToken(string $key, string $uriPath, int $expireTs): string
    {
        $sign = substr(md5($key . '&' . $expireTs . '&' . $uriPath), 12, 8) . $expireTs;
        return $sign;
    }

    public static function join(string $base, string $path): string
    {
        $base = rtrim($base, '/');
        $path = '/' . ltrim($path, '/');
        return $base . $path;
    }

    /**
     * 给 URL 附加 query 参数（不覆盖已有同名参数）
     */
    public static function addQuery(string $url, array $params): string
    {
        $parts = parse_url($url);
        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        foreach ($params as $k => $v) {
            if (!array_key_exists($k, $query)) {
                $query[$k] = $v;
            }
        }

        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $user = $parts['user'] ?? '';
        $pass = isset($parts['pass']) ? ':' . $parts['pass']  : '';
        $pass = ($user || $pass) ? "$pass@" : '';
        $path = $parts['path'] ?? '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        $newQuery = http_build_query($query);
        $qs = $newQuery ? '?' . $newQuery : '';

        return ($scheme ? $scheme . '://' : '') . $user . $pass . $host . $port . $path . $qs . $fragment;
    }
}
