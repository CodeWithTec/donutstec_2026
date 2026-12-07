<?php
/**
 * Router for PHP built-in server — doc root is ~/Sites/donutstec/
 * Blocks sensitive paths, serves app.
 */

// Hard memory guard
ini_set('memory_limit', '128M');
set_time_limit(10);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = urldecode($uri);

/* ============================================================
 *  SECURITY — block sensitive paths FIRST
 * ============================================================ */
$blockedPatterns = [
    '#^/config(/|$)#',
    '#^/database(/|$)#',
    '#^/logs(/|$)#',
    '#^/backups(/|$)#',
    '#^/vendor(/|$)#',
    '#^/.git(/|$)#',
    '#^/.env#',
    '#\.(sql|md|log|env|ini|sh|bak|swp|lock)$#i',
    '#/(\.htaccess|composer\.json|composer\.lock|router\.php)$#i',

    /* includes/ — allow only known-safe handler endpoints */
    '#^/includes/(?!auth\.php$|password_reset\.php$).*#',
];

foreach ($blockedPatterns as $pattern) {
    if (preg_match($pattern, $uri)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html><head><title>403 Forbidden</title></head>'
           . '<body style="font-family:Segoe UI,sans-serif;padding:60px;text-align:center;background:#F8F9FC;">'
           . '<h1 style="color:#dc3545;font-size:3rem;margin:0 0 1rem 0;">403</h1>'
           . '<h2 style="color:#151B54;margin:0 0 1rem 0;">Forbidden</h2>'
           . '<p style="color:#6C757D;">You do not have permission to access this resource.</p>'
           . '<p><a href="/" style="color:#1E90FF;text-decoration:none;">← Go home</a></p>'
           . '</body></html>';
        return true;
    }
}

/* ============================================================
 *  Serve real files
 * ============================================================ */
$filePath = __DIR__ . $uri;

if ($uri !== '/' && file_exists($filePath) && !is_dir($filePath)) {
    if (preg_match('/\.php$/', $uri)) {
        if (basename($filePath) === 'router.php') {
            http_response_code(404);
            return true;
        }
        require $filePath;
        return true;
    }
    return false; // static asset
}

/* ============================================================
 *  Directory → index.php
 * ============================================================ */
if ($uri !== '/' && is_dir($filePath)) {
    $index = rtrim($filePath, '/') . '/index.php';
    if (file_exists($index)) {
        require $index;
        return true;
    }
    http_response_code(403);
    return true;
}

/* ============================================================
 *  Homepage
 * ============================================================ */
if ($uri === '/' || $uri === '') {
    require __DIR__ . '/public/index.php';
    return true;
}

/* ============================================================
 *  Blog: /blog/slug → public/blog-post.php
 * ============================================================ */
if (preg_match('#^/blog/([a-z0-9\-]+)/?$#i', $uri, $m)) {
    $_GET['slug'] = $m[1];
    require __DIR__ . '/public/blog-post.php';
    return true;
}

/* ============================================================
 *  Sections: /services → public/services.php
 * ============================================================ */
if (preg_match('#^/(services|portfolio|blog|about|contact|quote|login|register|forgot-password|reset-password|verify-2fa)/?$#i', $uri, $m)) {
    $file = __DIR__ . '/public/' . $m[1] . '.php';
    if (file_exists($file)) {
        require $file;
        return true;
    }
}

/* ============================================================
 *  Fallback: public/<path>.php
 * ============================================================ */
if (preg_match('#^/([a-z0-9\-_]+)/?$#i', $uri, $m)) {
    $file = __DIR__ . '/public/' . $m[1] . '.php';
    if (file_exists($file)) {
        require $file;
        return true;
    }
}

/* ============================================================
 *  Root-level PHP files (sitemap.php, etc.)
 * ============================================================ */
$rootPhp = __DIR__ . $uri;
if (preg_match('#^/[a-zA-Z0-9_\-]+\.php$#', $uri) && file_exists($rootPhp)) {
    require $rootPhp;
    return true;
}

/* ============================================================
 *  Root-level static files (robots.txt, favicon.ico, etc.)
 * ============================================================ */
if (file_exists($rootPhp) && is_file($rootPhp) && !is_dir($rootPhp)) {
    return false; // let PHP built-in server stream it
}

/* ============================================================
 *  404
 * ============================================================ */
http_response_code(404);
$f = __DIR__ . '/public/404.php';
if (file_exists($f)) {
    require $f;
} else {
    echo '<h1>404 Not Found</h1>';
}
return true;