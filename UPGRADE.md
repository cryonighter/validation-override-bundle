# Upgrade Guide

## Upgrading Symfony

This bundle relies on reflection over private properties of Symfony internals.
When upgrading Symfony (even minor versions), verify the following:

### Checklist

1. `TraceableValidator` still has property `validator` (or `decorated`/`inner`)
    - File: `vendor/symfony/validator/Validator/TraceableValidator.php`

2. `RecursiveValidator` still has a property implementing `MetadataFactoryInterface`
    - File: `vendor/symfony/validator/Validator/RecursiveValidator.php`

3. `ClassMetadata::mergeConstraints()` still copies all constraints and member metadata
    - File: `vendor/symfony/validator/Mapping/ClassMetadata.php`

4. Run the full test suite after upgrading:
   ```bash
   vendor/bin/phpunit
   ```

### Known compatible versions
- symfony/validator: ^8.0
