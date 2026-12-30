/**
 * Pure filtering and sorting for the voucher list.
 * Each item is { title, search, category, price, position }.
 */
export function filterVouchers(items, { query = "", category = "", sort = "price-asc" } = {}) {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    const byName = (a, b) => a.title.localeCompare(b.title);
    const comparators = {
        "price-asc": (a, b) => a.price - b.price,
        "price-desc": (a, b) => b.price - a.price,
        "name-asc": byName,
        "name-desc": (a, b) => byName(b, a),
    };
    const compare = comparators[sort] ?? comparators["price-asc"];

    return items
        .filter((item) => category === "" || item.category === category)
        .filter((item) => words.every((word) => item.search.toLowerCase().includes(word)))
        // Equal prices keep the order the server sent.
        .sort((a, b) => compare(a, b) || a.position - b.position);
}
