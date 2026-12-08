# Security Advisory: SQL injection in the database connector layer

- **Class:** SQL injection (CWE-89)
- **Affected:** Nibiru framework ≤ 1.0.1 (all releases carrying the current
  `core/c/postgresql.php`, `core/c/pdo.php`, `core/a/postgresql.db.php`,
  `core/a/mysql.db.php`)
- **Fixed in:** this branch (`security/pg-parameterized-queries`), proposed
  release **1.0.2**
- **Credits:** _(to be filled by the maintainer)_

## Summary

Several value-carrying methods of the database abstraction layer concatenated
caller-supplied values directly into SQL strings. Any application passing
user-controlled input (search terms, usernames, form values) through the
documented model-chain APIs was injectable.

## Affected paths

### PostgreSQL (native pgsql driver)

| Method | Defect |
|---|---|
| `Postgresql::fetchRowInArrayByWhere` | WHERE value concatenated raw (`...WHERE col='<value>'`) |
| `Postgresql::insertArrayIntoTable` | every inserted value concatenated raw, both single-row and list branch |
| `Adapter\Postgresql\Db::selectFieldByFieldValue` | WHERE value concatenated raw |
| `Adapter\Postgresql\Db::deleteEntryByFieldValue` | WHERE value concatenated raw |
| `Adapter\Postgresql\Db::selectRowsetById` | id concatenated raw |
| `Postgresql::updateFieldValueByWhere` | NOT injectable (pg_prepare), but fatal: undefined `IPsql::PLACE_AND_NAME`/`PLACE_AND_VALUE` defaults and `?` placeholders where PostgreSQL requires `$1..$n` — the UPDATE path never executed |

### MySQL (PDO driver)

| Method | Defect |
|---|---|
| `pdo::selectDatasetByFieldAndValue` | WHERE value concatenated raw in both branches; sorted branch additionally emitted malformed SQL (closing quote after the ORDER BY tokens) |
| `Adapter\MySQL\Db::loadPasswordByUsername` | **attacker-supplied username concatenated into the authentication query**; DES pepper interpolated into the SQL text (leaked into query logs/errors) |

`pdo::updateRowById`, `pdo::insertArrayIntoTable` and
`pdo::updateColumnByFieldWhere` already bound their values and were NOT
injectable (identifier guards were added for defense in depth).

## Important: the form layer does NOT mitigate this

The `Nibiru\Factory\Form` layer builds HTML output only. It performs no
server-side validation or sanitization of inbound request data; `required` /
`pattern` attributes are enforced by the browser and are trivially bypassed
with any HTTP client. **Correct form usage does not protect against these
injections.** The database boundary is the enforcement point.

## The fix

- Every value position binds through parameterized statements:
  `pg_query_params` (`$1..$n`) on the PostgreSQL path — new primitive
  `Postgresql::queryParams()`; PDO prepared statements on the MySQL path —
  new primitive `pdo::queryPrepared()`.
- SQL identifiers (table/column names), which cannot be bound, are validated
  against `^[a-zA-Z_][a-zA-Z0-9_]*$` and throw on violation
  (`assertIdentifier` / `assertSqlIdentifier`). Identifiers originate from
  model `TABLE` constants, never from request input; the guard enforces that.
- The PostgreSQL UPDATE path was repaired (sentinel constants completed in
  `IPsql`, `$n` placeholders) — signatures unchanged.

## Also in this branch (hardening / completions, separable)

- `Adapter\Postgresql\Db::pkColumn()` centralizes the existing PK policy
  (`fields['id']` mapping, literal `'id'` fallback) behind one protected
  override point. PK naming conventions (e.g. `<table>_id`) are runtime
  policy and belong in the module/plugin layer, not the core adapter.
- Race-free inserts: `insertRowReturningId()` / `insertRowReturning()`
  (PostgreSQL `RETURNING`); `nextInsertIndex()` / `getLastInsertID()` carry
  deprecation notes (MAX()-based, racy).
- Transactions on the PostgreSQL adapter: `beginTransaction()/commit()/
  rollback()` (connection is a process-wide singleton; the bracket spans all
  models of a request). `IDb` deliberately unchanged.
- TODO stubs implemented: `Postgresql::fetchRowInArrayById`,
  `Postgresql::getLastInsertedID`, `Adapter\Postgresql\Db::selectRowByFieldWhere`.

## Known issue deliberately NOT fixed here

The adapter's table state is one shared static: models used concurrently in a
single request overwrite each other's `TABLE` config (`initTable` last-writer
wins). Fixing it (per-class keying à la `self::$table[static::class]`) changes
`getTable()`'s return value for uninitialized classes and for code relying on
the shared state — a breaking API change that must not ride a security patch.
Candidate for the next minor/major with a migration note; surrealm-derived
apps already carry the per-class variant in their vendored core.

## Upgrade notes

- No signatures changed; existing correct callers keep working.
- Callers that (knowingly or not) relied on values with quotes producing SQL
  errors will now succeed — that is the fix working.
- Code that passed non-identifier strings as table/column names now gets an
  `\InvalidArgumentException` instead of silent injection surface.
- Downstream apps that hand-rolled parameterized access to work around the
  connector (ShopDb-style module bases) can migrate onto
  `Postgresql::queryParams()` / `pdo::queryPrepared()` and the model chain.
