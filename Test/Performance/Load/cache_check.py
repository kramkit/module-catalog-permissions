"""Recheck warm buyer responses after changing a live fixture rule on an isolated clone."""
import argparse
import json
import os
import re
import subprocess
from dataclasses import replace
from pathlib import Path
from urllib.parse import urlsplit

from checks import validate
from run import fixture
from scenarios import Store


def check_full_cards(store, case):
    query = """query Cards($skus: [String!]!) {
      catalogPermissionProducts(skus: $skus) {
        sku action price_visible purchase_allowed ...CardDetails
      }
    }
    fragment CardDetails on KramKitCatalogPermissionProduct {
      title: name description link: url image_url
    }"""
    requested = list(case.expected["cards"])
    payload = json.dumps({"query": query, "variables": {"skus": requested}}).encode()
    status, headers, body = store.request(replace(case, payload=payload))
    validate(case.kind, status, headers, body, {**case.expected, "private": True})
    items = json.loads(body)["data"]["catalogPermissionProducts"]
    if [row["sku"] for row in items] != [sku for sku in requested if case.expected["cards"][sku] != "HIDE"]:
        raise ValueError("Unexpected product card order.")
    paths = dict(zip(store.p["skus"][:2], (store.p["product"], store.p["hidden"])))
    for row in items:
        if not row.get("title") or not str(row.get("link")).startswith(("https://", "http://")):
            raise ValueError("Missing requested product name or storefront URL.")
        expected_path = paths.get(row["sku"])
        if expected_path and urlsplit(row["link"]).path != urlsplit(expected_path).path:
            raise ValueError("The product card did not retain its storefront rewrite.")


def check_page_cache(root, profile, routing):
    """Verify both anonymous cache entries with the same routing as the HTTP pool."""
    scope, code = routing
    if scope not in ("store", "website") or not re.fullmatch(r"[A-Za-z0-9_]+", code):
        raise ValueError("Use the FastCGI run type and store or website code.")
    for route in ("product", "category"):
        result = subprocess.run(
            ["php", "-d", "memory_limit=1G", "-d", "sendmail_path=/usr/bin/false",
             str(Path(__file__).with_name("page_cache.php")), str(root), route, scope, code],
            input=json.dumps(profile), text=True, capture_output=True, timeout=60)
        if result.returncode == 1:
            raise ValueError(f"Guest {route} cache miss. Check routing, cache storage and the store context.")
        if result.returncode == 3:
            raise ValueError(f"Unexpected cached guest {route} contents.")
        if result.returncode:
            raise RuntimeError("Page cache inspection failed. Check the isolated installation and routing.")
    return 2


def run(root, profile, routing=None):
    store = Store(profile)
    if not os.environ.get("PERMISSIONS_TEST_PASSWORD"):
        raise ValueError("Set the isolated fixture password.")
    fixture(root, profile, "inspect")
    count = 0
    try:
        fixture(root, profile, "baseline")
        store.sign_in()
        store.carts()
        fixture(root, profile, "grant")
        fixture(root, profile, "open-exception")
        fixture(root, profile, "active")
        for operation in (None, "close-exception", "open-exception"):
            if operation:
                # Exercise the normal write path. No manual cache purge or new sign-in.
                fixture(root, profile, operation)
            cases = store.cases(True, revoked=operation == "close-exception")
            for case in cases:
                if case.kind == "cards":
                    check_full_cards(store, case)
                    count += 1
            for order in (cases, reversed(cases)):
                for case in order:
                    if case.kind == "products":
                        case = replace(case, headers={**case.headers, "X-Magento-Cache-Id": "a" * 64})
                    store.verify(case)
                    count += 1
            if routing:
                count += check_page_cache(root, profile, routing)
    finally:
        try:
            fixture(root, profile, "open-exception")
        finally:
            fixture(root, profile, "restore")
    return count


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=Path)
    parser.add_argument("--profile", type=Path, required=True)
    parser.add_argument("--page-cache", nargs=2, metavar=("SCOPE", "CODE"),
                        help="Check built-in guest cache entries using the FastCGI run type and code.")
    args = parser.parse_args()
    print("Passed cache checks", run(args.root, json.loads(args.profile.read_text()), args.page_cache))
