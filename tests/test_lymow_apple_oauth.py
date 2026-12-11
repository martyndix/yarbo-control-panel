#!/usr/bin/env python3
"""Lymow Apple / Google Cognito Hosted UI helpers."""

from __future__ import annotations

import importlib.util
import sys
from pathlib import Path
from urllib.parse import parse_qs, urlparse

ROOT = Path(__file__).resolve().parents[1]


def fail(message: str) -> None:
    raise SystemExit(message)


def load_bridge():
    path = ROOT / "scripts" / "lymow_bridge.py"
    spec = importlib.util.spec_from_file_location("lymow_bridge_oauth", path)
    if spec is None or spec.loader is None:
        fail("cannot load lymow_bridge.py")
    mod = importlib.util.module_from_spec(spec)
    sys.modules["lymow_bridge_oauth"] = mod
    spec.loader.exec_module(mod)
    return mod


def main() -> None:
    bridge = load_bridge()
    url = bridge.oauth_authorize_url("eu-west-1", identity_provider="SignInWithApple")
    parsed = urlparse(url)
    if parsed.netloc != "eu-auth.lymow.com":
        fail(f"EU hosted UI domain wrong: {parsed.netloc}")
    if parsed.path != "/oauth2/authorize":
        fail(f"Apple deep-link path wrong: {parsed.path}")
    qs = parse_qs(parsed.query)
    if qs.get("identity_provider") != ["SignInWithApple"]:
        fail(f"missing SignInWithApple: {qs}")
    if qs.get("redirect_uri") != ["myapp://callback/"]:
        fail(f"redirect_uri wrong: {qs.get('redirect_uri')}")
    if qs.get("client_id") != ["3h1sqv3hishjiofbv8giskjgb0"]:
        fail(f"EU client_id wrong: {qs.get('client_id')}")

    hosted = bridge.oauth_authorize_url("us-east-2", identity_provider=None)
    if "us-auth.lymow.com/login?" not in hosted:
        fail(f"US hosted login URL wrong: {hosted}")

    code = bridge.extract_oauth_code("myapp://callback/?code=abc123&state=x")
    if code != "abc123":
        fail(f"extract from URL failed: {code}")
    if bridge.extract_oauth_code("plain-code") != "plain-code":
        fail("bare code extract failed")

    try:
        bridge.oauth_authorize_url("auto")
        fail("auto region should raise")
    except RuntimeError:
        pass

    php = (ROOT / "src" / "YarboLymow.php").read_text(encoding="utf-8")
    if "function loginOauth" not in php or "function oauthAuthorizeUrl" not in php:
        fail("PHP OAuth methods missing")
    api = (ROOT / "public" / "api" / "lymow.php").read_text(encoding="utf-8")
    if "oauth_url" not in api or "oauth_login" not in api:
        fail("API OAuth actions missing")
    html = (ROOT / "public" / "index.php").read_text(encoding="utf-8")
    if "settings-lymow-apple" not in html or "settings-lymow-oauth-code" not in html:
        fail("Settings Apple UI missing")
    if "settings-lymow-apple-details" not in html:
        fail("Apple sign-in must be optional/collapsed")
    if "Sign in / Test Lymow" not in html:
        fail("password Sign in / Test Lymow button must stay primary")
    js = (ROOT / "public" / "assets" / "app.js").read_text(encoding="utf-8")
    if "oauth_login" not in js or "SignInWithApple" not in js:
        fail("JS Apple flow missing")
    change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")
    if "## [5.0.232]" not in change:
        fail("changelog 5.0.232 missing")
    if "## [5.0.233]" not in change:
        fail("changelog 5.0.233 missing")
    print("ok")


if __name__ == "__main__":
    main()
