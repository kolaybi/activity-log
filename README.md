# Activity Log

Activity timelines for Laravel. Each entry records **who** (creator) did **what** (activity type) to **which record** (subject), optionally in relation to **a second record** (target), and **when**. Entries render as translated sentences in the reader's locale, and people only see entries about records they may open.

## Requirements

- PHP 8.4+
- Laravel 12 or 13

## Installation

```bash
composer require kolaybi/activity-log
```

The service provider is auto-discovered. Publish what you need:

```bash
php artisan vendor:publish --tag=activity-log-config
php artisan vendor:publish --tag=activity-log-migrations
php artisan vendor:publish --tag=activity-log-lang
php artisan migrate
```

## Configuration

```php
// config/kolaybi/activity-log.php

return [
    'model'              => \KolayBi\ActivityLog\Models\Activity::class,
    'context_provider'   => null,       // ActivityContextProvider; null → NullContextProvider
    'parameter_resolver' => null,       // ActivityParameterResolver; null → NullParameterResolver
    'visibility'         => null,       // ActivityVisibility; null → NullVisibility (visibleTo() shows nothing)
    'entry_format'       => 'markdown', // 'markdown' escapes values; 'plain' does not
    'connection'         => null,       // database connection; null → default
    'table'              => 'activities',
    'columns'            => ['tenant' => 'tenant_id'],
    'migrations'         => true,       // load the package migration
    'queue'              => ['connection' => 'sync'],
];
```

## Writing activities

Create a backed string enum implementing `ActivityGroup`:

```php
use KolayBi\ActivityLog\Contracts\ActivityGroup;

enum MyActivityGroup: string implements ActivityGroup
{
    case BANK_ACCOUNT = 'bank_account';
}
```

Extend `AbstractActivity`. `subject()` and `subjectParameters()` are required; `target()`, `targetParameters()` and `parameters()` are optional.

```php
use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\AbstractActivity;

class BankAccountUserAddedActivity extends AbstractActivity
{
    protected const MyActivityGroup GROUP = MyActivityGroup::BANK_ACCOUNT;

    public function __construct(
        private readonly User $user,
        private readonly BankAccount $account,
    ) {}

    protected function subject(): Model
    {
        return $this->user;
    }

    protected function target(): ?Model
    {
        return $this->account;
    }

    protected function subjectParameters(): array
    {
        return ['user_name' => $this->user->full_name];
    }

    protected function targetParameters(): array
    {
        return ['account_name' => $this->account->name];
    }
}
```

- `subjectParameters()` and `targetParameters()` store the records' display values as they are when the activity is logged: a deleted or renamed record keeps the name it had then.
- `parameters()` holds shared details, such as a role that changed. Enum values use the `enum` / `value` / `function` format and are resolved to a label when the entry is rendered:

```php
protected function parameters(): array
{
    return [
        'role' => ['enum' => Role::class, 'value' => $this->role->value, 'function' => 'label'],
    ];
}
```

- Keys must be unique across the three groups, and `creator`, `subject_id` and `target_id` are reserved. Breaking either rule throws `DuplicateParameterKeysException` or `ReservedParameterKeysException` from `log()`.
- The creator, subject and target must be saved: a model without a key throws `UnsavedRecordException`. A record deleted just before logging is fine, since it still has its key.
- `CreatorIsNotAnActorException`, `UnsavedRecordException`, `DuplicateParameterKeysException` and `ReservedParameterKeysException` all extend the abstract `InvalidActivityException`, so you can catch them together.

Log it:

```php
BankAccountUserAddedActivity::with($user, $account)->log();
BankAccountUserAddedActivity::with($user, $account)->by($admin)->log();     // explicit creator
BankAccountUserAddedActivity::with($user, $account)->by(null)->log();       // the system acted
BankAccountUserAddedActivity::with($user, $account)->withoutTenant()->log();
```

Override `shouldLogTenant()` to drop the tenant for an activity type permanently.

Creator, tenant, subject, target, parameters, id and time are all resolved when `log()` is called, so a queued write still records the moment and the user of the original request.

### Write behaviour

- The write is dispatched after the surrounding database transaction commits. A rolled-back transaction logs nothing.
- On an in-process queue connection (`sync`, `deferred`, `background`) a failed insert is reported and swallowed: logging never turns a successful change into an error response.
- On a real queue a failed insert fails the job, so the queue can retry it under your connection's `tries` and backoff settings. The id is fixed in `log()`, so a retry can never create a duplicate; a duplicate-key error counts as success.
- `queue.connection` set to `null` uses your default queue connection.

## Contracts

### ActivityContextProvider

