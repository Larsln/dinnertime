/**
 * Units a quantity typed in front of a shopping item may end with.
 */
const UNITS =
    'x|g|kg|ml|cl|l|el|tl|stk\\.?|stück|pck\\.?|pkg\\.?|pack|packung|packungen|dose|dosen|flasche|flaschen|glas|gläser|becher|bund|beutel|tüte|tüten|kiste|kisten|bottle|bottles|can|cans|bag|bags|pcs?';

const LEADING_QUANTITY = new RegExp(`^(\\d+(?:[.,]\\d+)?\\s?(?:${UNITS})?)\\s+(\\S.*)$`, 'i');

/**
 * Splits what was typed for the shopping list into how much to buy and
 * what: "3 Äpfel" asks for 3 of "Äpfel", "500 g Mehl" for 500 g of
 * "Mehl". Text that does not start with a number is the item as it is.
 */
export function splitQuantity(text: string): { quantity: string | null; label: string } {
    const [, quantity, label] = LEADING_QUANTITY.exec(text.trim()) ?? [];

    return quantity && label
        ? { quantity: quantity.trim(), label: label.trim() }
        : { quantity: null, label: text.trim() };
}
