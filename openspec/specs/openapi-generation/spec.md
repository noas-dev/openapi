# OpenAPI generation Specification

## Purpose

Describe OpenAPI 3.1 generation from framework controller attributes and interactive documentation responses.

## Requirements

### Requirement: Route and DTO discovery
The generator SHALL inspect public controller methods with framework route attributes and emit OpenAPI 3.1 paths and operations. It SHALL generate path parameters, JSON request body schemas, query parameters and response DTO schemas from supported reflected types and attributes.

#### Scenario: Body DTO
- **WHEN** a routed method has a Body DTO and returns that DTO type
- **THEN** its request and successful JSON response refer to the generated DTO schema

#### Scenario: Path parameter
- **WHEN** a route contains an ID placeholder
- **THEN** the corresponding operation contains a required path parameter

### Requirement: HTTP errors and bearer metadata
The generator SHALL include the shared Problem Details schema and document validation and default HTTP error responses using `application/problem+json`. Controller-level or method-level bearer middleware SHALL add bearer security and a 401 response with a `WWW-Authenticate` header. HTTP middleware metadata SHALL NOT be presented as MCP tool authorization.

#### Scenario: Protected operation
- **WHEN** a route or its controller declares bearer middleware
- **THEN** the operation includes bearer security and a 401 Problem Details response

### Requirement: Streaming and generation isolation
An SSE return type SHALL be documented as `text/event-stream` rather than as a JSON DTO. Each generation SHALL reset collected DTO schemas so prior calls do not leak into later documents.

#### Scenario: SSE response
- **WHEN** a controller method returns `SseStream`
- **THEN** its successful response uses `text/event-stream` and no `SseStream` DTO schema is generated

#### Scenario: Empty subsequent generation
- **WHEN** the same generator first processes controllers and then generates a document for an empty controller list
- **THEN** the second document has empty paths and no DTO schemas retained from the first call

### Requirement: Interactive Scalar documentation
The extension SHALL provide an HTML response for Scalar API Reference, accepting an OpenAPI document URL and an optional page title. The application SHALL choose and register the documentation route and provide the document endpoint. Scalar SHALL load in the browser from a version-pinned jsDelivr module; displaying the interactive documentation requires browser access to the CDN and document URL.

#### Scenario: Documentation response
- **WHEN** an application requests a Scalar response with a document URL and title
- **THEN** the response has status 200, content type `text/html; charset=utf-8`, and configures Scalar to load that document

#### Scenario: Escaping response content
- **WHEN** the document URL or title contains HTML or script-sensitive characters
- **THEN** those values are encoded safely in their respective HTML and JavaScript contexts

#### Scenario: Cross-origin document
- **WHEN** the OpenAPI document is served from another origin
- **THEN** its server must permit browser access through CORS