Supplies the creator and tenant of the current request:

```php
use Illuminate\Database\Eloquent\Model;
use KolayBi\ActivityLog\Contracts\ActivityContextProvider;

class MyContextProvider implements ActivityContextProvider
{
    public function creator(): ?Model
    {
        return Auth::user();
    }

    public function tenantId(): int|string|null
    {
        return tenant()?->id;
    }
}
```

### ActivityActor

Every model that can be a creator implements `ActivityActor`; `log()` throws `CreatorIsNotAnActorException` otherwise.

```php
class User extends Authenticatable implements ActivityActor
{
    public function activityActorName(): string
    {
        return $this->full_name;
    }
}
```

### ActivityVisibility

Returns the model classes a viewer may open, built from your own permissions. It receives the feed's tenant (null for feeds across tenants), because one person can hold different permissions in different companies.

```php
use Illuminate\Contracts\Auth\Authenticatable;
use KolayBi\ActivityLog\Contracts\ActivityVisibility;

class MyActivityVisibility implements ActivityVisibility
{
    public function visibleTypes(Authenticatable $viewer, int|string|null $tenantId): array
    {
        $company = $tenantId === null ? null : Company::find($tenantId);

        return array_keys(array_filter([
            BankAccount::class => $viewer->can('view-bank-accounts', $company),
            User::class        => $viewer->can('view-users', $company),
        ]));
    }
}
```

### ActivityParameterResolver

Adds app-wide values to every sentence, such as a base URL. It receives the activity with its visibility (`$activity->visibility()`): never return values about a part the viewer may not see. Its `creator`, `subject_id` and `target_id` keys are ignored.

```php
use KolayBi\ActivityLog\Contracts\ActivityParameterResolver;
use KolayBi\ActivityLog\Models\Activity;

class MyParameterResolver implements ActivityParameterResolver
{
    public function __invoke(Activity $activity): array
    {
        return ['app_url' => config('app.frontend_url')];
    }
}
```

Register the classes in the config, or bind the contracts in a service provider. The package resolves them once per request or queued job (`scoped()`), so they are safe under Octane.

## Reading feeds

```php
use KolayBi\ActivityLog\Models\Activity;

$activities = Activity::query()
    ->visibleTo($viewer, $companyId)
    ->involving($associate)
    ->between($from, $to)
    ->latestFirst()
    ->with('creator')
    ->paginate(20);

foreach ($activities as $activity) {
    echo $activity->entry;
}
```

Every feed starts with one visibility scope:

| Scope                                                       | Use                                                         |
|-------------------------------------------------------------|-------------------------------------------------------------|
| `visibleTo(Authenticatable $viewer, int\|string $tenantId)` | a viewer's feed in one tenant                               |
| `visibleAcrossTenantsTo(Authenticatable $viewer)`           | apps without tenants, internal tools that span every tenant |
| `unrestricted()`                                            | console, admin tooling, tests: everything, in full          |

Further scopes:

| Scope                                                                    | Meaning                                 |
|--------------------------------------------------------------------------|-----------------------------------------|
| `involving(Model $record)`                                               | the record is the subject or the target |
| `forSubject(Model $record)` / `forTarget(Model $record)`                 | one side only                           |
| `byCreator(?Model $creator)`                                             | `null` → entries by the system          |
| `inGroup(ActivityGroup\|string ...$groups)` / `ofType(string ...$types)` |                                         |
| `between(?DateTimeInterface $from, ?DateTimeInterface $to)`              | inclusive, either bound optional        |
| `forTenant(int\|string $tenantId)`                                       |                                         |
| `latestFirst()`                                                          | newest first, deterministic             |

`creator` is a polymorphic relation that includes soft-deleted creators.

Add `HasActivities` to models that have a history:

```php
use KolayBi\ActivityLog\Concerns\HasActivities;

class BankAccount extends Model
{
    use HasActivities;
}

$account->activitiesAsSubject;
$account->activitiesAsTarget;
$account->activities()->visibleTo($viewer, $companyId)->latestFirst()->get();
```

Add your own conditions with `where()`. A top-level `orWhere()` after a visibility scope escapes it; wrap alternatives in a nested `where(fn ($query) => ...)`.

`activities()` returns a query builder, so call it as a method. Entries loaded through `activitiesAsSubject` / `activitiesAsTarget` have no visibility context and cannot render; render from a query with a visibility scope.

## Visibility

| Viewer may open the type of…                             | They see                            |
|----------------------------------------------------------|-------------------------------------|
| subject and target (or subject, when there is no target) | the full sentence                   |
| subject only                                             | the subject-only sentence           |
| target only                                              | the target-only sentence            |
| neither                                                  | nothing — the entry is not returned |

