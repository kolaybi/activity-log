# Changelog

All notable changes to this project will be documented in this file.

## [v2.0.0](https://github.com/kolaybi/activity-log/compare/v1.4.0...v2.0.0)  (2026-12-22)

### Breaking
- Activities record a required subject and an optional target; see [UPGRADE](UPGRADE.md).
- `ActivityContextProvider::creatorId()` is replaced by `creator(): ?Model`; creator models must implement `ActivityActor`.
- Parameters are stored in `subject`, `target` and `details` groups.
- `entry` renders only on activities loaded through `visibleTo()`, `visibleAcrossTenantsTo()` or `unrestricted()`, and may return `null`.

### Added
- Polymorphic `creator_type` / `creator_id`, `subject_type` / `subject_id` and `target_type` / `target_id` columns.
- `by(?Model $actor)` to set the creator explicitly; `by(null)` records the system.
- `ActivityVisibility` contract and `NullVisibility` default; `visibleTo()`, `visibleAcrossTenantsTo()` and `unrestricted()` scopes with tenant isolation.
- Query scopes `involving()`, `forSubject()`, `forTarget()`, `byCreator()`, `inGroup()`, `ofType()`, `between()`, `forTenant()` and `latestFirst()`.
- `HasActivities` trait with `activitiesAsSubject()`, `activitiesAsTarget()` and `activities()`.
- `full` / `subject` / `target` sentence variants chosen by what the viewer may open.
- Markdown escaping of parameter values and creator names, configurable through `entry_format`.
- "System" and "Deleted user" creator labels in `en` and `tr`, publishable with `activity-log-lang`.
- `UPGRADE.md`.
- Indexes for newest-first feeds per tenant, creator and record, and for date ranges.
- Laravel 13 is tested (Testbench 11).

### Changed
- Id and `created_at` are set when `log()` is called, so queued writes keep the event time and a retried job cannot duplicate a row.
- A failed write is reported and swallowed on in-process queue connections and fails the job on real queues.
- `creator()` is a `MorphTo` relation that includes soft-deleted creators.
- Id columns are strings and every package query binds ids as strings.
- Scope columns are table-qualified, so feeds can be joined with other tables.
- Contracts are bound with `scoped()` instead of `singleton()`.
- `parameters`, `subject_*` and `target_*` are hidden from serialisation.
- Logging with an unsaved creator, subject or target throws `UnsavedRecordException`.
- Invalid activities throw `CreatorIsNotAnActorException`, `UnsavedRecordException`, `DuplicateParameterKeysException` or `ReservedParameterKeysException`, all extending the abstract `InvalidActivityException`.

### Removed
- `columns.creator` config option.

## [v1.4.0](https://github.com/kolaybi/activity-log/compare/v1.3.1...v1.4.0)  (2026-04-04)

### Added
- `ActivityParameterResolver` contract for extensible entry formatting. Consuming apps bind their own resolver via config instead of overriding the model `entry()` accessor.
- `NullParameterResolver` default implementation (returns parameters as-is).
- `creator` relation on `Activity` model using auth config for the User model and the package's `columns.creator` config for the foreign key.

## [v1.3.1](https://github.com/kolaybi/activity-log/compare/v1.3.0...v1.3.1)  (2026-04-02)

### Added
- Laravel 13 support.

## [v1.3.0](https://github.com/kolaybi/activity-log/compare/v1.2.0...v1.3.0)  (2026-03-11)

### Added
- `withoutTenant()` fluent method on `AbstractActivity` to bypass tenant logging per invocation.
- `shouldLogTenant()` overridable method on `AbstractActivity` to permanently disable tenant logging for specific activity types.

## [v1.2.0](https://github.com/kolaybi/activity-log/compare/v1.1.0...v1.2.0)  (2026-03-06)

### Added
- Configurable `columns.creator` and `columns.tenant` options to customize the creator and tenant column names used by the package.

## [v1.1.0](https://github.com/kolaybi/activity-log/compare/v1.0.0...v1.1.0)  (2026-03-05)

### Added
- `migrations` config option (default `true`) to control automatic migration loading. Set to `false` when the consuming app provides its own custom migration.

## [v1.0.0](https://github.com/kolaybi/activity-log/commits/v1.0.0)  (2026-03-04)

### Added
- `AbstractActivity` base class with queue dispatch and eager context resolution.
- `Activity` Eloquent model with ULID primary keys, soft deletes, and i18n entry resolution.
- `ActivityContextProvider` contract for supplying creator and tenant context.
- `ActivityGroup` marker interface for app-defined activity group enums.
- `NullContextProvider` default implementation (returns null for both creator and tenant).
- `ActivityLogServiceProvider` with config merging, context binding, and publishable migrations/config.
- Configurable database connection, table name, model class, and queue connection.
- Enum parameter resolution in `entry` attribute (supports `enum`/`value`/`function` array format).
- Validated `BackedEnum` check before resolving enum parameters.
- Migration for `activities` table with indexed columns.

## Notes

This is the initial release of the this package
