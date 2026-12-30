import assert from "node:assert/strict";
import test from "node:test";
import { filterVouchers } from "../../resources/js/voucher-filters.js";

const items = [
    { title: "Spa Ritual", search: "Spa Ritual massage Wellness", category: "wellness", price: 700, position: 0 },
    { title: "Lunch", search: "Lunch set for two Dining", category: "dining", price: 700, position: 1 },
    { title: "Dinner", search: "Dinner set for two Dining", category: "dining", price: 1000, position: 2 },
];
const titles = (options) => filterVouchers(items, options).map((item) => item.title);

test("sorts by price and keeps the server order for equal prices", () => {
    assert.deepEqual(titles(), ["Spa Ritual", "Lunch", "Dinner"]);
    assert.deepEqual(titles({ sort: "price-desc" }), ["Dinner", "Spa Ritual", "Lunch"]);
});

test("sorts alphabetically in both directions", () => {
    assert.deepEqual(titles({ sort: "name-asc" }), ["Dinner", "Lunch", "Spa Ritual"]);
    assert.deepEqual(titles({ sort: "name-desc" }), ["Spa Ritual", "Lunch", "Dinner"]);
});

test("combines the category with a search on every word", () => {
    assert.deepEqual(titles({ category: "dining", query: " TWO  dinner " }), ["Dinner"]);
    assert.deepEqual(titles({ category: "wellness", query: "dinner" }), []);
});

test("does not reorder the original list", () => {
    titles({ sort: "name-asc" });
    assert.equal(items[0].title, "Spa Ritual");
});