The creator's name is always shown. A tenant feed contains only that tenant's entries; entries logged `withoutTenant()` appear only across tenants. `$activity->entry` throws `MissingVisibilityContextException` on an activity that was not loaded through one of the three visibility scopes.

## Translations

Sentences live in `lang/{locale}/activities.php`, keyed by activity class. An activity without a target can use a plain string. An activity with a target provides a sentence for each case:

```php
use App\Activities\BankAccountUserAddedActivity;
use App\Activities\BankAccountCreatedActivity;

return [
    BankAccountCreatedActivity::class => ':creator, [:account_name](:app_url/bank-accounts/:subject_id) banka hesabını oluşturdu.',

    BankAccountUserAddedActivity::class => [
        'full'    => ':creator, [:user_name](:app_url/users/:subject_id) kullanıcısını [:account_name](:app_url/bank-accounts/:target_id) banka hesabına ekledi.',
        'subject' => ':creator, [:user_name](:app_url/users/:subject_id) kullanıcısını bir banka hesabına ekledi.',
        'target'  => ':creator, bir kullanıcıyı [:account_name](:app_url/bank-accounts/:target_id) banka hesabına ekledi.',
    ],
];
```

- Write whole sentences per case; swapping a word breaks grammar in languages with suffixes or cases.
- A plain string counts only as the full sentence. For an activity with a target, a viewer who may see only one side gets `null` unless the `subject` / `target` sentence exists.
- Only the visible parts' values reach the translator: a hidden part's placeholders stay unreplaced instead of leaking.
- When the needed sentence is missing (after Laravel's fallback locale), `entry` is `null` and the miss is reported. Skip `null` entries.
- `:creator` is the actor's `activityActorName()`, or the package's "System" / "Deleted user" labels (`en` and `tr` ship; publish `activity-log-lang` to change them or add locales).
- Precedence: the package's `creator`, `subject_id` and `target_id` always win; the activity's own values beat the resolver's.

## Security rules

- Entries are Markdown. With `entry_format` = `markdown`, parameter values and the creator's name are escaped, so a name such as `[Click](https://evil)` cannot become a link. `:subject_id`, `:target_id` and resolver values are not escaped.
- Build link URLs only from `:subject_id`, `:target_id` and resolver values, never from parameter values.
- Your Markdown renderer must not allow raw HTML and should allow only `http(s)` links.
- Return only `entry` and the time from your APIs. Never return `parameters` or subject/target ids: they include hidden parts. The model hides `parameters`, `subject_*` and `target_*` from `toArray()` / JSON; use `makeVisible()` only in trusted code.

## Morph maps

Creator, subject and target types are stored with `getMorphClass()`. With an enforced morph map, register every creator, subject and target model.

## String ids

Id columns are strings so that integer, ULID and UUID keys all fit. The package binds ids as strings in every query it builds. Do the same in your own queries on the activities table: MySQL cannot use an index when a string column is compared with an integer.

## Soft deletes and erasure

Soft-deleting an activity hides it from every feed. It is not erasure: names live in `parameters`, so erasing a person under KVKK/GDPR means scrubbing their values from the activities `involving` them.

## Database schema

| Column                       | Type                | Notes                                          |
|------------------------------|---------------------|------------------------------------------------|
| `id`                         | ULID                | primary key, generated in `log()`              |
| `created_at`, `updated_at`   | timestamp           | set in `log()`                                 |
| `deleted_at`                 | timestamp, nullable | soft deletes                                   |
| `tenant_id`                  | string, nullable    | name from `columns.tenant`                     |
| `creator_type`, `creator_id` | string, nullable    | null = the system                              |
| `group`                      | string              | the group enum's value                         |
| `type`                       | string              | activity class                                 |
| `subject_type`, `subject_id` | string              |                                                |
| `target_type`, `target_id`   | string, nullable    |                                                |
| `parameters`                 | JSON                | `{"subject": {}, "target": {}, "details": {}}` |

Indexes: `(tenant, id)`, `(tenant, created_at)`, `(creator_type, creator_id, id)`, `(subject_type, subject_id, id)`, `(target_type, target_id, id)`, `created_at`, `group`, `type`. They serve newest-first feeds per tenant, creator and record, and date ranges.

## Testing

```bash
vendor/bin/pest
```

## Upgrading

See [UPGRADE](UPGRADE.md).

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](https://github.com/kolaybi/.github/blob/master/CONTRIBUTING.md) for details.

## License

Please see [License File](LICENSE.md) for more information.
