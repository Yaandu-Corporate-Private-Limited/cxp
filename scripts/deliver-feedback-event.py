#!/usr/bin/env python3
import argparse
import hashlib
import hmac
import http.client
import json
import re
import time
import uuid
from email.utils import parsedate_to_datetime
from pathlib import Path
from urllib.parse import urlsplit


RETRIABLE = {408, 429, 500, 502, 503, 504}
WEBHOOK_PATH = re.compile(r"/api/v1/integrations/feedback(?:/[0-9A-HJKMNP-TV-Z]{26})?/events")


def endpoint(value):
    url = urlsplit(value)
    loopback = url.hostname in {"localhost", "127.0.0.1", "::1"}
    if (
        not url.hostname or url.username is not None or url.password is not None or url.query or url.fragment
        or (url.scheme != "https" and not (url.scheme == "http" and loopback))
        or not WEBHOOK_PATH.fullmatch(url.path)
    ):
        raise ValueError("Use the configured HTTPS feedback webhook or a loopback HTTP URL.")
    _ = url.port
    return url


def read(file, limit):
    with file.open("rb") as stream:
        value = stream.read(limit + 1)
    if not value or len(value) > limit:
        raise ValueError(f"Input files must be nonempty and no larger than {limit} bytes.")
    return value


def request(url, key, event, body):
    timestamp = str(int(time.time()))
    signed = timestamp.encode("ascii") + b"\n" + event.encode("ascii") + b"\n" + body
    signature = hmac.new(key, signed, hashlib.sha256).hexdigest()
    connection_type = http.client.HTTPSConnection if url.scheme == "https" else http.client.HTTPConnection
    connection = connection_type(url.hostname, port=url.port, timeout=10)
    try:
        connection.request("POST", url.path, body=body, headers={
            "Content-Type": "application/json",
            "Accept": "application/json",
            "X-Yaandu-Timestamp": timestamp,
            "X-Yaandu-Event": event,
            "X-Yaandu-Signature": "sha256=" + signature,
        })
        response = connection.getresponse()
        return response.status, response.getheader("Retry-After")
    finally:
        connection.close()


def retry_delay(retry_after, attempt):
    if retry_after is None:
        return 2 ** (attempt - 1)
    if retry_after.isascii() and retry_after.isdecimal():
        if len(retry_after) > 3:
            return None
        delay = int(retry_after)
    else:
        try:
            date = parsedate_to_datetime(retry_after)
            if date.tzinfo is None:
                return None
            delay = max(0, date.timestamp() - time.time())
        except (ValueError, TypeError, OverflowError):
            return None
    return delay if delay <= 60 else None


def deliver(url, key, event, body, attempts):
    status = None
    for attempt in range(1, attempts + 1):
        try:
            status, retry_after = request(url, key, event, body)
        except (OSError, http.client.HTTPException):
            status, retry_after = None, None

        if status in {200, 201}:
            return {"outcome": "accepted" if status == 201 else "duplicate", "status": status, "attempts": attempt}
        if status is not None and status not in RETRIABLE:
            return {"outcome": "rejected", "status": status, "attempts": attempt}
        delay = retry_delay(retry_after, attempt)
        if attempt == attempts or delay is None:
            return {"outcome": "retry_later", "status": status, "attempts": attempt}
        time.sleep(delay)
    raise AssertionError("A delivery requires at least one attempt.")


def main():
    parser = argparse.ArgumentParser(description="Send or retry one signed Yaandu feedback event.")
    parser.add_argument("--url", required=True)
    parser.add_argument("--secret-file", required=True, type=Path)
    parser.add_argument("--event-id", required=True, type=uuid.UUID)
    parser.add_argument("--payload", required=True, type=Path)
    parser.add_argument("--attempts", type=int, choices=range(1, 6), default=3)
    args = parser.parse_args()

    try:
        url = endpoint(args.url)
        key = read(args.secret_file, 512).rstrip(b"\r\n")
        if len(key) < 32:
            raise ValueError("A webhook signing secret must contain at least 32 bytes.")
        body = read(args.payload, 32768)
        if not isinstance(json.loads(body), dict):
            raise ValueError("The payload must contain one JSON object.")
    except (OSError, UnicodeError, json.JSONDecodeError):
        parser.error("Could not read the local signing secret or JSON payload.")
    except ValueError as error:
        parser.error(str(error))

    outcome = deliver(url, key, str(args.event_id), body, args.attempts)
    print(json.dumps(outcome))
    return {"accepted": 0, "duplicate": 0, "rejected": 1, "retry_later": 75}[outcome["outcome"]]


if __name__ == "__main__":
    raise SystemExit(main())
