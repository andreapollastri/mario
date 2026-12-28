"""Tests for scripts/mario-domains: moving the database and the panel to another domain, and the
certificate that MariaDB shows.

Each test builds a server of its own in a sandbox (MARIO_DOMAINS_SANDBOX stands in for /). What the
script runs — caddy, systemctl, curl, getent, sudo, php, mariadb, sleep — are stand-ins first in PATH:
they write down how they were called, and curl answers for a domain only when Caddy was reloaded with
it and a "certificate" was issued for it. Needs bash, jq and openssl.

Run from the repo root: python3 -m unittest discover -s scripts/tests
"""
from __future__ import annotations

import hashlib
import json
import os
import shutil
import stat
import subprocess
import tempfile
import textwrap
import unittest
from pathlib import Path

SCRIPT = Path(__file__).resolve().parents[1] / "mario-domains"

STUBS = {
    "caddy": """
        echo "caddy $*" >> "$STUBS/calls.log"
        if [ -e "$STUBS/caddy.invalid" ]; then echo "Error: adapting config using caddyfile: boom" >&2; exit 1; fi
        echo "Valid configuration"
    """,
    # reload caddy: from now on Caddy answers on the addresses of its file.
    "systemctl": """
        export LC_ALL=C
        echo "systemctl $*" >> "$STUBS/calls.log"
        case "$1 ${2:-}" in
            "is-active --quiet") [ ! -e "$STUBS/caddy.down" ] ;;
            "reload caddy")
                grep -hE '^[A-Za-z0-9.-]+(, *[A-Za-z0-9.-]+)* *\\{' "$MARIO_DOMAINS_SANDBOX/etc/caddy/mario.caddy" | tr -d '{ ' > "$STUBS/served"
                paste -sd'|' "$STUBS/served" >> "$STUBS/reloads.log" ;;
            "list-units "*) echo "php8.5-fpm.service loaded active running The PHP 8.5 FastCGI Process Manager" ;;
        esac
    """,
    # certs/<domain> holds how many more times it is asked for before the certificate is there.
    "curl": """
        url=""; for a in "$@"; do case "$a" in https://*) url=$a ;; esac; done
        rest=${url#https://}; domain=${rest%%/*}; path=/${rest#*/}; [ "$rest" != "$domain" ] || path=/
        if ! tr ',' '\\n' < "$STUBS/served" 2>/dev/null | grep -qxF "$domain" || [ ! -e "$STUBS/certs/$domain" ]; then printf 000; exit 35; fi
        left=$(cat "$STUBS/certs/$domain"); left=${left:-0}
        if [ "$left" -gt 0 ]; then echo $((left - 1)) > "$STUBS/certs/$domain"; printf 000; exit 35; fi
        if [ "$path" = /up ] && [ -e "$STUBS/up.status" ]; then cat "$STUBS/up.status"; else printf 200; fi
    """,
    "getent": "exit 2",
    "sudo": """
        echo "sudo $*" >> "$STUBS/calls.log"
        [ "$1" = -u ] && shift 2
        exec "$@"
    """,
    "php": """
        echo "php $*" >> "$STUBS/calls.log"
        case "$2" in config:cache) [ ! -e "$STUBS/artisan.fails" ] || { echo "config:cache failed" >&2; exit 1; } ;; esac
    """,
    "mariadb": 'echo "mariadb $*" >> "$STUBS/calls.log"',
    "systemd-run": 'echo "systemd-run $*" >> "$STUBS/calls.log"',
    # The waits between two tries are skipped; the short pause that lets the log settle is not.
    "sleep": """
        case "$1" in 0.*) exec /bin/sleep "$1" ;; esac
        exit 0
    """,
}


