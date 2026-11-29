# Recipe REST API and nutrition

TASK-19 adds authenticated CRUD under `/api/recipes` to the existing root Laravel
application. It reuses native web/session/CSRF middleware, owner relationships and
RecipePolicy. No frontend functionality, schema, tracking, dependency or token-based
authentication was introduced.

## Endpoints

| Method | Endpoint                | Successful result                                                |
| ------ | ----------------------- | ---------------------------------------------------------------- |
| GET    | `/api/recipes`          | 200; owned recipes under `data`, with pagination `links`/`meta`. |
| POST   | `/api/recipes`          | 201; created recipe under `data`.                                |
| GET    | `/api/recipes/{recipe}` | 200; one recipe under `data`.                                    |
| PUT    | `/api/recipes/{recipe}` | 200; requires name, servings and replacement ingredients.        |
| PATCH  | `/api/recipes/{recipe}` | 200; changes supplied fields, preserving omitted ones.           |
| DELETE | `/api/recipes/{recipe}` | 204; empty body, products retained.                              |

Lists default to 20 per page. `per_page` accepts 1–100; `page` is a positive integer
up to 2,147,483,647. Ordering is ascending recipe ID. Validated page size is retained
in links. Counts and results include only the authenticated owner's recipes; an
out-of-range page returns an empty list with that owner's totals. Nested ingredients
sort by product ID. Products are eager-loaded across the page to avoid per-ingredient
queries. Successful responses are JSON and private/no-store.

## Request contract

Example POST/PUT:

```json
{
    "name": "Oat bowl",
    "description": "Mix the ingredients.",
    "servings": 2,
    "ingredients": [
        { "product_id": 1, "quantity_g": "100.000" },
        { "product_id": 2, "quantity_g": "250.000" }
    ]
}
```

Name is a nonblank string up to 255 characters. Description is optional/nullable
text; send null to clear it. Omission preserves an existing description on update.
Servings are a positive whole count through the existing integer capacity
2,147,483,647; fractional and boolean values are rejected.

POST/PUT require a list of **1–100 ingredients**. PATCH may omit ingredients to
retain them; when supplied, the list completely replaces the previous collection.
Quantity changes preserve an existing recipe/product association; products omitted
from the supplied list are detached, new ones are attached. The final list cannot be
empty. Each entry allows only `product_id` and `quantity_g`.

- Product IDs must be positive integer values or integer strings, distinct even
  across integer/string representations, and owned by the authenticated user.
- Quantity is positive grams, at most 9,999,999.999, with up to three fractional
  digits. Ordinary JSON numbers or numeric strings are accepted; decimal strings
  are recommended to preserve input precision. Excess fractional digits, scientific
  notation strings, non-finite values, booleans and arrays are rejected.
- Client `user_id`, `owner_id`, `id`, timestamps and `nutrition` are forbidden,
  including null values. Other unknown root fields are ignored, not persisted;
  nested unknown ingredient keys are rejected.
- Native trimming/empty-string normalization and Form Requests produce field-keyed
  HTTP 422 `message`/`errors`, including paths such as
  `ingredients.0.quantity_g`. Missing, deleted and foreign products share the same
  unavailable-product error. Null-byte name/description text is rejected.

A PATCH containing only name, description or servings preserves ingredients; an
empty PATCH is a harmless no-op. Foundation records created outside this API may
have no ingredients: GET represents their nutrition as zero. API create/ingredient
replacement nevertheless rejects an empty list.

## Response and units

RecipeResource explicitly exposes `id`, `name`, `description`, integer `servings`,
`ingredients`, `nutrition` and UTC timestamps. Each ingredient exposes its
`product_id`, fixed-scale `quantity_g` string and the existing ProductResource under
`product`. Owner IDs, account details and private pivot metadata are not serialized.

For example, the nutrition block for 100 g oats (367.10 kcal, 13.20 g protein,
60 g carbohydrates, 6.50 g fat) plus 250 g milk (64 kcal, 3.40 g protein,
4.80 g carbohydrates, 3.50 g fat per 100 g), split into two servings, is:

