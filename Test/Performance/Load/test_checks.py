"""Local tests for permission-response validation."""

import json
import unittest

from checks import validate


def card(sku, action):
    return {
        "sku": sku,
        "action": action,
        "price_visible": action != "PRICE",
        "purchase_allowed": action == "ALLOW",
        "description": None if action == "PRICE" else "Description",
    }


def cards(items):
    return json.dumps({"data": {"catalogPermissionProducts": items}})


class ChecksTest(unittest.TestCase):
    def check(self, kind, body, expected=None, status=200, headers=None):
        validate(kind, status, headers or {}, body, expected or {})

    def reject(self, kind, body, expected=None, status=200, headers=None):
        with self.assertRaises(ValueError) as error:
            self.check(kind, body, expected, status, headers)
        self.assertNotIn("PRIVATE-SKU", str(error.exception))
        self.assertNotIn("secret", str(error.exception))

    def test_html_and_expected_404(self):
        page = "<html><title>Product not found</title><body>Unavailable</body></html>"
        self.check("html", page, {"status": 404, "contains": ["Unavailable"]}, 404)
        self.reject("html", page, status=404)
        self.reject("html", page, {"excludes": ["Unavailable"]})
        self.check("html", "<html><p>Learn about error handling</p></html>")
        for page in (
            "<html><title>Whoops, our bad...</title>There has been an error processing your request</html>",
            "<html>Exception printing is disabled</html>",
            "<html>An error has happened during application run</html>",
            "<html><title>Error</title></html>",
            "<html><pre>Exception: secret</pre></html>",
            "",
            '{"error":"secret"}',
        ):
            with self.subTest(page=page):
                self.reject("html", page)

    def test_products_and_counts(self):
        body = json.dumps({"data": {"products": {
            "total_count": 2, "items": [{"sku": "A"}, {"sku": "B"}],
        }}})
        self.check("products", body, {"skus": ["B", "A"], "private": True},
                   headers={"cache-control": "private, no-store, max-age=0"})
        self.reject("products", body, {"skus": ["A"]})
        self.reject("products", body, {"private": True}, headers={"cache-control": "x-no-store"})
        for products in (
            {"items": [{"sku": "A"}]},
            {"total_count": 2, "items": [{"sku": "A"}]},
            {"total_count": True, "items": [{"sku": "A"}]},
            {"total_count": 2, "items": [{"sku": "A"}, {"sku": "A"}]},
            {"total_count": 1, "items": [{}]},
            {"total_count": 0, "items": None},
        ):
            with self.subTest(products=products):
                self.reject("products", json.dumps({"data": {"products": products}}))

    def test_cards_and_leakage(self):
        items = [card("A", "ALLOW"), card("B", "PRICE"), card("C", "CART")]
        expected = {"cards": {"A": "ALLOW", "B": "PRICE", "C": "CART", "PRIVATE-SKU": "HIDE"}}
        self.check("cards", cards(items), expected)
        self.reject("cards", cards(items + [card("PRIVATE-SKU", "ALLOW")]), expected)
        self.reject("cards", cards(items[:-1]), expected)
        self.reject("cards", cards([card("A", "CART"), *items[1:]]), expected)
        for patch in (
            {"description": "secret"}, {"price_visible": True},
            {"purchase_allowed": True}, {"price_visible": 0}, {"action": "HIDE"},
        ):
            with self.subTest(patch=patch):
                self.reject("cards", cards([{**card("B", "PRICE"), **patch}]))
        incomplete = card("B", "PRICE")
        del incomplete["description"]
        self.reject("cards", cards([incomplete]))
        self.check("cards", cards([]), {"cards": {"PRIVATE-SKU": "HIDE"}})

    def test_cart(self):
        self.check("cart", '{"items_count":1,"items":[{"sku":"A","qty":2.5}]}',
                   {"skus": ["A"]})
        self.check("cart", '{"items_count":0,"items":[]}', {"skus": []})
        for body in (
            '{"items_count":2,"items":[{"sku":"A","qty":1}]}',
            '{"items_count":1,"items":[{"sku":"A"}]}',
            '{"items_count":1,"items":[{"sku":"A","qty":true}]}',
            '{"items_count":1,"items":[{"sku":"A","qty":0}]}',
            '{"items_count":1,"items":[{"sku":"A","qty":NaN}]}',
            '{"items_count":0}',
        ):
            with self.subTest(body=body):
                self.reject("cart", body)

    def test_invalid_responses_and_generic_errors(self):
        for body in (
            "", "secret", "null", "[]", '{"errors":[{"message":"secret"}],"data":{}}',
            '{"data":null}', '{"data":{},"data":{}}',
        ):
            with self.subTest(body=body):
                self.reject("cards", body)
        self.reject("cards", cards([card("PRIVATE-SKU", "ALLOW")]),
                    {"skus": ["A"]})
        self.reject("cards", cards([]), {"cards": {"A": "UNKNOWN"}})


if __name__ == "__main__":
    unittest.main()
