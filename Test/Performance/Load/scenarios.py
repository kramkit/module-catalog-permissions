"""Magento traffic and buyer expectations for an isolated staging clone."""
import http.client
import http.cookiejar
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request
from dataclasses import dataclass, field

from checks import validate


BUYERS = ("north", "south", "viewer")
AUDIENCES = ("guest", *BUYERS)
BODY_LIMIT = 4 * 1024 * 1024


def check_profile(profile):
    origin = profile["origin"]
    if not re.fullmatch(r"http://127\.0\.0\.1:[1-9][0-9]{3,4}", origin) or urllib.parse.urlsplit(origin).port is None:
        raise ValueError("Use a dedicated IPv4 loopback port.")
    if not re.fullmatch(r"[A-Za-z0-9_]+", profile["store"]):
        raise ValueError("Invalid store code.")
    for key in ("product", "hidden", "category", "search"):
        if not re.fullmatch(r"/[^/\s#][^\s#]*", profile[key]):
            raise ValueError("Use relative storefront paths.")
    if (len(profile["skus"]) != 4 or len(set(profile["skus"])) != 4
            or not all(isinstance(sku, str) and sku for sku in profile["skus"])
            or not profile["notice"] or not profile["price_marker"]
            or not 5 <= profile["rules"] <= 500 or not 2 <= profile["groups"] <= 100):
        raise ValueError("Invalid catalog fixture profile.")


@dataclass(frozen=True)
class Case:
    route: str
    persona: str
    path: str
    kind: str
    expected: dict
    headers: dict = field(default_factory=dict, repr=False)
    payload: bytes | None = field(default=None, repr=False)


class LocalRedirect(urllib.request.HTTPRedirectHandler):
    def __init__(self, origin):
        self.origin = origin

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not newurl.startswith(self.origin + "/"):
            raise ValueError("Unexpected sign-in destination.")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


