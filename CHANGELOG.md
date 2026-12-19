# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Versions up to 1.13 were tagged with two digits (`1.0` to `1.13`).

## [Unreleased]

## [2.0.1] - 2026-12-19

Bug fix release. No signature changed and no minimum version raised. Containers with a dot-notation dependency (`dependsOn('user.id', 2)`) now validate and save their children when the relation matches, and the detail page can show or hide them differently than before (see Fixed).

### Fixed

- A `BelongsTo` field inside a container offers its options again, in the create and in the edit form (#31). Deleting a `File` or `Image` inside a container no longer answers 404 (#23). Nova looks these fields up by their attribute on their own routes (associatable options, deleting a field, Trix attachments); `HasDependencies` did not recognize Nova 4's invokable controllers there and did not hand the container's children to the resource (alexwenzel/nova-components#53, #74, #75). Compatibility risk: none for saving and validating, these routes are the only ones that changed. An app that overrides the protected `doesRouteRequireChildFields()` and copied its old body does not get the fix; call `parent::` or `isDependencyLookupRoute()` there.
- A dependency in dot notation on a `BelongsTo` field (`dependsOn('user.id', 2)`, as in the readme) is now checked against the value the form submits (validation) and against the related resource (detail page). Before, the validation read an unrelated request input named like the property (`id`) and the detail page compared the **record's own** `id`, so the rules of the children never applied and the detail page showed or hid the container for the wrong record (alexwenzel/nova-components#83). Compatibility risk: containers with dot notation now validate and save their children when the relation matches, and the detail page can show or hide them differently than before. Dependencies without a dot are not affected.
- `ActionHasDependencies::validateFields()` works when Nova calls it. It passed no request to `fields()` (an `ArgumentCountError` on Nova 4) and `fieldsForValidation()` returned nothing, so an action modal that is not served by the plugin's `ActionController` could not be validated. The children of an earlier validation are no longer kept on the action. The plugin's own controller path is unchanged (alexwenzel/nova-components#54). No signature changed; the protected `fieldsForValidation()` now returns its fields instead of `null`, which only matters to a subclass that relied on the old return value.

## [2.0.0] - 2026-12-19

Major release. **Breaking:** classes that override `resolve()`, `resolveForDisplay()`, `getRules()`, `getCreationRules()`, `getUpdateRules()`, `availableFields()` or `ActionController::store()` must declare the same return types (see Fixed). Containers with several dependencies, empty values and `'0'` are now evaluated the same way in the form, the validation and the detail page, which can show or hide a container differently than 1.13 (see Changed and Fixed).

### Added

- PHPUnit test suite (Orchestra Testbench) and CI: `composer validate` and `php -l` on PHP 8.0 to 8.4, PHPUnit matrix for Laravel 8 to 11 with Nova 4.
- Shared table of dependency cases that checks the form logic (Vitest), the server-side validation and the detail view against the same expectations, including values as a real Nova form submits them.
- This changelog and a release workflow; every pull request records its change here.

### Changed

- The form's visibility logic moved from `FormField.vue` into `resources/js/dependencies.js` (no behaviour change), covered by Vitest tests in CI.
- Rewritten readme with compatibility table, recipes and known limitations.
- Composer archives no longer contain development files (tests, CI, docs, agent rules).
- The frontend build is reproducible: `dist/` is rebuilt against a fixed Nova version, so later rebuilds are byte-identical. The compiled code changed, the behaviour did not.
- Allows Laravel 13 (`laravel/framework` `^13.0`, contributed in #64). Laravel 12 and 13 need Nova 5, which the CI does not cover yet; reported working with Laravel 13 / Nova 5 / PHP 8.5.
- Dependency values are normalized before they are compared, the same way in the form, the validation and the detail page: `true`/`false` become `'1'`/`'0'`, numbers become strings, strings are trimmed, a backed enum becomes its value. `'1'`, `1` and `true` are therefore equal.
- If both values are numeric, they are compared as numbers: `'10.00'` equals `10`, `'01'` equals `1`, `'1e1'` equals `10`; `dependsOnNullOrZero` accepts any numeric zero such as `'0.0'`. Other values are compared strictly.
- An empty array (`[]`, also the `'[]'` an empty multi-select submits) counts as empty.
- An unchecked `Boolean` field (`false`, submitted as `'0'`) counts as filled: it satisfies `dependsOnNotEmpty` and no longer `dependsOnEmpty`. Use `dependsOn('flag', true)` or `dependsOn('flag', false)` for checkboxes.
- Strings that contain only whitespace count as empty in the form too, as they already did on the server.

### Fixed

- A container with several dependencies is shown in the form and on the detail page only when **all** of them are met, as the validation already required. Before, one met dependency showed it (alexwenzel/nova-components#36).
- A field that has never been filled no longer satisfies `dependsOnNotEmpty`, `dependsOn('field', $value)` or `dependsOnIn` (alexwenzel/nova-components#37).
- Empty values: `dependsOn('field', 0)` is no longer met by an empty field, a stored `null` or `''` no longer shows `dependsOnIn` and `dependsOnNotEmpty` containers on the detail page, and `dependsOnNot` with an empty field now also applies the container's validation rules, not only shows it (alexwenzel/nova-components#38).
- `'0'` counts as filled in the form, the validation and the detail page alike, and `dependsOnIn` / `dependsOnNotIn` treat `'1'` and `1` as equal in the form too (alexwenzel/nova-components#46).
- Compatibility with Nova 5: `DependencyContainer::resolve()`, `resolveForDisplay()`, `getRules()`, `getCreationRules()`, `getUpdateRules()`, `HasDependencies::availableFields()` and `ActionController::store()` declare the return types of their Nova parents (contributed in #59). Classes that override these methods must declare the same return types.

## [1.13] - 2025-03-25

### Changed

- `composer.json` allows Laravel 12 and Nova 5.

## [1.12] - 2024-06-02

### Fixed

- `dependsOn()` with a backed enum as value is now satisfied during validation.
- Validation rules of fields inside a container are read through the fields' rule methods, so creation and update rules apply correctly.

## [1.11] - 2024-05-11

### Changed

- `composer.json` allows Laravel 11.

## [1.10] - 2023-03-12

### Fixed

- Validation rules of fields inside a container with `dependsOnIn()` / `dependsOnNotIn()` were ignored (#29).

## [1.9] - 2023-03-11

### Fixed

- Visibility in the form for `dependsOnIn()`, `dependsOnNotIn()` and `dependsOnNullOrZero()`.
- JavaScript error "Cannot read properties of null (reading 'attribute')" (#26).

## [1.8] - 2023-02-20

### Changed

- `composer.json` allows Laravel 10.
- Readme improved.

### Fixed

- Nova's `validateFields()` of actions without `ActionHasDependencies` was not called, because the package replaced every action request.

## [1.7] - 2022-11-09

### Changed

- `composer.json` allows Laravel 8.

### Fixed

- The field script was registered twice.

## [1.6] - 2022-07-14

### Fixed

- Poor form performance caused by an unnecessary recursive loop.

## [1.5] - 2022-07-13

### Added

- Support for `Aqjw\MedialibraryField\Fields\Medialibrary` fields inside a container.

## [1.4] - 2022-07-07

### Added

- Support for `ebess/advanced-nova-media-library` fields inside a container.

## [1.3] - 2022-07-04

### Fixed

- Validation of fields inside nested containers.

## [1.2] - 2022-06-20

### Added

- `dependsOnIn()` and `dependsOnNotIn()`.

## [1.1] - 2022-06-14

### Fixed

- Actions with dependency containers failed because `ActionRequest::validateFields()` was called without the `NovaRequest` argument.

## [1.0] - 2022-05-08

### Added

- Initial release: working copy of [epartment/nova-dependency-container](https://github.com/epartment/nova-dependency-container) for Nova 4 and PHP 8.

[Unreleased]: https://github.com/alexwenzel/nova-dependency-container/compare/2.0.1...HEAD
[2.0.1]: https://github.com/alexwenzel/nova-dependency-container/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/alexwenzel/nova-dependency-container/compare/1.13...2.0.0
[1.13]: https://github.com/alexwenzel/nova-dependency-container/compare/1.12...1.13
[1.12]: https://github.com/alexwenzel/nova-dependency-container/compare/1.11...1.12
[1.11]: https://github.com/alexwenzel/nova-dependency-container/compare/1.10...1.11
[1.10]: https://github.com/alexwenzel/nova-dependency-container/compare/1.9...1.10
[1.9]: https://github.com/alexwenzel/nova-dependency-container/compare/1.8...1.9
[1.8]: https://github.com/alexwenzel/nova-dependency-container/compare/1.7...1.8
[1.7]: https://github.com/alexwenzel/nova-dependency-container/compare/1.6...1.7
[1.6]: https://github.com/alexwenzel/nova-dependency-container/compare/1.5...1.6
[1.5]: https://github.com/alexwenzel/nova-dependency-container/compare/1.4...1.5
[1.4]: https://github.com/alexwenzel/nova-dependency-container/compare/1.3...1.4
[1.3]: https://github.com/alexwenzel/nova-dependency-container/compare/1.2...1.3
[1.2]: https://github.com/alexwenzel/nova-dependency-container/compare/1.1...1.2
[1.1]: https://github.com/alexwenzel/nova-dependency-container/compare/1.0...1.1
[1.0]: https://github.com/alexwenzel/nova-dependency-container/releases/tag/1.0
