# API

REST API with JSON bodies under `/api/v1`. Dates are `YYYY-MM-DD`, timestamps
ISO 8601 in UTC. Amounts of a product are always given in its base unit
(`g`, `ml` or `piece`).

## Conventions

- **Authentication:** `Authorization: Bearer <token>` on every endpoint except
  `GET /server`, `POST /auth/login` and `POST /auth/oidc`. Missing or invalid
  tokens are answered with `401`.
- **Language:** built-in names (units, store sections, tags) and messages are
  returned in the first supported language of the `Accept-Language` header.
- **Envelope:** resources are wrapped in `{"data": ...}`. Paginated lists add
  `links` and `meta` (`current_page`, `last_page`, `total`) and accept `?page=`.
- **Errors:** validation failures are `422` with
  `{"message": "...", "errors": {"field": ["..."]}}`. Other errors carry
  `{"message": "..."}`.

## Server and authentication

| Method | Path | Body | Answer |
|---|---|---|---|
| GET | `/server` | | `{name, content_locale, supported_locales, auth_methods, oidc}` |
| POST | `/auth/login` | `username`, `password`, `device_name` | `{token, user}` |
| POST | `/auth/oidc` | `id_token`, `device_name` | `{token, user}`; `404` without a provider |
| POST | `/auth/logout` | | `204`, revokes the token in use |
| GET | `/auth/user` | | User |
| PATCH | `/auth/user` | `meal_check_time` | User; `meal_check_time` is the time of day (`HH:MM`, local to the device) from which clients ask how today's meals were, `null` to not be asked |

`auth_methods` lists `password` and, if a provider is configured, `oidc`.
`oidc` is `null` or `{issuer, client_id, name}`; `name` is what the household
calls its provider, shown on the sign-in button, or `null`. Clients run the authorization code
flow with PKCE against the issuer themselves and exchange the resulting ID
token at `/auth/oidc`. A first sign-in creates the account. If a local account
uses the same username, the sign-in is refused with `422` on `id_token` unless
an administrator released that account with `php artisan user:link-oidc`.
`content_locale` is the language the household writes recipes in.

**User:** `{id, username, name, email, meal_check_time}`

## Realtime

| Method | Path | Answer |
|---|---|---|
| GET | `/realtime` | `{"data": {url, token}}`; `404` on servers without realtime |

Clients open `url` as a Server-Sent Events stream and send `token` as bearer
token in the `Authorization` header. Every event carries
`{"areas": [...]}` naming what changed: `shopping`, `pantry`, `plan`,
`recipes`, `products`, `tools` or `dinner`. Clients then reload that data. The token is
valid for twelve hours; on any error clients request a new one and reconnect.
The stream is served by the Mercure hub built into the web server, enabled by
setting `MERCURE_JWT_KEY`.

## Reference data

| Method | Path | Answer |
|---|---|---|
| GET | `/courses` | List of Course |
| GET | `/side-kinds` | List of `{key, name}`: what a side dish can be based on |
| GET | `/units` | List of Unit |
| GET | `/store-sections` | List of StoreSection, in walking order |
| GET | `/tags` | List of Tag |

- **Unit:** `{id, key, code, name, plural_name, kind, factor_to_base}`.
  `kind` is `mass`, `volume` or `product_specific`. `key` is `null` for units
  the household added.
- **StoreSection:** `{id, key, name, position}`
- **Tag:** `{id, type, key, name}`. `type` is `meal` or `tag`.
  Meal keys are `breakfast`, `lunch`, `dinner`, `dessert`, `snack`.
- **Course:** `{key, name}`. The main category of a dish: `starter`, `soup`,
  `salad`, `main`, `side`, `dessert`, `baking`, `snack` or `drink`. A recipe
  has at most one.

## Recipes

| Method | Path | Body or query | Answer |
|---|---|---|---|
| GET | `/recipes` | `search`, `tags[]`, `courses[]`, `favorite`, `page` | Page of RecipeSummary. A recipe has to be of one of the `courses`, suit one of the meal tags in `tags[]` and carry all other tags in `tags[]`. `tag` and `course` take a single value and remain for older clients |
| GET | `/recipes/{id}` | | Recipe |
| GET | `/recipes/{id}/homemade` | | List of `{product: {id, name}, chosen_recipe_id, recipes: [RecipeSummary]}`: the ingredients of the dish that can be made at home, each with the recipes that yield it |
| GET | `/recipes/{id}/sides` | | List of RecipeSummary: the recipes whose `side_kind` is one of the `side_options` of the dish, those served with it most recently first |
| POST | `/recipes` | RecipeInput | Recipe, `201` |
| PATCH | `/recipes/{id}` | RecipeInput, all fields optional | Recipe |
| POST | `/recipes/{id}/cover` | multipart `image` | Recipe |
| PUT | `/recipes/{id}/rating` | `rating`: 0 to 10, or `null` to withdraw | RecipeSummary |
| PUT | `/recipes/{id}/favorite` | `favorite: bool` | RecipeSummary |
| DELETE | `/recipes/{id}` | | `204` |

