# Recipe management interface

TASK-20 adds the authenticated `/recipes` page to the existing Laravel/Vue SPA and
main navigation. Laravel protects the HTML entry, Vue checks the session before
navigation, and the PWA excludes the private recipe namespace from its offline shell.
The existing [Recipe API](recipe-api.md) remains responsible for ownership, validation,
persistence and authoritative nutrition. No API contract or database schema changed.

## Recipe workflow

Cards show the user's paginated recipes, serving counts, total nutrition and
per-serving calories (kcal), protein, carbohydrates and fat (grams). View and Edit
reload the individual recipe so current product nutrition and instructions are used.
Details include the description and all products with their gram quantities.

Add/Edit supports a name, optional description/instructions, positive whole servings,
and 1–100 distinct ingredients. The product picker uses the existing Product listing
and name/brand search, with pagination across all matching products. Select a product
and choose Add ingredient; it starts at 100 g. Change quantities inline or remove
ingredients. Already-selected products cannot be added twice. An unavailable product
reported by the server can be removed and replaced using the picker. Product loading,
retry and empty-search states remain inside the editor.

The local nutrition preview updates as quantities, servings or ingredients change.
It uses native BigInt scaled decimal arithmetic: sum exact per-100-g nutrient values
multiplied by grams, then round final totals half up to two decimals. Per-serving
values divide the unrounded sum before rounding, matching the backend calculation.
Invalid quantities/servings suspend the preview. Saved/list/detail nutrition always
uses API output; previews are explicitly labeled and never sent as stored nutrition.

Creation opens the last recipe page after refreshing pagination metadata. Updates
refresh the current page; deletion repairs an empty final page. Native HTML dialogs
require explicit deletion confirmation, focus the safe action, support Escape when
idle and restore focus on cancellation. The shared dialog also preserves Product
deletion behavior. Status and alert regions display success, loading and errors;
no browser alert, confirm or prompt is used. Forms disable during mutations and
handlers reject repeated submissions. Failed writes keep the editor for correction.

## Validation, session and accessibility

Laravel 422 errors appear beside name, description, servings, the ingredient list,
and indexed product/quantity fields. Invalid fields reference their error text.
Local checks catch missing ingredients and invalid names, servings or gram precision
before submission. Removing/reordering ingredients clears obsolete indexed errors.
Error summaries and newly opened editors/details receive focus; adding/removing
ingredients moves focus to a useful field and announces the change. Theme variables,
wrapping layouts, labeled native controls and existing focus styles support mobile,
desktop, keyboard navigation and light/dark themes.

Requests reuse the same-origin cookie/XSRF helper with no-store and timeouts.
A 401 clears private page state and returns to login. A 419 refreshes the session
without replaying a mutation. Stale results after navigation, identity changes or
newer product searches are ignored. Recipe data stays local to the mounted page,
without localStorage or a new global store. Existing product flows remain available.

## Verification

`tests/frontend/recipes.test.ts` covers real App/router/Pinia behavior with mocked
HTTP: CRUD requests and CSRF, fresh details, authoritative saved nutrition, ingredient
addition/removal/quantities, product search/pagination/retry, live nutrition and exact
rounding, form/422 errors, loading/empty/error/success states, pagination repair,
confirmation, duplicate submissions, expired sessions, stale responses and the
100-ingredient limit. `RecipesPageTest` covers the private HTML entry and reserved
namespace using the guarded backend database setup. Build verification checks the
recipe PWA exclusion; the existing production browser test includes offline rejection.

Use the standard [testing commands](testing.md). See [VERIFICATION.md](VERIFICATION.md)
for executed checks and browser limitations. Food intake and meal planning remain
outside this feature.
