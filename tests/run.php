<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Noas\Attribute\Body;
use Noas\Attribute\Route;
use Noas\Attribute\UseMiddleware;
use Noas\Http\SseStream;
use Noas\Middleware\BearerTokenMiddleware;
use Noas\OpenApi\OpenApiGenerator;
use Noas\OpenApi\ScalarApiReference;

final readonly class OpenApiTestDto
{
    public function __construct(public string $title) {}
}
#[UseMiddleware(BearerTokenMiddleware::class)]
final readonly class OpenApiClassController
{
    #[Route('POST', '/items')]
    public function create(#[Body] OpenApiTestDto $dto): OpenApiTestDto
    {
        return $dto;
    }
}
final readonly class OpenApiMethodController
{
    #[Route('GET', '/items/{id}')]
    #[UseMiddleware(BearerTokenMiddleware::class)]
    public function show(int $id): OpenApiTestDto
    {
        return new OpenApiTestDto((string) $id);
    }
    #[Route('GET', '/events')]
    public function events(): SseStream
    {
        return new SseStream(static function (): Generator {
            yield 'tick' => ['ok' => true];
        });
    }
}

$generator = new OpenApiGenerator();
$spec = $generator->generate([OpenApiClassController::class, OpenApiMethodController::class]);
assert($spec['openapi'] === '3.1.0');
/** @var array<string, array<string, mixed>> $paths */
$paths = $spec['paths'];
foreach ([['/items', 'post'], ['/items/{id}', 'get']] as [$path, $method]) {
    /** @var array<string, mixed> $operation */
    $operation = $paths[$path][$method];
    assert($operation['security'] === [['bearerAuth' => []]]);
    /** @var array<int|string, array<string, mixed>> $responses */
    $responses = $operation['responses'];
    foreach ([401, 422, 'default'] as $status) {
        assert($responses[$status]['content'] === [
            'application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Noas.Http.ProblemDetails']],
        ]);
    }
}
/** @var array<string, mixed> $components */
$components = $spec['components'];
/** @var array<string, array<string, mixed>> $schemas */
$schemas = $components['schemas'];
assert(isset($schemas['OpenApiTestDto'], $schemas['Noas.Http.ProblemDetails']));
/** @var array<string, array<string, mixed>> $problemProperties */
$problemProperties = $schemas['Noas.Http.ProblemDetails']['properties'];
assert($problemProperties['type']['format'] === 'uri-reference');
assert($problemProperties['errors']['additionalProperties'] === ['type' => 'array', 'items' => ['type' => 'string']]);
/** @var array<string, mixed> $stream */
$stream = $paths['/events']['get'];
assert(!isset($stream['security']));
/** @var array<int, array<string, mixed>> $streamResponses */
$streamResponses = $stream['responses'];
assert($streamResponses[200]['content'] === ['text/event-stream' => ['schema' => ['type' => 'string']]]);
assert(!isset($schemas['SseStream']));
$empty = $generator->generate([]);
assert($empty['paths'] instanceof stdClass);
assert(!str_contains(json_encode($empty, JSON_THROW_ON_ERROR), 'OpenApiTestDto'));

$reference = new ScalarApiReference();
$page = $reference->response('/custom/openapi.json?version=1&format=json', 'Tasks & API');
assert($page->status === 200 && $page->headers['content-type'] === 'text/html; charset=utf-8');
assert(is_string($page->body) && str_contains($page->body, '<title>Tasks &amp; API</title>'));
assert(str_contains($page->body, 'createApiReference') && str_contains($page->body, '/custom/openapi.json?version=1\u0026format=json'));
$escaped = $reference->response('</script><script>alert("x")</script>', '<img src=x>');
assert(is_string($escaped->body) && str_contains($escaped->body, '&lt;img src=x&gt;'));
assert(!str_contains($escaped->body, '</script><script>') && str_contains($escaped->body, '\u003C/script\u003E'));

echo "OpenAPI attribute discovery, bearer security, Problem Details, SSE and Scalar documentation passed.\n";