- **RecipeSummary:** `{id, title, slug, description, course, course_name,
  side_kind, side_kind_name, side_options, yields_product_id,
  servings, yield_text, prep_minutes, cook_minutes, cover_url, cover_thumb_url, tags: [Tag],
  rating, is_favorite, average_rating, rating_count}`. `rating` (0 bad to 10
  good) and `is_favorite` belong to the signed-in user, `average_rating` is
  the mean over all household members with one decimal. The four fields are
  present on the recipe endpoints and absent where a recipe is embedded in
  another resource.
- **Recipe:** RecipeSummary plus `{source_url, source_platform, source_caption, video_url,
  meal_tags_locked, ingredients: [Ingredient], steps: [Step], tools: [Tool]}`.
  `video_url` is the address of the copy the server keeps of the video the
  recipe was imported from, or `null`: platforms take videos down, so
  clients play this copy and link `source_url` next to it. The copy is H.264
  or HEVC with AAC in an MP4 file. `source_caption` is the caption of that
  video, or `null`.
- **Ingredient:** `{id, position, section, quantity, unit: Unit|null,
  product: Product|null, note, is_estimated, raw_text}`. A missing unit means
  the quantity counts pieces. Lines without a product only carry `raw_text`.
- **Step:** `{id, position, section, text}`. Consecutive steps with the same
  free-text `section` form a group, for example "Base", "Filling" and
  "Decoration" of a cake.
- **RecipeInput:** `title`, `description`, `course`, `side_kind`,
  `side_options: [key]`, `yields_product_id`, `yields_quantity`,
  `yields_unit_id`, `servings`, `yield_text`,
  `prep_minutes`, `cook_minutes`, `source_url`, `tag_ids: [int]`,
  `tool_ids: [int]`, `ingredients: [{section, product_id, quantity, unit_id,
  note, is_estimated, raw_text}]`, `steps: [{section, text}]`. Lists that are
  present replace the stored ones as a whole. Sending `tag_ids` locks the tags
  against later changes by the AI.

## Tools

Tools form a catalog of the household, like products. Recipes refer to them
by id.

| Method | Path | Body or query | Answer |
|---|---|---|---|
| GET | `/tools` | `?search=` | List of Tool, not paginated |
| POST | `/tools` | `name`, `is_owned` | Tool, `201` |
| PATCH | `/tools/{id}` | `name`, `is_owned` | Tool |
| DELETE | `/tools/{id}` | | `204`; `409` if a recipe needs it |
| POST | `/tools/{id}/merge` | `into: <tool id>` | The remaining Tool |

**Tool:** `{id, name, is_owned, recipe_count}`. `is_owned` states whether the
household has the tool and defaults to `true`. `recipe_count` is present on
the tool endpoints only.

## Imports

| Method | Path | Body | Answer |
|---|---|---|---|
| POST | `/imports` | `url`, `dish_count?` | Import; `202` when queued, `200` when the video was imported before |
| POST | `/imports/photos` | multipart `photos[]`, `dish_count?` | Import, `202`; `422` without an AI key |
| GET | `/imports` | | The 30 most recent Imports |
| GET | `/imports/{id}` | | Import |
| GET | `/imports/{id}/wait` | | Import, as soon as it is completed or failed, at the latest after four minutes |
| POST | `/imports/{id}/retry` | | Import, `202`; `409` unless it failed |

**Import:** `{id, url, photo_count, dish_count, status, stage, error, error_message,
created_at, recipes: RecipeSummary[], recipe: RecipeSummary|null}`. A link
can show several dishes and then yields one recipe per dish; `recipes` lists
them in the order they appear and `recipe` is the first of them. `dish_count`
(1 to 10) tells the AI how many dishes to expect; without it the AI decides.
Links are only fetched from the public internet: a host that resolves to a
private, local or reserved address fails with `download_failed`, also after a
redirect. Videos are only read from sites the downloader knows.
`status` is `pending`, `processing`, `completed`
or `failed`. While processing, `stage` is `downloading`, `analyzing` or
`saving`. Clients poll `GET /imports/{id}` to show progress, or hold one
request to `/imports/{id}/wait` open to learn the outcome.
`error` is `download_failed`, `photos_gone`, `no_recipe_found`, `ai_failed`
or `unknown`.

