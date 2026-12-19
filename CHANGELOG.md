# Change Log

### Version 0.0.3 (Alpha 3)
Release --

- ADDED: Blueprint layer for reuse on objects and implemented within the Field layer (#71) 
- ADDED: REST endpoints for the full data model: entry types, entry behaviors, field groups, fields, field types, field layouts (tabs and elements), media libraries, and media, plus entries by ID, the entry group schema, and the Entry Tree parent picker
- ADDED: `adastra:inspect`, `adastra:config`, and `adastra:providers` system inspection commands
- ADDED: Larastan static analysis at level 5, run with `composer analyse`
- ADDED: First-party `Role` and `Permission` models (extending Spatie's), registered in `config/permission.php`
- ADDED: Additional unit and feature tests (OAuth token refresh, bot blocking, Users field, template route driver, recursive related-entry loading, admin account settings and user layout)
- FIXED: Time field now enforces its `include_seconds` setting in both directions, and min/max checks compare correctly when the value and the limit differ in precision
- FIXED: HTML field type had no admin input template
- FIXED: Creating an entry with an Entry Tree is now atomic: the tree node is written in the entry's transaction, so a tree failure (duplicate root handle, invalid home placement) rolls back the entry instead of leaving it without a tree row. `afterCreate()` now runs after the tree node exists, and does not run when the tree fails
- UPDATED: Code docblocks for PHPStan to hit level 5 (#81)
- UPDATED: API log retention is now configurable via `API_LOG_RETENTION_DAYS` (default 90; `0` keeps logs forever)
- UPDATED: Entry behavior aliases now register through `EntryBehaviorRegistry::register()` instead of `Relation::morphMap()`; custom behaviors registered via the morph map must move to the registry
- UPDATED: Date field min/max settings use date inputs
- REMOVED: Unused `Rest\Client` and `Traits\Errors`, plus leftover debug code in the admin `Index` controller

### Version 0.0.2 (Alpha 2)
Release July 17, 2026

- ADDED: Ajax parent-entry search picker on the entry Hierarchy tab, replacing the placeholder select (#45)
- ADDED: `doctor` Command for system health (#66)
- ADDED: Additional Unit and Feature tests (#36)
- ADDED: Super Admin bypass log (#30)
- FIXED: Where some Entry Tree request fields were validated but silently ignored on create/update (#44)
- FIXED: `EntryQueryBuilder::where()` collapses an explicit `null` third argument (#61)
- FIXED: Seeders and Field Layouts so Field Groups were aligned (#42)
- FIXED: BotBlockRequest ignores PUT, PATCH, DELETE (#21)
- FIXED: Error message on user CRUD when role isn't select (#69)
- FIXED: Badly formatted templates causing issues (#39)
- FIXED: Entry fillable exposes `created_by_user_id` (#22)
- FIXED: BotBlock Needs Session Storage of Field Name (#23)
- FIXED: Account API routes (#17)
- FIXED: Entries API never verifying entry group exists (#54)
- FIXED: Personal access token flashed in URL session flash string (#15)
- UPDATED: Moved `app` logic to stand-alone composer package (#12)
- UPDATED: Indexes to `field_values` table for query performance (#65)
- UPDATED: Tab handle validation to use uniqueness by layout (#37)
- UPDATED: Api\v1\User::update() to enforce the permission check (#18)
- UPDATED: Split EntryService tree logic into EntryTreeService (#58)

### Version 0.0.1 (Alpha 1)
Release June 29, 2026

- Initial Release