class Store:
    def __init__(self, profile, timeout=10):
        check_profile(profile)
        self.p = profile
        self.port = urllib.parse.urlsplit(profile["origin"]).port
        self.timeout = timeout
        self.api = "/rest/" + profile["store"] + "/V1"
        self.tokens = {"guest": {}}
        self.cookies = {"guest": {}}

    def request(self, case):
        # A fresh transport for each sample prevents cross-buyer connection state.
        connection = http.client.HTTPConnection("127.0.0.1", self.port, timeout=self.timeout)
        try:
            headers = {"Accept-Encoding": "identity", **case.headers}
            if case.payload is not None:
                headers["Content-Type"] = "application/json"
            connection.request("POST" if case.payload is not None else "GET", case.path, case.payload, headers)
            response = connection.getresponse()
            data = response.read(BODY_LIMIT + 1)
            if len(data) > BODY_LIMIT:
                raise ValueError("oversized response")
            return response.status, {k.lower(): v for k, v in response.getheaders()}, data.decode("utf-8")
        finally:
            connection.close()

    def setup_request(self, path, payload=None, name="guest"):
        status, _, text = self.request(Case("setup", name, self.api + path, "setup", {},
                                           self.tokens[name], json.dumps(payload).encode() if payload is not None else None))
        if status != 200:
            raise ValueError(f"Fixture API returned {status} during {path}.")
        try:
            return json.loads(text)
        except ValueError:
            raise ValueError("Malformed fixture API response.") from None

    def sign_in(self):
        password = os.environ["PERMISSIONS_TEST_PASSWORD"]
        for name in BUYERS:
            email = "load-" + name + "@example.invalid"
            token = self.setup_request("/integration/customer/token", {"username": email, "password": password})
            if not isinstance(token, str) or not token:
                raise ValueError("Missing buyer token.")
            self.tokens[name] = {"Authorization": "Bearer " + token}
            origin = self.p["origin"]
            jar = http.cookiejar.CookieJar()
            opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), LocalRedirect(origin),
                                                 urllib.request.HTTPCookieProcessor(jar))
            with opener.open(origin + "/customer/account/login/", timeout=self.timeout) as response:
                login_page = response.read(BODY_LIMIT).decode()
            key = next((item.value for item in jar if item.name == "form_key"), None)
            if not key:
                match = re.search(r'name="form_key"[^>]*?value="([^"]+)"', login_page)
                if not match:
                    raise ValueError("Missing sign-in form key.")
                key = match[1]
            form = urllib.parse.urlencode({"form_key": key, "login[username]": email, "login[password]": password})
            with opener.open(origin + "/customer/account/loginPost/", form.encode(), timeout=self.timeout) as response:
                response.read(BODY_LIMIT)
            with opener.open(origin + "/customer/account/", timeout=self.timeout) as response:
                if email not in response.read(BODY_LIMIT).decode():
                    raise ValueError("Customer session check failed.")
            request = urllib.request.Request(origin + self.p["product"])
            jar.add_cookie_header(request)
            self.cookies[name] = {"Cookie": request.get_header("Cookie")}

    def carts(self):
        # Provision only synthetic buyer carts, once, with enforcement paused.
        for name in BUYERS:
            cart = self.setup_request("/carts/mine", {}, name)
            items = self.setup_request("/carts/mine", name=name)["items"]
            present = {item["sku"] for item in items}
            for sku in (self.p["skus"][0], self.p["skus"][3]):
                if sku not in present:
                    self.setup_request("/carts/mine/items", {"cartItem": {
                        "quote_id": str(cart), "sku": sku, "qty": 1}}, name)

    def cases(self, active, revoked=False):
        a, b, c, d = self.p["skus"]
        notice, price = self.p["notice"], self.p["price_marker"]
        product, hidden = self.p["product"], self.p["hidden"]
        cases = []
        for name in AUDIENCES:
            guest = name == "guest"
            denied = active and (name in ("south", "viewer") or (name == "north" and revoked))
            hide_price = active and guest
            if denied:
                expected = {"status": 404, "excludes": [price, notice, "product:price:amount"]}
            elif hide_price:
                expected = {"contains": [notice], "excludes": [price, "product:price:amount", '"priceCurrency"']}
            else:
                expected = {"contains": [price], "excludes": [notice]}
            cases.append(Case("product", name, product, "html", {**expected, "private": active}, self.cookies[name]))
            actions = {a: "HIDE" if denied else "PRICE" if hide_price else "ALLOW",
                       b: "HIDE" if hide_price else "ALLOW", c: "CART" if hide_price else "ALLOW", d: "ALLOW"}
            headers = {"Store": self.p["store"], **self.tokens[name]}
            skus = json.dumps(list(actions))
            query = '{products(filter:{sku:{in:' + skus + '}}){items{sku} total_count}}'
            cases.append(Case("products", name, "/graphql?" + urllib.parse.urlencode({"query": query}), "products",
                              {"private": active, "skus": [sku for sku, action in actions.items() if action in ("CART", "ALLOW")]}, headers))
            query = ('{catalogPermissionProducts(skus:' + skus
                     + '){sku action price_visible purchase_allowed description}}')
            cases.append(Case("cards", name, "/graphql", "cards", {"cards": actions}, headers,
                              json.dumps({"query": query}).encode()))
            if not guest:
                cases.append(Case("cart", name, self.api + "/carts/mine", "cart",
                                  {"skus": [d] if denied else [a, d]}, self.tokens[name]))
        for route in ("category", "search"):
            cases.append(Case(route, "guest", self.p[route], "html", {
                "contains": [product, notice if active else hidden],
                "excludes": [hidden if active else notice], "private": active}))
        cases.append(Case("hidden", "guest", hidden, "html", {
            "status": 404 if active else 200, "contains": [] if active else [price],
            "excludes": [price, "product:price:amount"] if active else [], "private": active}))
        return cases

    def verify(self, case):
        status, headers, text = self.request(case)
        try:
            validate(case.kind, status, headers, text, case.expected)
        except ValueError as error:
            raise ValueError(f"{case.route}/{case.persona} HTTP {status} {error}") from None
