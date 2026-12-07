export type BaseUnit = 'g' | 'ml' | 'piece';
export type ReviewStatus = 'suggested' | 'confirmed';
export type ValueSource = 'ai' | 'user' | 'import' | 'rule';
export type TagType = 'meal' | 'tag';
export type CourseKey =
    'starter' | 'soup' | 'salad' | 'main' | 'side' | 'dessert' | 'baking' | 'snack' | 'drink';
export type SideKindKey = 'potato' | 'rice' | 'pasta' | 'bread' | 'vegetable' | 'salad';
export type MealType = 'breakfast' | 'lunch' | 'dinner' | 'dessert' | 'snack';
export type ImportStatus = 'pending' | 'processing' | 'completed' | 'failed';

export interface ServerInfo {
    name: string;
    content_locale: string;
    supported_locales: string[];
    auth_methods: ('password' | 'oidc')[];
    oidc: { issuer: string; client_id: string; name?: string | null } | null;
}

export interface User {
    id: number;
    username: string;
    name: string;
    email: string | null;
    meal_check_time: string | null;
}

export interface Session {
    token: string;
    user: User;
}

export interface Unit {
    id: number;
    key: string | null;
    code: string;
    name: string;
    plural_name: string;
    kind: 'mass' | 'volume' | 'product_specific';
    factor_to_base: number | null;
}

export interface StoreSection {
    id: number;
    key: string | null;
    name: string;
    position: number;
}

export interface Course {
    key: CourseKey;
    name: string;
}

/**
 * What a side dish can be based on.
 */
export interface SideKind {
    key: SideKindKey;
    name: string;
}

export interface Tag {
    id: number;
    type: TagType;
    key: string;
    name: string;
}

export interface Tool {
    id: number;
    name: string;
    is_owned: boolean;
    recipe_count?: number;
}

export interface Conversion {
    id: number;
    unit: Unit;
    amount_in_base: number | null;
    status: ReviewStatus;
    source: ValueSource;
}

export interface Store {
    id: number;
    name: string;
    is_active: boolean;
    is_preferred: boolean;
    offer_count?: number;
}

export type OfferUnit = 'g' | 'kg' | 'ml' | 'l' | 'piece';

export interface ProductOffer {
    id: number;
    store_id: number | null;
    store: string | null;
    amount: number | null;
    unit: OfferUnit | null;
    price: number | null;
}

/**
 * How much there is of a staple, which is counted roughly.
 */
export type StockLevel = 'there' | 'low' | 'out';

export interface Product {
    id: number;
    name: string;
    plural_name: string | null;
    icon: string | null;
    base_unit: BaseUnit;
    is_pantry_staple: boolean;
    stock_level: StockLevel;
    shelf_life_opened_days: number | null;
    shelf_life_days: number | null;
    note: string | null;
    buy_as_id: number | null;
    buy_as?: { id: number; name: string } | null;
    generic_id: number | null;
    generic?: { id: number; name: string } | null;
    status: ReviewStatus;
    enriched_at: string | null;
    recipe_count?: number;
    store_section?: StoreSection | null;
    aliases?: string[];
    conversions?: Conversion[];
    offers?: ProductOffer[];
}

export interface ProductInput {
    name?: string;
    plural_name?: string | null;
    icon?: string | null;
    store_section_id?: number | null;
    base_unit?: BaseUnit;
    is_pantry_staple?: boolean;
    shelf_life_opened_days?: number | null;
    shelf_life_days?: number | null;
    stock_level?: StockLevel;
    note?: string | null;
    buy_as_id?: number | null;
    generic_id?: number | null;
}

export interface RecipeSummary {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    course: CourseKey | null;
    course_name: string | null;
    side_kind: SideKindKey | null;
    side_kind_name: string | null;
    side_options: SideKindKey[];
    yields_product_id: number | null;
    servings: number | null;
    yield_text: string | null;
    prep_minutes: number | null;
    cook_minutes: number | null;
    cover_url: string | null;
    tags?: Tag[];
    rating?: number | null;
    is_favorite?: boolean;
    average_rating?: number | null;
    rating_count?: number;
}

export interface Ingredient {
    id: number;
    position: number;
    section: string | null;
    quantity: number | null;
    unit: Unit | null;
    product: Product | null;
    note: string | null;
    is_estimated: boolean;
    raw_text: string | null;
}

export interface Step {
    id: number;
    position: number;
    section: string | null;
    text: string;
}

export interface Recipe extends RecipeSummary {
    source_url: string | null;
    source_platform: string | null;
    source_caption: string | null;
    video_url: string | null;
    meal_tags_locked: boolean;
    yields_product: Product | null;
    yields_quantity: number | null;
    yields_unit_id: number | null;
    ingredients: Ingredient[];
    steps: Step[];
    tools: Tool[];
}

export interface IngredientInput {
    section: string | null;
    product_id: number | null;
    quantity: number | null;
    unit_id: number | null;
    note: string | null;
    is_estimated: boolean;
    raw_text: string | null;
}

export interface RecipeInput {
    title: string;
    description: string | null;
    course: CourseKey | null;
    side_kind: SideKindKey | null;
    side_options: SideKindKey[];
    yields_product_id: number | null;
    yields_quantity: number | null;
    yields_unit_id: number | null;
    servings: number | null;
    yield_text: string | null;
    prep_minutes: number | null;
    cook_minutes: number | null;
    source_url: string | null;
    tag_ids: number[];
    tool_ids: number[];
    ingredients: IngredientInput[];
    steps: { section: string | null; text: string }[];
}