```json
{
    "nutrition": {
        "total": {
            "calories": "527.10",
            "protein": "21.70",
            "carbohydrates": "72.00",
            "fat": "15.25"
        },
        "per_serving": {
            "calories": "263.55",
            "protein": "10.85",
            "carbohydrates": "36.00",
            "fat": "7.63"
        }
    }
}
```

Calories are **kcal**; protein, carbohydrates and fat are **grams**.
Every nutrition output is a fixed two-decimal string. Ingredient quantities remain
three-decimal gram strings, as in the existing data model.

## Decimal calculation

`app/Services/NutritionCalculator.php` accepts an iterable of
`{ product: Product, quantity_g: string }` lines and a positive serving count
(default 1), so future portion/intake calculations can reuse it without recipe
persistence or HTTP coupling.

For each nutrient it computes `sum(product value per 100 g × quantity_g / 100)`
using the already-installed Laravel dependency **Brick Math 1.0.0**. BigDecimal
multiplication, exact division by 100 and summation never use binary floating-point
arithmetic. No package was installed or upgraded.

Only final outputs are rounded: totals use two decimals, half up; per-serving
values divide the **unrounded total** by servings at two decimals, half up. Rounding
individual ingredients first or dividing displayed totals would produce drift.
For example an exact total of 0.029 kcal displays as 0.03, while one sixth of that
exact total displays as 0.00. The calculator also supports an empty input as zeros
and rejects nonpositive servings/quantities. See [Brick Math](https://github.com/brick/math).

Every API response calculates from its freshly loaded ingredients, current Product
nutrition and servings. Subsequent GET/list results reflect Product edits without
rewriting recipes. No calculated total or historical snapshot is persisted or cached.
The [Recipe UI](recipe-ui.md) uses these responses for saved nutrition and follows
the same rounding rules for local previews. Food intake history and snapshots remain
future work.

## Authorization and atomicity

Routes live in `routes/web.php`, alongside the existing same-origin account/Product
JSON routes. The browser must use the existing session bootstrap/login and XSRF
cookie-header conventions. Guests receive JSON 401; malformed CSRF credentials on
unsafe requests may be rejected first as 419. API errors stay JSON even with an
HTML Accept header. The existing `/api` SPA/PWA exclusions already cover these routes.

Recipe binding resolves positive IDs through the current user's `recipes()`
relationship before payload validation. Missing/foreign/invalid IDs return 404.
Every operation invokes RecipePolicy; a forbidden action on a visible record returns 403. Referenced products are owner-scoped during request validation and rechecked
inside the write transaction. The existing model guards/composite FKs remain in force.

Create/update combine metadata and ingredient changes in a transaction. Update/delete
lock the owned recipe row; supplied product references are locked in ID order with
shared locks before synchronization. This prevents a validated product from being
deleted/reassigned while it is being attached. A reference disappearing before that
lock produces 422 and a complete rollback. Database failures during synchronization
also roll back metadata, removals and earlier ingredient writes.

Recipe deletion cascades associations only. Referenced Product deletion retains its
TASK-18 409 restriction. See [recipes.md](recipes.md) and [authorization.md](authorization.md).

## Verification and local setup

Use the existing Docker commands documented in [testing.md](testing.md):
`composer test`, `composer test:coverage`, `composer quality` in `backend`.
Tests use generated restricted PostgreSQL databases; the optional
`composer test:sqlite` path remains memory-only. Unit tests cover decimal rounding,
fractions, aggregate bounds and guard cases; feature tests cover CRUD, validation,
owner isolation, recalculation, eager loading, CSRF/cookies and real FK-failure rollback.

Read-only TASK-19 inspection shows all existing migrations, including recipes and
the ingredient pivot, already applied in development. TASK-19 ran no development
migration and changed no existing records. Follow the normal
[migration workflow](database.md) for other environments. No new migration is required.
Actual HTTP checks used a temporary isolated database/server, not development writes;
see [VERIFICATION.md](VERIFICATION.md) for results and remaining verification limits.
