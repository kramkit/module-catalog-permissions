"""Validate local Magento permission-test responses without exposing response data."""

import json
import math
import re


class _InvalidResponse(ValueError):
    pass


def _fail(reason):
    raise _InvalidResponse(reason)


def _object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            _fail("malformed response")
        result[key] = value
    return result


def _constant(_):
    _fail("malformed response")


def _count(value):
    return type(value) is int and value >= 0


def _sku(value):
    return isinstance(value, str) and bool(value.strip())


def _list(value):
    return isinstance(value, list)


def _strings(value):
    return _list(value) and all(isinstance(item, str) for item in value)


def _items(kind, body):
    try:
        data = json.loads(body, object_pairs_hook=_object, parse_constant=_constant)
    except (ValueError, TypeError, RecursionError):
        _fail("malformed response")
    if kind in ("products", "cards"):
        if not isinstance(data, dict):
            _fail("unexpected response shape")
        if "errors" in data:
            _fail("graphql errors")
        data = data.get("data")
        if not isinstance(data, dict):
            _fail("unexpected response shape")
        if kind == "products":
            products = data.get("products")
            if not isinstance(products, dict) or "total_count" not in products:
                _fail("unexpected response shape")
            items, count = products.get("items"), products["total_count"]
        else:
            items, count = data.get("catalogPermissionProducts"), None
    else:
        if not isinstance(data, dict) or "items_count" not in data:
            _fail("unexpected response shape")
        items, count = data.get("items"), data["items_count"]
    if not _list(items):
        _fail("unexpected response shape")
    if kind != "cards" and (not _count(count) or count != len(items)):
        _fail("unexpected item count")
    seen = set()
    for item in items:
        if not isinstance(item, dict) or not _sku(item.get("sku")):
            _fail("unexpected response shape")
        if item["sku"] in seen:
            _fail("duplicate sku")
        seen.add(item["sku"])
        if kind == "cart":
            qty = item.get("qty")
            if (type(qty) not in (int, float) or qty <= 0
                    or (type(qty) is float and not math.isfinite(qty))):
                _fail("unexpected response shape")
        if kind == "cards":
            action = item.get("action")
            if action not in ("ALLOW", "PRICE", "CART"):
                _fail("unexpected card action")
            if (type(item.get("price_visible")) is not bool
                    or type(item.get("purchase_allowed")) is not bool
                    or item["price_visible"] != (action != "PRICE")
                    or item["purchase_allowed"] != (action == "ALLOW")):
                _fail("unexpected card permissions")
            if "description" not in item or not (
                item["description"] is None or isinstance(item["description"], str)
            ):
                _fail("unexpected response shape")
            if action == "PRICE" and item["description"] is not None:
                _fail("unexpected card permissions")
    return items


_HTML_ERROR = re.compile(
    r"there has been an error processing your request"
    r"|exception printing is disabled"
    r"|an error has happened during application run"
    r"|a report has been generated"
    r"|<title[^>]*>\s*(?:error|exception)\b"
    r"|<title[^>]*>\s*magento\s*[-–]\s*error\b"
    r"|<pre[^>]*>\s*(?:exception|error|fatal error)\b",
    re.IGNORECASE,
)


def validate(kind, status, headers, body, expected):
    """Raise ValueError with a generic reason when a response fails validation.

    Expected keys are status (default 200), contains, excludes, private, skus,
    and cards. Card expectations map SKUs to ALLOW, HIDE, PRICE or CART.
    Counts must describe the returned items, so use unpaginated test queries.
    """
    if kind not in ("html", "products", "cards", "cart"):
        _fail("invalid check")
    if (not isinstance(expected, dict) or not isinstance(headers, dict)
            or not isinstance(body, str) or type(status) is not int):
        _fail("invalid check")
    wanted_status = expected.get("status", 200)
    if type(wanted_status) is not int or status != wanted_status:
        _fail("unexpected status")
    if not body.strip():
        _fail("empty response")
    if not all(isinstance(k, str) and isinstance(v, str) for k, v in headers.items()):
        _fail("invalid check")
    private = expected.get("private", False)
    if type(private) is not bool:
        _fail("invalid check")
    directives = {part.strip().lower() for part in headers.get("cache-control", "").split(",")}
    if private and "no-store" not in directives:
        _fail("missing private cache control")
    for key in ("contains", "excludes"):
        values = expected.get(key, [])
        if not _strings(values):
            _fail("invalid check")
        if key == "contains" and any(value not in body for value in values):
            _fail("missing required content")
        if key == "excludes" and any(value in body for value in values):
            _fail("unexpected content")
    if kind == "html":
        if not re.search(r"<html(?:\s|>)", body, re.IGNORECASE):
            _fail("unexpected response shape")
        if _HTML_ERROR.search(body):
            _fail("error page")
        if "skus" in expected or "cards" in expected:
            _fail("invalid check")
        return

    items = _items(kind, body)
    actual = {item["sku"] for item in items}
    if "skus" in expected:
        skus = expected["skus"]
        if not _list(skus) or not all(_sku(sku) for sku in skus) or len(set(skus)) != len(skus):
            _fail("invalid check")
        if actual != set(skus):
            _fail("unexpected skus")
    if "cards" in expected:
        cards = expected["cards"]
        if (kind != "cards" or not isinstance(cards, dict)
                or not all(_sku(sku) and action in ("ALLOW", "HIDE", "PRICE", "CART")
                           for sku, action in cards.items())):
            _fail("invalid check")
        visible = {sku for sku, action in cards.items() if action != "HIDE"}
        if actual != visible:
            _fail("unexpected skus")
        if any(item["action"] != cards[item["sku"]] for item in items):
            _fail("unexpected card action")
