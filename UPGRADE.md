# Upgrade Guide

## From v1 to v2

v2 is a breaking release. Activities now record a subject, an optional target and a polymorphic creator, feeds are filtered by what the viewer may open, and entries render per visibility case. There is no automatic data migration.

### Context provider

`creatorId()` is replaced by `creator()`, which returns the acting model:

```php
// v1
public function creatorId(): int|string|null
{
    return Auth::id();
}

// v2
public function creator(): ?Model
{
    return Auth::user();
}
```

Every creator model must implement `KolayBi\ActivityLog\Contracts\ActivityActor` (`activityActorName(): string`).

### Activity classes

- `subject(): Model` and `subjectParameters(): array` are required.
- `target(): ?Model` and `targetParameters(): array` are optional.
- `parameters()` now holds shared details only, and is optional.
- Parameter keys must be unique across the three groups; `creator`, `subject_id` and `target_id` are reserved.
- `by(?Model $actor)` sets the creator explicitly; `by(null)` records the system.
- The creator, subject and target must be saved models; a model without a key throws `UnsavedRecordException`. All invalid-activity errors extend the abstract `InvalidActivityException`.
- `queueConnection()` is gone, `createRecord()` is replaced by `persist(string $modelClass, array $attributes, bool $swallowFailures)`, and `toActivityAttributes()` now receives the activity model instance.

### Reading

- Load feeds through `visibleTo($viewer, $tenantId)`, `visibleAcrossTenantsTo($viewer)` or `unrestricted()`. `entry` throws `MissingVisibilityContextException` otherwise.
- Implement `KolayBi\ActivityLog\Contracts\ActivityVisibility` and set `visibility` in the config. Without it, `visibleTo()` shows nothing.
- `entry` may be `null`: skip those entries.
- `creator()` is now a `MorphTo` relation and includes soft-deleted creators.
- `parameters`, `subject_*` and `target_*` are hidden from `toArray()` / JSON; call `makeVisible()` where you need them.
- The context provider, parameter resolver and visibility are resolved once per request or job (`scoped()`), not as singletons.
- Activities with a target need `full` / `subject` / `target` sentences in `lang/{locale}/activities.php`.
- Parameter values are Markdown-escaped. Set `entry_format` to `plain` if your app renders entries as plain text.

### Configuration

- `columns.creator` is removed; the creator columns are always `creator_type` and `creator_id`.
- New keys: `visibility`, `entry_format`.

### Schema

| v1                                       | v2                                                             |
|------------------------------------------|----------------------------------------------------------------|
| `id` (ULID)                              | `id` (ULID, generated in `log()`)                              |
| `created_at`, `updated_at`, `deleted_at` | unchanged; `created_at` is set in `log()`                      |
| `{columns.tenant}`                       | unchanged                                                      |
| `{columns.creator}`                      | `creator_type` + `creator_id` (strings, nullable)              |
| `group`, `type`                          | unchanged                                                      |
| —                                        | `subject_type` + `subject_id` (strings, required)              |
| —                                        | `target_type` + `target_id` (strings, nullable)                |
| `parameters` (flat)                      | `parameters` as `{"subject": {}, "target": {}, "details": {}}` |

Add indexes on `(tenant, id)`, `(tenant, created_at)`, `(creator_type, creator_id, id)`, `(subject_type, subject_id, id)`, `(target_type, target_id, id)` and `created_at`.

### Migrations

Laravel tracks migrations by filename. If your app already ran the v1 package migration (`create_activities_table`), the v2 schema will not be created for you: write your own migration that adds the new columns, or drop and recreate the table if its data does not need to be kept.
