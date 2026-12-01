"""Exercise scoped inbox and staff intake against the disposable local workload app."""

import json
import math
import os
import signal
import socket
import subprocess
import sys
import time
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from http.client import HTTPConnection, HTTPException
from pathlib import Path
from threading import Barrier
from uuid import uuid4


def evaluate(port, session, write):
    origin = f"http://127.0.0.1:{port}"
    headers = {
        "Origin": origin, "Accept": "application/json", "Cookie": session["cookie"],
        "X-CSRF-TOKEN": session["csrf"], "Content-Type": "application/json",
    }
    if write:
        headers["Idempotency-Key"] = str(uuid4())
        payload = json.dumps({
            "source": "manual", "language": "en", "branch_id": session["branch"],
            "message": "Synthetic staff feedback for the workload rehearsal.",
        })
    else:
        payload = None
    path = "/api/v1/feedback/staff" if write else "/api/v1/feedback"
    started = time.perf_counter()
    try:
        with closing(HTTPConnection("127.0.0.1", port, timeout=15)) as connection:
            connection.request("POST" if write else "GET", path, body=payload, headers=headers)
            with connection.getresponse() as response:
                if response.status != (201 if write else 200):
                    return response.status, None
                data = json.load(response)
                if write and not data.get("reference"):
                    return "missing_receipt", None
                if not write:
                    rows = data.get("data")
                    if not rows:
                        return "empty_inbox", None
                    if any(item.get("branch_id") != session["branch"] for item in rows):
                        return "branch_mismatch", None
    except (OSError, HTTPException, ValueError):
        return "transport", None
    return "ok", (time.perf_counter() - started) * 1000



def stop(process):
    if process.poll() is None:
        os.killpg(process.pid, signal.SIGTERM)
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            os.killpg(process.pid, signal.SIGKILL)
            process.wait()


def main():
    work = Path(sys.argv[1]).resolve()
    sessions = json.loads((work / "sessions.json").read_text())
    if len(sessions) != 50:
        raise SystemExit("Expected 50 disposable sessions.")
    with closing(socket.socket()) as listener:
        listener.bind(("127.0.0.1", 0))
        port = listener.getsockname()[1]

    env = {
        **os.environ, "PHP_CLI_SERVER_WORKERS": "8",
        "APP_URL": f"http://127.0.0.1:{port}", "SANCTUM_STATEFUL_DOMAINS": f"127.0.0.1:{port}",
    }
    router = Path("vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php").resolve()
    with (work / "http.log").open("w") as log, (work / "queue.log").open("w") as queue_log:
        server = subprocess.Popen(["php", "-d", "opcache.enable_cli=1", "-S", f"127.0.0.1:{port}", str(router)],
                                  cwd="public", env=env, stdout=log, stderr=log, start_new_session=True)
        worker = None
        dispatcher = None
        try:
            for _ in range(60):
                try:
                    with closing(HTTPConnection("127.0.0.1", port, timeout=1)) as connection:
                        connection.request("GET", "/health/live")
                        if connection.getresponse().status == 200:
                            break
                except (OSError, HTTPException):
                    time.sleep(0.1)
            else:
                raise SystemExit("Workload server did not start.")

            preflight = Counter(evaluate(port, session, False)[0] for session in sessions)
            if set(preflight) != {"ok"}:
                raise SystemExit(f"Scoped inbox preflight failed: {dict(preflight)}.")

            worker = subprocess.Popen(["php", "artisan", "queue:work", "database", "--sleep=1", "--tries=1"],
                                      env=env, stdout=queue_log, stderr=queue_log, start_new_session=True)
            dispatcher = subprocess.Popen(
                ["sh", "-c", "while php artisan feedback:queue-analysis; do sleep 1; done; exit 1"],
                env=env, stdout=queue_log, stderr=queue_log, start_new_session=True,
            )
            start = Barrier(len(sessions))

            def workload(number, session):
                start.wait()
                return [(write, *evaluate(port, session, write))
                        for index in range(20) for write in [((index + number) % 4 == 0)]]

            with ThreadPoolExecutor(max_workers=len(sessions)) as clients:
                results = [item for batch in clients.map(workload, range(len(sessions)), sessions) for item in batch]
            if dispatcher.poll() is not None or worker.poll() is not None:
                raise SystemExit("The workload dispatcher or worker stopped unexpectedly.")
        finally:
            stop(server)
            if dispatcher is not None:
                stop(dispatcher)
            if worker is not None:
                stop(worker)

    failures = 0
    for write, route, target in [(False, "scoped_staff_inbox", 750), (True, "staff_feedback_intake", 1000)]:
        statuses = Counter(status for kind, status, _ in results if kind == write)
        durations = sorted(latency for kind, _, latency in results if kind == write and latency is not None)
        failures += sum(count for key, count in statuses.items() if key != "ok")
        p95 = round(durations[math.ceil(len(durations) * 0.95) - 1], 2) if durations else None
        print(json.dumps({
            "route": route, "sessions": len(sessions), "results": dict(statuses), "p95_ms": p95,
            "planning_target_ms": target, "target_met": p95 is not None and p95 <= target and set(statuses) == {"ok"},
        }))
    return int(failures > 0)


if __name__ == "__main__":
    raise SystemExit(main())