@unittest.skipUnless(shutil.which("jq") and shutil.which("openssl"), "jq and openssl are needed")
class DomainsTest(unittest.TestCase):
    def setUp(self) -> None:
        self.tmp = Path(tempfile.mkdtemp(prefix="mario-domains-test-")).resolve()
        self.addCleanup(shutil.rmtree, self.tmp, ignore_errors=True)
        self.root = self.tmp / "root"
        self.repo = self.tmp / "repo"
        self.stubs = self.tmp / "stubs"
        self.sites = self.root / "etc/caddy/mario.caddy"
        self.env = self.repo / "panel/.env"
        self.tls = self.root / "etc/mysql/mario"
        for folder in (self.sites.parent, self.root / "etc/mario", self.repo / "panel/vendor", self.repo / "panel/bootstrap/cache", self.stubs / "bin", self.stubs / "certs"):
            folder.mkdir(parents=True)
        (self.root / "etc/mario/repo.path").write_text(f"{self.repo}\n")
        (self.repo / "panel/bootstrap/cache/config.php").write_text("<?php return [];\n")
        (self.repo / "panel/artisan").write_text("#!/usr/bin/env php\n")
        self.env.write_text('APP_NAME="Mario Panel"\nAPP_URL=https://panel.example.com\nMARIO_DB_PASSWORD=secret\nMARIO_DB_PUBLIC_HOST=db.example.com\n')
        for name, body in STUBS.items():
            stub = self.stubs / "bin" / name
            stub.write_text("#!/usr/bin/env bash\n" + textwrap.dedent(body).strip() + "\n")
            stub.chmod(0o755)
        self.issue("db.example.com")
        self.issue("panel.example.com")
        done = self.run_domains("write")
        self.assertEqual(done.returncode, 0, done.stdout + done.stderr)

    # --- helpers

    def issue(self, domain: str, after: int = 0, days: int = 90) -> None:
        """A certificate for the domain, after it was asked for AFTER times."""
        (self.stubs / "certs" / domain).write_text(f"{after}\n")
        folder = self.root / "var/lib/caddy/.local/share/caddy/certificates/acme-v02.api.letsencrypt.org-directory" / domain
        folder.mkdir(parents=True, exist_ok=True)
        subprocess.run(
            ["openssl", "req", "-x509", "-newkey", "ec", "-pkeyopt", "ec_paramgen_curve:prime256v1", "-nodes", "-days", str(days), "-subj", f"/CN={domain}",
             "-addext", f"subjectAltName=DNS:{domain}", "-keyout", str(folder / f"{domain}.key"), "-out", str(folder / f"{domain}.crt")],
            check=True, capture_output=True,
        )

    def run_domains(self, *args: str, stdin: str = "") -> subprocess.CompletedProcess[str]:
        env = {**os.environ, "PATH": f"{self.stubs / 'bin'}{os.pathsep}{os.environ['PATH']}", "STUBS": str(self.stubs), "HOME": str(self.tmp),
               "MARIO_DOMAINS_SANDBOX": str(self.root), "MARIO_DOMAINS_WAIT": "5"}
        env.pop("MARIO_REPO_ROOT", None)
        return subprocess.run(["bash", str(SCRIPT), *args], env=env, capture_output=True, text=True, input=stdin)

    def state(self) -> dict:
        return json.loads((self.root / "var/lib/mario-domains/state.json").read_text())

    def calls(self) -> str:
        return (self.stubs / "calls.log").read_text()

    def reloads(self) -> list[str]:
        return (self.stubs / "reloads.log").read_text().splitlines()

    def certificate(self) -> str:
        return subprocess.run(["openssl", "x509", "-in", str(self.tls / "cert.pem"), "-noout", "-subject"], capture_output=True, text=True).stdout

    # --- the file of Caddy

    def test_the_file_is_the_one_of_mario_until_somebody_changes_it(self) -> None:
        first, rest = self.sites.read_text().split("\n", 1)
        self.assertEqual(first, "# Mario " + hashlib.sha256(rest.encode()).hexdigest())
        self.assertIn("\ndb.example.com {", rest)
        self.assertIn("\npanel.example.com {", rest)
        self.assertNotIn("tls internal", rest)

        status = json.loads(self.run_domains("status").stdout)
        self.assertEqual(status["database"], {"domain": "db.example.com", "managed": True, "reason": ""})
        self.assertEqual(status["panel"], {"domain": "panel.example.com", "managed": True, "reason": ""})

        changed = self.sites.read_text() + "\nother.example.com {\n}\n"
        self.sites.write_text(changed)
        self.assertEqual(json.loads(self.run_domains("status").stdout)["panel"]["reason"], "custom")
        refused = self.run_domains("set", "--panel", "new.example.com")
        self.assertEqual(refused.returncode, 2)
        self.assertIn("was changed by hand", refused.stderr)
        # The install steps leave it as it is, too.
        self.assertEqual(self.run_domains("write").returncode, 0)
        self.assertEqual(self.sites.read_text(), changed)

    def test_a_private_server_signs_its_own_certificates(self) -> None:
        (self.root / "etc/mario/server.env").write_text("CADDY_TLS=internal\n")
        self.run_domains("write")
        self.assertEqual(self.sites.read_text().count("tls internal"), 2)

    # --- a change

    def test_the_database_moves_and_mariadb_gets_the_certificate(self) -> None:
        self.issue("db.example.org", after=2)
        done = self.run_domains("set", "--database", "https://DB.example.org/")
        self.assertEqual(done.returncode, 0, done.stdout + done.stderr)

        # Both answer while the certificate is on its way.
        self.assertEqual(self.reloads()[1:], ["db.example.org,db.example.com|panel.example.com", "db.example.org|panel.example.com"])
        self.assertIn("MARIO_DB_PUBLIC_HOST=db.example.org\n", self.env.read_text())
        self.assertIn("APP_URL=https://panel.example.com\n", self.env.read_text())
        self.assertIn("db.example.org", self.certificate())
        self.assertIn("FLUSH SSL", self.calls())
        self.assertIn("artisan config:cache", self.calls())
        self.assertNotIn("passkeys", self.calls())
        self.assertNotIn("secret", self.calls())
        state = self.state()
        self.assertEqual(state["status"], "ok")
        self.assertEqual(state["change"], {"database": {"from": "db.example.com", "to": "db.example.org"}})
        self.assertEqual(state["certificate"]["names"], ["db.example.org"])
        self.assertTrue(state["certificate"]["public"])

    def test_both_on_the_same_domain(self) -> None:
        self.issue("mario.example.org")
        done = self.run_domains("set", "--database", "mario.example.org", "--panel", "mario.example.org")
        self.assertEqual(done.returncode, 0, done.stdout + done.stderr)
        self.assertEqual(self.reloads()[1:], ["db.example.com|mario.example.org,panel.example.com", "mario.example.org"])
        self.assertIn("APP_URL=https://mario.example.org\n", self.env.read_text())
        self.assertIn("passkeys:forget", self.calls())

    def test_without_a_certificate_everything_stays_as_it_was(self) -> None:
        before = (self.sites.read_text(), self.env.read_text())
        done = self.run_domains("set", "--panel", "nowhere.example.org")
        self.assertEqual(done.returncode, 1)
        self.assertEqual((self.sites.read_text(), self.env.read_text()), before)
        self.assertEqual(self.reloads()[-1], "db.example.com|panel.example.com")
        self.assertEqual(self.state()["status"], "failed")
        self.assertNotIn("passkeys", self.calls())

    def test_a_panel_that_does_not_answer_goes_back(self) -> None:
        self.issue("new.example.org")
        (self.stubs / "up.status").write_text("500")
        before = (self.sites.read_text(), self.env.read_text())
        done = self.run_domains("set", "--panel", "new.example.org")
        self.assertEqual(done.returncode, 1)
        self.assertEqual((self.sites.read_text(), self.env.read_text()), before)
        self.assertIn("does not answer on new.example.org", self.state()["message"])

    def test_what_cannot_be_a_domain_touches_nothing(self) -> None:
        for name in ("nope", "exa_mple.com", "203.0.113.9", "a..example.com"):
            with self.subTest(name):
                self.assertEqual(self.run_domains("set", "--database", name).returncode, 2)
        self.assertEqual(len(self.reloads()), 1)

    # --- from the panel

    def test_the_panel_writes_the_domains_on_standard_input(self) -> None:
        done = self.run_domains("start", stdin='{"database": "db.example.org", "panel": ""}')
        self.assertEqual(done.returncode, 0, done.stderr)
        self.assertRegex(self.calls(), r"systemd-run .* domains set --database db\.example\.org\n")
        self.assertEqual(self.state()["status"], "running")
        bad = self.run_domains("start", stdin='{"database": "x; rm -rf /"}')
        self.assertEqual(bad.returncode, 2)

    # --- the certificate

    def test_a_renewed_certificate_reaches_mariadb_once(self) -> None:
        self.assertEqual(self.run_domains("certificate").returncode, 0)
        self.assertEqual(self.calls().count("FLUSH SSL"), 1)
        self.assertEqual(stat.S_IMODE((self.tls / "key.pem").stat().st_mode) & 0o007, 0)
        self.run_domains("certificate")
        self.assertEqual(self.calls().count("FLUSH SSL"), 1)

        before = (self.tls / "cert.pem").read_text()
        self.issue("db.example.com", days=60)
        self.run_domains("certificate")
        self.assertNotEqual((self.tls / "cert.pem").read_text(), before)
        self.assertEqual(self.calls().count("FLUSH SSL"), 2)


if __name__ == "__main__":
    unittest.main()
