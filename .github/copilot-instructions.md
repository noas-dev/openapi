# Noas OpenAPI — Copilot Instructions

## Project boundaries

- This repository owns OpenAPI 3.1 generation from Noas controller metadata.
  Read [README.md](../README.md) and the local
  [OpenSpec specifications](../openspec/specs/) before changing behavior.
- Preserve compatibility with framework attributes and response contracts;
  do not add third-party runtime packages or move generator logic into the core.
- Keep PHP 8.4–8.6 compatibility, use `declare(strict_types=1);`, explicit
  reflection and small classes.

## Generated contracts

- Keep route, DTO, query, path, response and authentication metadata aligned
  with observable framework HTTP behavior. Cover Problem Details and SSE when
  their contracts change.
- HTTP bearer middleware metadata does not establish MCP tool authorization.
  Do not claim that generated schemas validate runtime payloads or describe
  security behavior the framework does not provide.
- Reset generation state between calls; generated schemas must not leak from
  one controller set into another.

## Testing and workflow

- Add focused native PHP `assert()` coverage for generated contracts in
  [tests/run.php](../tests/run.php), including relevant edge cases.
- Run `composer ci` when PHP and dependencies are available; it runs lint and
  native tests. Its lint script requires Unix `find` and `xargs`.
- Maintain this repository's own OpenSpec changes and workflows and verify
  compatibility with the actual framework candidate before release.
