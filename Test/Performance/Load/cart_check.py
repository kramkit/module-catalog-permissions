"""Check saved carts and monetary totals on the isolated, adjustment-free two-line fixture."""
import argparse
import json
import os
from decimal import Decimal
from pathlib import Path

from run import fixture
from scenarios import BUYERS, Store


def require(ok, message):
    if not ok:
        raise ValueError(message)


def lines(rows, key):
    index = {row[key]: row for row in rows}
    require(len(index) == len(rows), "Duplicate cart line.")
    return index


def amount(value):
    require(type(value) in (int, float) and Decimal(str(value)).is_finite(), "Invalid amount.")
    return Decimal(str(value))


def verify(cart, totals, original, skus):
    """Each simple SKU has quantity one, with one currency and no taxes, discounts or shipping fees."""
    quote = original["id"]
    require(quote and cart["id"] == quote and cart["customer"]["id"] == original["customer"]["id"]
            and cart["store_id"] == original["store_id"] and cart["is_active"], "Cart identity changed.")
    previous = lines(original["items"], "sku")
    current = lines(cart["items"], "sku")
    require(set(current) == set(skus) and cart["items_count"] == cart["items_qty"] == totals["items_qty"] == len(skus),
            "Unexpected visible cart quantities.")
    assignments = cart["extension_attributes"]["shipping_assignments"]
    require(len(assignments) == 1 and lines(assignments[0]["items"], "sku") == current,
            "Shipping assignment differs from the visible cart.")
    amounts = lines(totals["items"], "item_id")
    require(set(amounts) == {previous[sku]["item_id"] for sku in skus}, "Unexpected monetary lines.")
    expected = Decimal(0)
    for sku, item in current.items():
        saved = previous[sku]
        row = amounts[saved["item_id"]]
        price = amount(saved["price"])
        require(str(item["quote_id"]) == str(quote) and item["item_id"] == saved["item_id"]
                and item["qty"] == row["qty"] == 1 and amount(item["price"]) == price
                and price == amount(row["price"]) == amount(row["row_total"]), "Cart line or price changed.")
        expected += price
    for key in ("subtotal", "base_subtotal", "subtotal_with_discount", "grand_total", "base_grand_total"):
        require(amount(totals[key]) == expected, "Unexpected saved cart amount.")
    for key in ("discount_amount", "tax_amount", "shipping_amount"):
        require(amount(totals[key]) == 0, "Use a fixture without price adjustments.")
    segments = lines(totals["total_segments"], "code")
    for code in ("subtotal", "grand_total"):
        require(amount(segments[code]["value"]) == expected, "Unexpected total segment.")


def run(root, profile):
    store = Store(profile)
    require(os.environ.get("PERMISSIONS_TEST_PASSWORD"), "Set the isolated fixture password.")
    fixture(root, profile, "inspect")
    expected = [profile["skus"][0], profile["skus"][3]]
    saved = {}
    calls = 0
    try:
        fixture(root, profile, "baseline")
        store.sign_in()
        store.carts()
        fixture(root, profile, "grant")
        fixture(root, profile, "open-exception")
        for state in ("baseline", "active", "revoke", "grant", "close-exception", "open-exception", "baseline"):
            fixture(root, profile, state)
            for buyer in BUYERS:
                cart = store.setup_request("/carts/mine", name=buyer)
                totals = store.setup_request("/carts/mine/totals", name=buyer)
                require(cart["customer"]["email"] == f"load-{buyer}@example.invalid", "Wrong customer.")
                original = saved.setdefault(buyer, cart)
                hidden = state != "baseline" and (buyer != "north" or state in ("revoke", "close-exception"))
                verify(cart, totals, original, expected[1:] if hidden else expected)
                calls += 2
            require(len({entry["id"] for entry in saved.values()}) == len(BUYERS), "Shared fixture cart.")
    finally:
        try:
            fixture(root, profile, "grant")
            fixture(root, profile, "open-exception")
        finally:
            fixture(root, profile, "restore")
    return calls


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=Path)
    parser.add_argument("--profile", type=Path, required=True)
    args = parser.parse_args()
    print("Verified REST cart and total responses", run(args.root, json.loads(args.profile.read_text())))