Photos of cookbook pages or handwritten recipes are imported with
`/imports/photos`: up to 12 images (JPEG, PNG or WebP, at most 10 MB each,
upright) in reading order. They are read together, so a recipe that runs
over several pages stays one recipe and a page with several recipes yields
one recipe each. A picture of the dish on a page becomes the cover. Such an
Import has `url: null` and its `photo_count`; its recipes have no
`source_url`. The photos are deleted once the recipes are stored; those of a
failed import are kept two weeks for a retry, which fails with `photos_gone`
afterwards.

## Dinner rounds

The household decides together what to cook tonight: every member says yes
or no to the same recipes, and the first recipe two members like is the
match.

| Method | Path | Body | Answer |
|---|---|---|---|
| GET | `/dinner-rounds/current` | | DinnerRound of today that is not closed, or `null` |
| POST | `/dinner-rounds` | `is_solo?`, `only_available?`, `max_minutes?` | DinnerRound, `201`; the running one with `200` if there is one |
| POST | `/dinner-rounds/{id}/votes` | `recipe_id`, `liked` | DinnerRound; `409` once it has a match |
| POST | `/dinner-rounds/{id}/plan` | | MealPlanEntry for today's dinner, `201`; closes the round; `409` without a match |
| DELETE | `/dinner-rounds/{id}` | | `204`; closes the round |

**DinnerRound:** `{id, date, is_solo, status, match: RecipeSummary|null,
cards: [{recipe: RecipeSummary, missing_count, my_vote: bool|null,
liked_by_others: bool}], members: [{name, voted_count}]}`. Up to twelve
cards: dinner recipes that were not planned in the past week, those that
need the least shopping first; `missing_count` is the number of products
the pantry does not cover. `only_available` leaves out recipes that need
shopping, `max_minutes` limits preparation plus cooking time, and with
`is_solo` a single yes is the match. `status` is `voting`, `matched`, or
`undecided` once everyone who takes part went through all cards without a
match; only then `liked_by_others` tells which recipes somebody else liked,
so they can be voted on again. A vote can be changed until there is a match.
Changes are announced in the realtime area `dinner`.

## Sync for offline clients

A client that works offline keeps a copy of the household's data and sends
its changes later. Three things make that safe.

### What changed

| Method | Path | Query | Answer |
|---|---|---|---|
| GET | `/sync` | `since` (default `0`), `limit` (1–500, default 200), `kinds[]` (optional) | Changes |

**Changes:** `{version, has_more, changed, deleted, household, peer_key}`

- Every change to a record gives it the next number of one counter.
  `version` is the number up to which this answer is complete; the client
  stores it and sends it as `since` next time. With `has_more` it asks again
  at once.
- `changed` holds the new and changed records by kind, each in the shape of
  its detail endpoint: `units`, `store_sections`, `tags`, `tools`, `stores`,
  `products`, `recipes` (with the marks of the user), `meal_plan_entries`,
  `pantry_items` and `shopping_lists` (with their items). A recipe counts as
  changed when its ingredients, steps, tags, tools or marks change, a product
  when its aliases, conversions or offers change, a shopping list when one
  of its items changes.
- `deleted` holds the ids of deleted records by the same kinds. It is empty
  for `since=0`.
- Records embedded in others (the product of an ingredient, the recipe of a
  plan entry) are snapshots from the time the outer record last changed.
  Clients show their own copy of the embedded record where they have one,
  and count recipes per product or tool themselves.
- With `kinds[]` only the named kinds are reported, for example to load one
  kind again after a change was turned away. The client must not store the
  `version` of such an answer as its overall position.
- `household` is the current HouseholdSettings.
- `peer_key` is a secret all signed-in devices of the household share.
  Devices that meet without a connection to the server prove with it that
  they belong to the same household before they exchange changes directly.
  It is never shown and never sent to anything but such a device.
- The address of a cover image never shows another image, so a downloaded
  image can be kept for good. `cover_thumb_url` is a version 480 pixels wide
  for lists, `null` when the server could not create one.

### Sending a change only once

Every changing request may carry an `Idempotency-Key` header (at most 100
characters, unique per change, such as a UUID). A repeat under the same key
is not run again; it gets the first answer, status and body. Keys are kept
for 30 days. Answers with a status of 500 and above are not kept, so the
client repeats those.

