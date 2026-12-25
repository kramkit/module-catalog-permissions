"""Regression cases for the untimed REST money and ownership checks."""
import copy
import unittest

from cart_check import verify


class CartCheckTest(unittest.TestCase):
    def setUp(self):
        self.saved = {"id": 7, "customer": {"id": 1}, "store_id": 2, "is_active": True, "items": [
            {"item_id": 11, "quote_id": "7", "sku": "hidden", "price": 15, "qty": 1},
            {"item_id": 12, "quote_id": "7", "sku": "visible", "price": 30, "qty": 1}]}
        items = copy.deepcopy(self.saved["items"][1:])
        self.cart = {**self.saved, "items": items, "items_count": 1, "items_qty": 1,
                     "extension_attributes": {"shipping_assignments": [{"items": copy.deepcopy(items)}]}}
        self.totals = {"subtotal": 30, "base_subtotal": 30, "subtotal_with_discount": 30, "grand_total": 30,
                       "base_grand_total": 30, "discount_amount": 0, "tax_amount": 0, "shipping_amount": 0,
                       "items_qty": 1, "items": [{"item_id": 12, "qty": 1, "price": 30, "row_total": 30}],
                       "total_segments": [{"code": "subtotal", "value": 30}, {"code": "grand_total", "value": 30}]}

    def test_correct_projection(self):
        verify(self.cart, self.totals, self.saved, ["visible"])

    def test_wrong_customer_and_stale_shipping_lines(self):
        for changed in ({"customer": {"id": 8}}, {"id": 8}, {"items_qty": 2},
                        {"extension_attributes": {"shipping_assignments": [{"items": self.saved["items"]}]}}):
            with self.assertRaises(ValueError):
                verify({**self.cart, **changed}, self.totals, self.saved, ["visible"])

    def test_wrong_amounts_and_stale_segments(self):
        for key in ("grand_total", "base_subtotal", "subtotal_with_discount", "tax_amount"):
            with self.assertRaises(ValueError):
                verify(self.cart, {**self.totals, key: 45}, self.saved, ["visible"])
        self.totals["total_segments"][0]["value"] = 45
        with self.assertRaises(ValueError):
            verify(self.cart, self.totals, self.saved, ["visible"])

    def test_wrong_or_duplicated_line_identifiers(self):
        for row in ({"item_id": 11}, {"item_id": 12}, {"item_id": 33}):
            with self.assertRaises(ValueError):
                verify(self.cart, {**self.totals, "items": self.totals["items"] + [row]}, self.saved, ["visible"])
