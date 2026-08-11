# Changelog

All notable changes to this project will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-08-04

### Added
- `DynamicRulesProviderInterface` — provider contract for dynamic constraint modification
- `DynamicMetadataFactory` — decorator over Symfony's `LazyLoadingMetadataFactory` that applies providers
- `DynamicValidatorDecorator` — decorator over Symfony's `validator` service
- `SymfonyInternalsAccessor` — isolated reflection-based access to Symfony validator internals
- Auto-tagging of all `DynamicRulesProviderInterface` implementations via `_instanceof`
- Deep cloning of `ClassMetadata` via `mergeConstraints()` to prevent cache mutation
- GitHub Actions CI matrix across PHP 8.2/8.3/8.4 and Symfony 8.0/8.1/8.2

[0.1.0]: https://github.com/cryonighter/validation-override-bundle/tree/v0.1.0