### The later action wins

A changing request may state in `X-Client-Time` (ISO 8601) when the user
acted; without it the time of arrival counts. The record a `PUT`, `PATCH` or
`DELETE` names is only changed when no later action changed it before;
otherwise the answer is `409` with `{"message", "code": "stale"}` and the
client drops its change. A change to a deleted record answers `404` and is
dropped as well. Ratings and favorite marks belong to one user and are never
turned away.

Regenerating a shopping list keeps the id of a product's position, so check
marks made offline still find it.

## Household settings

| Method | Path | Body | Answer |
|---|---|---|---|
| GET | `/settings/household` | | HouseholdSettings |
| PATCH | `/settings/household` | `default_servings: 1–50`, `show_stocked_needs: bool`, at least one | HouseholdSettings |

**HouseholdSettings:** `{default_servings, currency, show_stocked_needs,
members: [{id, name}]}`. `members` are the users of the household, to choose who eats a meal. `currency` is the ISO 4217
code prices are noted in, set with `APP_CURRENCY`. `default_servings` is the number of servings a meal is
planned and shopped for unless another number is chosen. Clients preset it
when planning and show recipes scaled to it. `2` until the household changes
it. With `show_stocked_needs` clients note on the shopping list what the
meals need that is at home already, the list's `in_stock`. Off until the
household switches it on.

## Import settings

| Method | Path | Body | Answer |
|---|---|---|---|
| GET | `/settings/import` | | ImportSettings |
| PATCH | `/settings/import` | `identify_as_browser: bool` | ImportSettings |
| POST | `/settings/import/cookies` | multipart `cookies` | ImportSettings |
| DELETE | `/settings/import/cookies` | | ImportSettings |

**ImportSettings:** `{identify_as_browser, has_cookies}`. With
`identify_as_browser` web pages are fetched with the user agent of a browser,
for sites that turn the importer away. The cookie file is a Netscape format
export from a browser signed in to a video platform that only serves videos
to signed-in users; its content is never returned.

## Products and review

