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

## The fix — additive only, existing behavior untouched

Per the maintainer's compatibility policy, **no existing method body was
changed** (one exception below). Applications written against the current
behavior — including apps that pre-escape values to compensate for the raw
concatenation — keep working bit-identically.

- The vulnerable methods are marked **`@deprecated`** with pointers to their
  safe replacements (IDE + static-analysis visible).
- New, parameterized API was ADDED on the same level:
  - connector: `Postgresql::queryParams()`,
    `Postgresql::insertArrayIntoTableReturning()`,
    `Postgresql::begin()/commit()/rollback()`;
    the empty TODO stubs `fetchRowInArrayById()` / `getLastInsertedID()` are
    now implemented (parameterized).
  - adapter: missing IDb implementations `loadTableAsArray()`,
    `selectDatasetByFieldWhere()` (parameterized), plus
    `deleteEntryByFieldWhere()`, `selectRowByFieldWhereParams()`,
    `insertRowReturningId()/insertRowReturning()`,
    `beginTransaction()/commit()/rollback()`, and the protected override
    points `tableName()`/`pkColumn()`.
  - PDO path: `pdo::queryPrepared()` and `pdo::assertSqlIdentifier()`.
- **The one changed body:** `Postgresql::updateFieldValueByWhere()`. Before
  this release the method could never execute for ANY caller (calls with <=5
  args fataled on undefined `IPsql::PLACE_AND_*` constant defaults; 7-arg
  calls failed at `pg_prepare` because `?` placeholders are invalid in
  PostgreSQL). Since no successful call site can exist, completing it (missing
  `IPsql` constants added, `$n` placeholders) breaks nothing. Flagged for
  explicit maintainer sign-off.

## Migration guide

| Deprecated | Replacement |
|---|---|
| `Postgresql::fetchRowInArrayByWhere` | `Postgresql::queryParams` / adapter `selectDatasetByFieldWhere` |
| `Postgresql::insertArrayIntoTable` | `Postgresql::insertArrayIntoTableReturning` |
| adapter `selectRowsetById` / `deleteEntryById` | `selectDatasetByFieldWhere` / `deleteEntryByFieldWhere` with the explicit pk field |
| adapter `selectFieldByFieldValue` / `deleteEntryByFieldValue` | `selectDatasetByFieldWhere` / `deleteEntryByFieldWhere` |
| adapter `nextInsertIndex` / `getLastInsertID` | `insertRowReturningId` / `insertRowReturning` |
| `pdo::selectDatasetByFieldAndValue` | `pdo::queryPrepared` |
| `Adapter\MySQL\Db::loadPasswordByUsername` | `pdo::queryPrepared` with bound `:user`/`:key` |

Note for migrating apps that pre-escape values as a workaround for the
concatenating methods: remove the pre-escaping when switching to the
parameterized API, or values will be stored double-escaped.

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
