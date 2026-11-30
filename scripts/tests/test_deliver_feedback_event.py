import hashlib
import hmac
import json
import subprocess
import sys
import tempfile
import threading
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path


SCRIPT = Path(__file__).resolve().parents[1] / "deliver-feedback-event.py"
KEY = b"synthetic-webhook-test-key-32-bytes"
EVENT = "ee954d60-fb99-421b-8e56-d8c8367a786e"
BODY = b'{\n  "language": "en", "message": "Synthetic retry record"\n}\n'
PATH = "/api/v1/integrations/feedback/01ARZ3NDEKTSV4RRFFQ69G5FAV/events"


class FeedbackDeliveryTest(unittest.TestCase):
    def run_delivery(self, statuses):
        received = []
        replies = iter(statuses)

        class Handler(BaseHTTPRequestHandler):
            def do_POST(self):
                received.append((self.path, self.headers, self.rfile.read(int(self.headers["Content-Length"]))))
                self.send_response(next(replies, 400))
                self.send_header("Retry-After", "0")
                self.send_header("Location", "/unexpected-redirect")
                self.end_headers()

            def log_message(self, *_):
                pass

        with ThreadingHTTPServer(("127.0.0.1", 0), Handler) as server, tempfile.TemporaryDirectory() as directory:
            work = Path(directory)
            secret, payload = work / "secret", work / "payload.json"
            secret.write_bytes(KEY + b"\n")
            payload.write_bytes(BODY)
            thread = threading.Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                result = subprocess.run([
                    sys.executable, str(SCRIPT), "--url", f"http://127.0.0.1:{server.server_port}{PATH}",
                    "--secret-file", str(secret), "--event-id", EVENT, "--payload", str(payload),
                ], capture_output=True, check=False, timeout=15)
            finally:
                server.shutdown()
                thread.join()

        self.assertNotIn(KEY, result.stdout + result.stderr)
        self.assertNotIn(b"Synthetic retry record", result.stdout + result.stderr)
        for path, headers, body in received:
            self.assertEqual(PATH, path)
            self.assertEqual(EVENT, headers["X-Yaandu-Event"])
            self.assertEqual(BODY, body)
            signed = "\n".join([headers["X-Yaandu-Timestamp"], EVENT]).encode("ascii") + b"\n" + body
            self.assertEqual("sha256=" + hmac.new(KEY, signed, hashlib.sha256).hexdigest(), headers["X-Yaandu-Signature"])
        return result.returncode, json.loads(result.stdout), len(received)

    def test_retries_preserve_signed_bytes_and_event_id(self):
        code, result, received = self.run_delivery([503, 429, 200])
        self.assertEqual((0, 3), (code, received))
        self.assertEqual({"outcome": "duplicate", "status": 200, "attempts": 3}, result)

    def test_conflicts_and_redirects_are_terminal(self):
        for status in (409, 307):
            with self.subTest(status=status):
                code, result, received = self.run_delivery([status, 201])
                self.assertEqual((1, 1), (code, received))
                self.assertEqual({"outcome": "rejected", "status": status, "attempts": 1}, result)

    def test_transient_budget_returns_retry_later(self):
        code, result, received = self.run_delivery([503, 503, 503])
        self.assertEqual((75, 3), (code, received))
        self.assertEqual("retry_later", result["outcome"])