| Method | Path | Body or query | Answer |
|---|---|---|---|
| GET | `/products` | `?search=` (name or alias) | Paginated Product |
| GET | `/products/{id}` | | Product with conversions and offers |
| POST | `/products` | ProductInput | Product, `201` |
| PATCH | `/products/{id}` | ProductInput, all fields optional | Product |
| DELETE | `/products/{id}` | | `204`; `409` if a recipe uses it |
| GET | `/review` | | Paginated Product awaiting confirmation |
| POST | `/products/{id}/confirm` | | Product; confirms it with all conversions |
| POST | `/products/{id}/merge` | `into: <product id>` | The remaining Product |
| PUT | `/products/{id}/conversions/{unit id}` | `amount_in_base`: number, or `null` for "cannot be converted" | Conversion; `422` for a number on a unit a rule settles |
| DELETE | `/products/{id}/conversions/{unit id}` | | `204`; a unit a rule settles stays recorded as not convertible |
| POST | `/products/{id}/offers` | `store_id` or `store` (a name, created if new), neither for a size sold everywhere, `amount?`, `unit?` (the product's base unit when left out), `price?` | Offer, `201` |
| PATCH | `/product-offers/{id}` | `store_id?`, `store?`, `amount?`, `unit?`, `price?` | Offer |
| DELETE | `/product-offers/{id}` | | `204` |
| GET | `/stores` | | `[Store]` by name |
| POST | `/stores` | `name` | Store, `201`; `422` when a store has that name, ignoring case |
| PATCH | `/stores/{id}` | `name?`, `is_active?`, `is_preferred?` | Store |
| DELETE | `/stores/{id}` | | `204`; removes the store with its offers |
| POST | `/products/{id}/aliases` | `name` | Product |
| DELETE | `/product-aliases/{id}` | | `204` |

- **Product:** `{id, name, plural_name, icon, base_unit, is_pantry_staple,
  stock_level, shelf_life_opened_days, shelf_life_days, note, buy_as_id, buy_as: {id, name}|null, generic_id,
  generic: {id, name}|null, status,
  enriched_at, recipe_count, store_section: StoreSection|null,
  aliases: [string], conversions: [Conversion], offers: [Offer]}`.
  `is_pantry_staple` marks what the household does not count by amount,
  such as salt or oil; a suggestion of the AI only counts once the product
  is `confirmed`. A staple is counted roughly instead: `stock_level` is
  `there`, `low` or `out`. While it is there it is neither shopped for nor
  taken out of the pantry by cooking. A staple that is low or out gets an
  Item without amounts on every running shopping list, whether or not a
  meal uses it; checking that Item off sets it to `there`, opening it again
  to `out`. `shelf_life_opened_days` is how long the product keeps once
  opened, `shelf_life_days` how long an unopened package keeps from the day
  it was bought; `null` for products that keep for months.
  `buy_as_id` names the product this one is bought as, such as onions for
  red onions or pickles for pickle brine: it shares that product's item on
  the shopping list, while recipes keep naming this one. It is one level
  deep, so a product others are bought as cannot be bought as something
  else (`422`). Changing it refreshes the shopping lists still running.
  `generic_id` names the generic product this one is a kind of, such as
  onion for red onion. A recipe that asks for the generic is content with
  any kind, one that asks for a kind is not content with another: when a
  period needs both, the kind is bought for both, and kinds at home serve
  the generic need. It is one level deep and both share the base unit
  (`422`). Changing it refreshes the running shopping lists too. `status` is `suggested`
  or `confirmed`. `icon` is the key of a line icon for the shopping list
  tile (listed in `resources/icons/products/manifest.json`; clients show the generic icon of the store section, `section-<key>`, for products without one or with a key they do not know), or
  `null`. `recipe_count`, `conversions` and `offers` are only present on
  the detail and review endpoints.
- **Conversion:** `{id, unit: Unit, amount_in_base, status, source}`: one
  `unit` of the product equals `amount_in_base` of its base unit. An
  `amount_in_base` of `null` states that the unit cannot be converted for
  this product. Every product states a conversion for grams or
  milliliters (the one its base unit is not), tablespoons, teaspoons,
  pinches and pieces, next to the units its recipes use. A `source` of
  `rule` marks units that never convert and take no amount: pieces of a
  product sold by weight or volume, and weights, volumes and spoons of a
  product sold by the piece. Nothing is assumed where a conversion is
  missing. `PATCH /products/{id}` with a new `base_unit` discards the
  conversions and asks the AI again.
- **Offer:** `{id, store_id, store, amount, unit, price}`: a package the
  product is sold in. `amount` and `unit` are its size as the shelf label
  states it, `unit` being one that measures what the product is bought by
  (`g` or `kg` by weight, `ml` or `l` by volume, `piece`); `price` is what
  it costs, in the currency of the household settings. Size and price may
  be `null`. `store_id` names the store that sells it and `store` repeats
  its name; both are `null` for a size sold everywhere. Clients that keep
  the stores take name and state from there, since changing a store does
  not change its products. Offers are the package sizes of a product: the
  shopping list buys in the sizes sold everywhere and those of preferred
  stores, and falls back to the other active stores only for products
  none of these sells. A bought package is listed with the offer id as
  `package_id` and the store's name as label, empty for sizes sold
  everywhere.
- **Store:** `{id, name, is_active, is_preferred, offer_count}`. A store
  that is not active, for example while it is rebuilt, is not offered when
  noting where a product is sold, its offers are shown as paused and its
  sizes are not bought. Preferred stores are where the household usually
  goes.

Values entered through the API count as confirmed. `source` is `ai`, `user`
or `import`.

## Meal plan

| Method | Path | Body or query | Answer |
|---|---|---|---|
| GET | `/meal-plan` | `?from=&to=` | List of Entry |
| POST | `/meal-plan` | `date`, `meal`, `recipe_id`, either `servings` (optional, default from the household settings) or `eater_ids: [user id]` with `guests`, and optionally `homemade_recipe_ids: [recipe id]` | Entry, `201` |
| PATCH | `/meal-plan/{id}` | any of the above, `cooked: bool`, `used: [{ingredient_id, quantity?, all?, left?, left_in_pieces?}]` | Entry; moves, swaps or resizes it |
| DELETE | `/meal-plan/{id}` | | `204` |
| POST | `/meal-plan/{id}/homemade` | `recipe_id` | The part as an Entry, `201`; `422` when the recipe yields nothing the dish uses |
| POST | `/meal-plan/{id}/sides` | `recipe_id` | The side as an Entry, `201`; `422` when the dish is not served with sides of that kind or the entry is a side itself |
| PUT | `/meal-plan/{id}/portion-feedback` | `verdict`: `too_small`, `right`, `too_big` or `null` | Entry |
| POST | `/meal-plan/shift` | `from`, `days` (−14 to 14, not 0) | The Entries that moved: all not cooked from that day on |
| GET | `/meal-plan/reasons` | `?from=&to=` | `{data: [{entry_id, reasons: [Reason]}]}` for the entries of the period |
| POST | `/meal-plan/{id}/skip` | | `204`; drops a meal that is not cooked after all with its sides and parts; what was bought for it stays in the pantry; `422` for a side or a cooked meal |
| GET | `/meal-plan/{id}/spoilage` | `?date=` | `{data: [{product_id, name, expires_on}]}`: what the meal, its sides and its parts use that no longer keeps when the meal is cooked on that day, the earliest first. Counts stock with a day it expires on or was opened on, and packages bought for the meal that another meal opens earlier. Changes nothing; clients show it as a hint before moving a meal |
| POST | `/meal-plan/suggest` | PlanRequest | List of Suggestion plus `meta.candidate_count`; nothing is saved |
| POST | `/meal-plan/batch` | `entries: [{date, meal, recipe_id, servings, side_recipe_ids?}]` | The Entries of the dishes that were added, `201`; their sides are added with them |

**Entry:** `{id, parent_id, makes_product_id, date, meal, servings, portions, guests,
eaters: [{user_id, name, factor}]|null, portion_feedback: [{user_id,
verdict}], cooked_at, recipe: RecipeSummary}`

A recipe that is a side dish names its `side_kind`, and a dish lists the kinds
of side it is served with in `side_options`. A side is an Entry of its own
whose `parent_id` names the meal it is served with. It shares day, meal and
eaters with that meal and has its own `portions` and portion feedback. Sides
follow when their meal is moved, resized, marked as cooked or removed, and
those a new dish is not served with are dropped when the recipe of the meal
changes. A side that is moved to another day or meal becomes a meal of its
own. Clients that do not know sides show them as further meals of the day.

A recipe can yield a product other dishes use as an ingredient:
`yields_product_id` with the `yields_quantity` it makes as written, in the
unit `yields_unit_id` or in pieces. The full Recipe also carries
`yields_product`, `yields_quantity` and `yields_unit_id`. A planned meal that
needs such a product can make it at home: the part is an Entry whose
`parent_id` names the meal and whose `makes_product_id` names the product. Its
`portions` are what yields the amount the meal needs, it names no eaters, and
the shopping list buys its ingredients in place of the product. Parts follow
their meal like sides do. The choice is remembered per product: later meals
that need it get the part when they are planned, until a part is removed with
`DELETE /meal-plan/{id}`, which buys the product again from then on. A
request that plans or changes a meal can name `homemade_recipe_ids` instead:
the meal then makes exactly those, and the choice is remembered the same way.
`GET /recipes/{id}/homemade` tells the remembered recipe of every product as
`chosen_recipe_id`.

`servings` counts the people who eat, `portions` is what is cooked and
shopped for: clients scale the recipe by it. `eaters` names the household
members who eat, each with the share of a standard portion that suits
them, and `guests` the others, who count with a standard portion each.
Sending `eater_ids` (which may be empty) and `guests` sets the servings to
their sum. Sending only `servings` names every member when the servings
seat the whole household, with guests for the rest, and nobody otherwise;
then every serving is a standard portion.

With the portion feedback the signed-in user says how the portion was for
them. From these verdicts follows the `factor` of a member, between 0.5
and 2: a verdict moves the portion of that recipe by about 15 % beyond the
one that was served, the same verdict again moves it further, opposite
verdicts settle between the two portions and narrow down with every
further one. Recipes without a verdict of the member follow all their
verdicts cautiously. Entries from today on that are not cooked and have no
verdict yet take over new factors, and their shopping lists follow.

Every change to the plan that touches what is cooked, on which day and for
how many, refreshes the shopping lists covering the days before and after
the change, unless their leftovers went to the pantry.

**Reason:** why a meal goes with the rest of the plan, for the clients to
put into words. Reasons are computed from the plan as it is, so they follow
every change.

- `{type: "shares", products: [name], with: [{title, date}]}`: the meal
  draws from the same products as other meals, the most perishable first.
- `{type: "pantry", products: [name]}`: it uses what the pantry holds, what
  expires first first.
- `{type: "favorite"}`: the user marked the recipe as favorite.
- `{type: "rating", value}`: the household rates it well; `value` is the
  average from 0 to 10.
- `{type: "last_planned", days}`: it was last planned that many days before
  the period; `{type: "not_recent"}` when not within 60 days.
- `{type: "quick", minutes}`: a quick recipe on a weekday, only in
  suggestions that asked for those; `minutes` may be `null` for recipes
  tagged as quick.

**PlanRequest:**

- `from`, `to`: the period, at most 31 days. All its entries are taken into
  account.
- `slots: [{date, meal}]`: the days and meals to fill. Slots that already
  have an entry or for which no recipe matches are left out of the answer.
- `servings` (optional, default from the household settings)
- `preferences` (optional object of booleans): `use_leftovers` (default
  `true`) chooses recipes that use up opened packages and the pantry,
  `quick_on_weekdays` (`false`) only suggests recipes of at most 30 minutes
  from Monday to Friday, `prefer_not_recent` (`true`) favors recipes that were
  not planned for a long time, `prefer_favorites` (`false`) favors the user's
  favorites and well rated recipes, `variety` (`true`) avoids repeats and the
  same cuisine on consecutive days.
- `tag_ids: [int]`, `courses: [key]` (optional): only suggest recipes that
  carry one of the tags or belong to one of the courses.
- `keep: [{date, meal, recipe_id}]` (optional): suggestions the user locked.
  They are returned unchanged.
- `avoid: [{date, meal, recipe_id}]` (optional): recipes not to suggest for a
  slot again, used to re-roll a single meal.

**Suggestion:** `{date, meal, recipe: RecipeSummary, side: RecipeSummary|null, kept, reasons: [Reason]}`,
ordered by day and meal. `side` proposes one of the sides a dish is served
with; send it back as `side_recipe_ids` of the batch to plan it. A recipe
that is a side itself is never suggested alone, neither here nor in a
dinner round. Every call may answer with a different plan. `meta.candidate_count` is
the number of recipes that were eligible.

## Pantry

| Method | Path | Body | Answer |
|---|---|---|---|
| GET | `/pantry` | | List of PantryItem, soonest expiry first |
| GET | `/pantry/staples` | | List of Product: the confirmed staples with their `stock_level`, those that are low or out first, then by name. The level is changed with `PATCH /products/{id}` |
| GET | `/pantry/rests` | | `{data: {rests: [PantryItem], recipes: [{recipe: RecipeSummary, uses: [{product_id, name}], missing_count}]}}`: opened stock that spoils and that no meal of the next 14 days uses, soonest expiry first, and up to 12 dishes that use it. `uses` names the rests a dish uses, a kind counting for a recipe that asks for its generic product; `missing_count` is the number of products to buy for the household's usual servings. Dishes that use more rests come first, then those that need less |
| POST | `/pantry` | `product_id`, `amount`, `in_pieces?`, `opened_on`, `expires_on` | PantryItem, `201` |
| PATCH | `/pantry/{id}` | any of the above | PantryItem |
| DELETE | `/pantry/{id}` | | `204` |

**PantryItem:** `{id, amount, in_pieces, opened_on, expires_on, product: Product}`.
`amount` is in the product's base unit. Stock of a product sold by weight or
volume can be counted in pieces instead, which `in_pieces` states; pieces
never convert into the base unit. Recipe lines in pieces are served from
such stock, lines in a weight or volume from the rest.

The pantry follows what happens. Checking an Item of a shopping list off
puts what it bought into the pantry as unopened stock that expires after the
product's `shelf_life_days`, under the kind that was taken of a generic
product; opening the Item again takes it back.
Skipped Items, substitutes and manual Items stock nothing. Marking a meal as
cooked takes the amounts of its recipe for the portions cooked out of the
pantry, stock that expires first going first; a generic ingredient takes any
of its kinds, staples and ingredients without an amount in the base unit are
not counted, and a package that is not used up counts as opened on the day of
the meal and expires after the product's shelf life. `used`, sent with `cooked: true`,
says what the household really used of ingredient lines of the meal, its
sides and its parts: `quantity` in the unit of the line for the portions
cooked, `0` for a line that was left out, or `all: true` for everything of
the product that is at home. Lines that are not named are taken as the
recipe says. Where a line was served from stock in the other measure, such
as four potatoes from a bag counted in grams, `left` says how much of that
stock stays, in pieces with `left_in_pieces: true` and in the base unit
otherwise; the line itself takes nothing then. Marking the meal as not cooked puts everything back.
A meal more than three days back leaves the stock alone. Lists still running
are refreshed after every change of the pantry.
Without `expires_on` the expiry follows from the product's shelf life.

## Shopping lists

| Method | Path | Body | Answer |
|---|---|---|---|
| POST | `/shopping-lists` | `from`, `to` | ShoppingList; `201` when created, `200` when refreshed |
| GET | `/shopping-lists/current` | | ShoppingList of the latest period; `404` if none |
| GET | `/shopping-lists/{id}` | | ShoppingList |
| PUT | `/shopping-lists/{id}/stock-answers/{product id}` | `answer`: `covered`, `buy` or `null` | ShoppingList, refreshed. Answers an Item's `stock_question`; `null` takes the answer back. `409` when nothing is asked about the product |
| POST | `/shopping-lists/{id}/missing` | `product_id` | ShoppingList, refreshed. States that a product the list counts on is not at home: its stock is emptied, that of its kinds included, so that it is bought. A staple is noted as `out` instead |
| POST | `/shopping-lists/{id}/stock-leftovers` | | ShoppingList, unchanged. Kept for clients from before the pantry followed purchases and cooking |
| POST | `/shopping-lists/{id}/items` | `label` or `product_id`, `quantity` | Manual Item, `201`. A label that names a product is linked to it. A product added by hand before is answered with its Item, unchecked, `200` |
| PATCH | `/shopping-list-items/{id}` | `checked: bool`, `skipped: bool`, `substitute_product_id` or `substitute_label`, `bought_product_id`, `label`, `quantity` | Item |
| DELETE | `/shopping-list-items/{id}` | | `204` |

- **ShoppingList:** `{id, starts_on, ends_on, leftovers_stocked_at,
  in_stock: [StockedNeed], items: [Item]}`. Items are ordered by store
  section.
- **StockedNeed:** `{product_id, name, base_unit, needed_amount, is_staple,
  uses: [{date, recipe_id, title, amount}]}`: a product the meals of the
  period need that is not bought, because the pantry covers it or because
  it is a confirmed pantry staple. Staples carry no amounts. Ordered by
  name and written whenever the list is created or refreshed.
- **Item:** `{id, label, quantity, is_manual, needed_amount, purchase_amount,
  packages: [{package_id, label, amount, count}], leftover_amount,
  wasted_amount, uses: [{date, recipe_id, title, amount}], is_approximate,
  extra_amounts: [{quantity, unit_code}],
  stock_question: {stock_amount, stock_in_pieces, answer}|null,
  variants: [Variant], checked_at,
  skipped_at, substitute: {product_id, name}|null,
  bought: {product_id, name}|null, choices: [{product_id, name}],
  product: Product|null}`
  `quantity` is how much to buy of a manual item in the household's own
  words, such as "3" or "500 g", at most 50 characters. It is shown as
  written and counts for nothing; other items ignore it.
- **Variant:** `{product_id, name, base_unit, needed_amount,
  purchase_amount, packages, leftover_amount, wasted_amount, uses,
  extra_amounts, stock_question}`: what a product bought as the item's product needs,
  shaped like the item's own amounts. The item's own amounts are `null`
  when only its variants are needed.

Generated items name a product and the packages to buy. `leftover_amount`
remains usable after the period, `wasted_amount` expires before a recipe uses
it. `is_approximate` marks amounts based on unconfirmed conversions.
`extra_amounts` lists what recipes need in units that cannot be converted
into the base unit, to be bought in addition, for example 3 pieces. Pieces
at home are taken off first, and pieces that are bought reach the pantry
as pieces. `stock_question` is set where a need meets only stock in the
other measure: pieces or another unit that cannot be converted while the
product is at home in its base unit (`stock_in_pieces: false`), or a
weight to buy while pieces are at home (`true`). Nobody can tell from the
numbers whether `stock_amount` is enough, so the household answers:
`covered` buys nothing for the need and sets that stock aside, so no other
meal counts on it, `buy` keeps the purchase. An answer holds until need or
stock change, then `answer` is `null` again. A need that is covered and
leaves nothing to buy moves to `in_stock`, whose rows carry the same
`stock_question`. Items
without a product are manual entries or ingredient lines without a product.
Refreshing a list changes only what has not been bought: manual and
checked items stay as they are. What a checked item bought is in the
pantry, and meals that were cooked need nothing any more, so a refresh adds
an item only for what is missing beyond that. `leftovers_stocked_at` is set
on lists from before and never again; such a list stays as it is.

An item is settled by checking it off or by skipping it. `skipped` states
that it is not bought at all, for example because the ingredient is left
out. A substitute, sent together with `checked: true`, states that
something else was bought in its place: a product, or any text, which is
linked to the product known under that name. Opening an item again with
`checked: false` forgets its substitute. The item of a generic product
lists its kinds as `choices`; `bought_product_id`, sent together with
`checked: true`, names the one that was taken (`422` for anything else),
which is what goes into the stock. Skipped and substituted items
stay through a refresh, keep their product off the list, add nothing to
the stock, and when leftovers are moved to the pantry the stock of their
products stays as it is.
