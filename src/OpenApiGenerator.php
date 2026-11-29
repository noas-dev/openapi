<?php
declare(strict_types=1);

namespace Noas\OpenApi;

use Noas\Attribute\Body;
use Noas\Attribute\Query;
use Noas\Attribute\Route;
use Noas\Attribute\UseMiddleware;
use Noas\Http\Response;
use Noas\Http\SseStream;
use Noas\Middleware\BearerTokenMiddleware;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

final class OpenApiGenerator
{
    /** @var array<string, array<string, mixed>> */
    private array $schemas = [];

    /**
     * Génère la spécification OpenAPI 3.1.0 sous forme de tableau associatif
     * @param list<class-string> $controllers
     * @return array<string, mixed>
     */
    public function generate(
        array $controllers,
        string $title = 'Noas API',
        string $version = '1.0.0'
    ): array {
        $this->schemas = [
            'Noas.Http.ProblemDetails' => [
                'type' => 'object',
                'required' => ['type', 'title', 'status', 'detail'],
                'properties' => [
                    'type' => ['type' => 'string', 'format' => 'uri-reference', 'const' => 'about:blank'],
                    'title' => ['type' => 'string'],
                    'status' => ['type' => 'integer', 'minimum' => 400, 'maximum' => 599],
                    'detail' => ['type' => 'string'],
                    'errors' => [
                        'type' => 'object',
                        'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
            ],
        ];
        $paths = [];

        foreach ($controllers as $controllerClass) {
            $reflection = new ReflectionClass($controllerClass);
            $classAuth = $this->hasBearerMiddleware($reflection->getAttributes(UseMiddleware::class));

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $routeAttrs = $method->getAttributes(Route::class);
                if (empty($routeAttrs)) {
                    continue;
                }

                /** @var Route $route */
                $route = $routeAttrs[0]->newInstance();
                $httpMethod = strtolower($route->method);
                $isProtected = $classAuth || $this->hasBearerMiddleware($method->getAttributes(UseMiddleware::class));

                $paths[$route->path][$httpMethod] = $this->buildOperation($method, $route->path, $isProtected);
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => $title,
                'version' => $version,
            ],
            'paths' => empty($paths) ? (object) [] : $paths,
            'components' => [
                'schemas' => $this->schemas,
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'JWT',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOperation(ReflectionMethod $method, string $path, bool $isProtected): array
    {
        $parameters = [];
        $requestBody = null;

        // 1. Extraction des paramètres d'URL dynamiques (ex: /api/tasks/{id})
        if (preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $path, $matches)) {
            foreach ($matches[1] as $paramName) {
                $parameters[] = [
                    'name' => $paramName,
                    'in' => 'path',
                    'required' => true,
                    'schema' => ['type' => 'string'],
                ];
            }
        }

        // 2. Analyse des paramètres de méthode (#[Body] et #[Query])
        foreach ($method->getParameters() as $param) {
            $type = $param->getType();
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            /** @var class-string $dtoClass */
            $dtoClass = $type->getName();

            if (!empty($param->getAttributes(Body::class))) {
                $schemaName = $this->registerDtoSchema($dtoClass);
                $requestBody = [
                    'required' => true,
                    'content' => [
                        'application/json' => [
                            'schema' => ['$ref' => "#/components/schemas/{$schemaName}"],
                        ],
                    ],
                ];
            } elseif (!empty($param->getAttributes(Query::class))) {
                $dtoReflection = new ReflectionClass($dtoClass);
                foreach ($dtoReflection->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
                    $parameters[] = [
                        'name' => $prop->getName(),
                        'in' => 'query',
                        'required' => !$prop->hasDefaultValue() && !($prop->getType()?->allowsNull() ?? false),
                        'schema' => ['type' => $this->mapPhpTypeToOpenApi($prop->getType())],
                    ];
                }
            }
        }

        // 3. Analyse du type de retour pour la réponse 200
        $returnType = $method->getReturnType();
        $responseSchema = ['type' => 'object'];
        if ($returnType instanceof ReflectionNamedType && !$returnType->isBuiltin()
            && !in_array($returnType->getName(), [Response::class, SseStream::class], true)
            && class_exists($returnType->getName())) {
            $schemaName = $this->registerDtoSchema($returnType->getName());
            $responseSchema = ['$ref' => "#/components/schemas/{$schemaName}"];
        }

        $problemContent = [
            'application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Noas.Http.ProblemDetails']],
        ];
        $operation = [
            'operationId' => $method->getDeclaringClass()->getShortName() . '_' . $method->getName(),
            'responses' => [
                '200' => [
                    'description' => 'Successful response',
                    'content' => $returnType instanceof ReflectionNamedType && $returnType->getName() === SseStream::class
                        ? ['text/event-stream' => ['schema' => ['type' => 'string']]]
                        : ['application/json' => ['schema' => $responseSchema]],
                ],
                '422' => ['description' => 'Validation error', 'content' => $problemContent],
                'default' => ['description' => 'HTTP error', 'content' => $problemContent],
            ],
        ];

        if (!empty($parameters)) {
            $operation['parameters'] = $parameters;
        }
        if ($requestBody !== null) {
            $operation['requestBody'] = $requestBody;
        }
        if ($isProtected) {
            $operation['security'] = [['bearerAuth' => []]];
            $operation['responses']['401'] = [
                'description' => 'Unauthorized',
                'headers' => ['WWW-Authenticate' => ['schema' => ['type' => 'string']]],
                'content' => $problemContent,
            ];
        }

        return $operation;
    }

    /**
     * @param class-string $dtoClass
     */
    private function registerDtoSchema(string $dtoClass): string
    {
        $reflection = new ReflectionClass($dtoClass);
        $shortName = $reflection->getShortName();

        if (isset($this->schemas[$shortName])) {
            return $shortName;
        }

        $properties = [];
        $required = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            $properties[$prop->getName()] = [
                'type' => $this->mapPhpTypeToOpenApi($prop->getType()),
            ];
            if (!$prop->hasDefaultValue() && !($prop->getType()?->allowsNull() ?? false)) {
                $required[] = $prop->getName();
            }
        }

        $schema = [
            'type' => 'object',
            'properties' => empty($properties) ? (object) [] : $properties,
        ];
        if (!empty($required)) {
            $schema['required'] = $required;
        }

        $this->schemas[$shortName] = $schema;
        return $shortName;
    }

    private function mapPhpTypeToOpenApi(?\ReflectionType $type): string
    {
        if (!$type instanceof ReflectionNamedType) {
            return 'string';
        }
        return match ($type->getName()) {
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            'array' => 'array',
            default => 'string',
        };
    }

    /**
     * @param list<\ReflectionAttribute<UseMiddleware>> $attributes
     */
    private function hasBearerMiddleware(array $attributes): bool
    {
        foreach ($attributes as $attr) {
            if ($attr->newInstance()->middlewareClass === BearerTokenMiddleware::class) {
                return true;
            }
        }
        return false;
    }
}