export interface RecipeImport {
    id: number;
    url: string | null;
    photo_count: number;
    dish_count: number | null;
    status: ImportStatus;
    stage: 'downloading' | 'analyzing' | 'saving' | null;
    error: string | null;
    error_message: string | null;
    created_at: string;
    recipe?: RecipeSummary | null;
    recipes?: RecipeSummary[];
}

export type PortionVerdict = 'too_small' | 'right' | 'too_big';

/**
 * A planned meal. `servings` counts the people who eat, `portions` is
 * what is cooked: members among the eaters count with the portion that
 * suits them, guests with a standard one.
 */
export interface MealPlanEntry {
    id: number;
    parent_id: number | null;
    makes_product_id: number | null;
    date: string;
    meal: MealType;
    servings: number;
    portions: number;
    guests: number;
    eaters: { user_id: number; name: string | null; factor: number }[] | null;
    portion_feedback: { user_id: number; verdict: PortionVerdict }[];
    cooked_at: string | null;
    recipe: RecipeSummary;
}

/**
 * An ingredient of a dish that can be made at home, with the recipes that
 * yield it and the one the household makes it with.
 */
export interface HomemadeOption {
    product: { id: number; name: string };
    chosen_recipe_id: number | null;
    recipes: RecipeSummary[];
}

/**
 * Why a meal goes with the rest of the plan.
 */
/**
 * Opened stock that spoils with nothing planned for it, and dishes that
 * would use it up, each with the rests it uses and the number of
 * products still to buy for it.
 */
export interface PantryRests {
    rests: PantryItem[];
    recipes: { recipe: RecipeSummary; uses: { product_id: number; name: string }[]; missing_count: number }[];
}

/**
 * An ingredient of a meal that no longer keeps when the meal is moved to
 * a later day, with the last day it keeps.
 */
export interface SpoiledProduct {
    product_id: number;
    name: string;
    expires_on: string;
}

export type PlanReason =
    | { type: 'shares'; products: string[]; with: { title: string; date: string }[] }
    | { type: 'pantry'; products: string[] }
    | { type: 'favorite' }
    | { type: 'rating'; value: number }
    | { type: 'last_planned'; days: number }
    | { type: 'not_recent' }
    | { type: 'quick'; minutes: number | null };

export type DinnerRoundStatus = 'voting' | 'matched' | 'undecided';

export interface DinnerCard {
    recipe: RecipeSummary;
    missing_count: number;
    my_vote: boolean | null;
    liked_by_others: boolean;
}

export interface DinnerRound {
    id: number;
    date: string;
    is_solo: boolean;
    status: DinnerRoundStatus;
    match: RecipeSummary | null;
    cards: DinnerCard[];
    members: { name: string; voted_count: number }[];
}

export interface DinnerRoundOptions {
    is_solo: boolean;
    only_available: boolean;
    max_minutes: number | null;
}

export interface PantryItem {
    id: number;
    amount: number;
    in_pieces: boolean;
    opened_on: string | null;
    expires_on: string | null;
    product: Product;
}

export type StockAnswer = 'covered' | 'buy';

/**
 * Stock in another measure than a need, of which nobody can tell from the
 * numbers whether it is enough, and what the household said about it.
 */
export interface StockQuestion {
    stock_amount: number;
    stock_in_pieces: boolean;
    answer: StockAnswer | null;
}

/**
 * What one product of a shopping list item needs and what to buy of it.
 */
export interface ShoppingAmounts {
    needed_amount: number | null;
    purchase_amount: number | null;
    packages: { package_id: number; label: string; amount: number; count: number }[];
    leftover_amount: number;
    wasted_amount: number;
    uses: { date: string; recipe_id: number; title: string; amount: number }[];
    extra_amounts: { quantity: number; unit_code: string }[];
    stock_question: StockQuestion | null;
}

/**
 * A product bought as the item's product, with its own amounts.
 */
export interface ShoppingVariant extends ShoppingAmounts {
    product_id: number;
    name: string;
    base_unit: BaseUnit;
}

export interface ShoppingListItem extends ShoppingAmounts {
    id: number;
    label: string | null;
    quantity: string | null;
    is_manual: boolean;
    is_approximate: boolean;
    variants: ShoppingVariant[];
    checked_at: string | null;
    skipped_at: string | null;
    substitute: { product_id: number | null; name: string } | null;
    bought: { product_id: number; name: string | null } | null;
    choices: { product_id: number; name: string }[];
    product?: Product | null;
}

/**
 * A product the meals of a list need that is not bought, because the
 * pantry covers it or because it is permanently in stock.
 */
export interface StockedNeed {
    product_id: number;
    name: string;
    base_unit: BaseUnit;
    needed_amount: number | null;
    is_staple: boolean;
    uses: { date: string; recipe_id: number; title: string; amount: number | null }[];
    stock_question?: StockQuestion | null;
}

export interface ShoppingList {
    id: number;
    starts_on: string;
    ends_on: string;
    leftovers_stocked_at: string | null;
    in_stock: StockedNeed[];
    items: ShoppingListItem[];
}

export interface Paginated<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
}
