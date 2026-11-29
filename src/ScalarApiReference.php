<?php

declare(strict_types=1);

namespace Noas\OpenApi;

use Noas\Http\Response;

final readonly class ScalarApiReference
{
    public function response(string $specUrl, string $title = 'API Reference'): Response
    {
        $escapedTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $encodedUrl = json_encode($specUrl, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return new Response(
            body: <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$escapedTitle}</title>
</head>
<body>
    <div id="app"></div>
    <script type="module">
        import { createApiReference } from 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.69.2/esm.js'
        createApiReference('#app', { url: {$encodedUrl} })
    </script>
</body>
</html>
HTML,
            headers: ['content-type' => 'text/html; charset=utf-8'],
        );
    }
}
