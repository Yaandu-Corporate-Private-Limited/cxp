#!/usr/bin/env python3
import argparse
import json
import math
import statistics
import time
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from http.client import HTTPConnection, HTTPException


def check(port):
    started = time.perf_counter()
    try:
        with closing(HTTPConnection("127.0.0.1", port, timeout=5)) as connection:
            connection.request("GET", "/health/ready")
            with connection.getresponse() as response:
                if response.status != 200 or json.load(response) != {"status": "ok"}:
                    return None
    except (HTTPException, OSError, ValueError):
        return None
    return (time.perf_counter() - started) * 1000


def main():
    parser = argparse.ArgumentParser(description="Measure the local Compose readiness endpoint.")
    parser.add_argument("--port", type=int, default=8080)
    parser.add_argument("--requests", type=int, default=200)
    parser.add_argument("--concurrency", type=int, default=8)
    args = parser.parse_args()
    if not 1 <= args.port <= 65535 or not 1 <= args.concurrency <= min(args.requests, 32) or args.requests > 10000:
        parser.error("Use a valid port, at most 10,000 requests, and concurrency from 1 to 32.")

    with ThreadPoolExecutor(max_workers=args.concurrency) as workers:
        results = list(workers.map(lambda _: check(args.port), range(args.requests)))
    durations = sorted(result for result in results if result is not None)
    report = {
        "requests": args.requests,
        "concurrency": args.concurrency,
        "passed": len(durations),
        "failed": args.requests - len(durations),
    }
    if durations:
        report.update(
            p50_ms=round(statistics.median(durations), 1),
            p95_ms=round(durations[math.ceil(len(durations) * 0.95) - 1], 1),
        )
    print(json.dumps(report))
    return int(report["failed"] > 0)


if __name__ == "__main__":
    raise SystemExit(main())
