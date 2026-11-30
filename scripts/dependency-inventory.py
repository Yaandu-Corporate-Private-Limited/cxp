#!/usr/bin/env python3
import json
import tomllib
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]


def read_json(name):
    return json.loads((ROOT / name).read_text(encoding="utf-8"))


def entries(packages):
    return [
        {"name": name, "version": version}
        for name, version in sorted(set(packages))
    ]


def main():
    composer = read_json("composer.lock")
    npm = read_json("package-lock.json")
    with (ROOT / "services/feedback-ai/uv.lock").open("rb") as lock:
        python = tomllib.load(lock)
    inventory = {
        "composer_runtime": entries((item["name"], item["version"]) for item in composer["packages"]),
        "composer_development": entries((item["name"], item["version"]) for item in composer["packages-dev"]),
        "npm": entries(
            (item.get("name", path.rsplit("node_modules/", 1)[-1]), item["version"])
            for path, item in npm["packages"].items()
            if path and "version" in item and not item.get("link")
        ),
        "python": entries(
            (item["name"], item["version"])
            for item in python["package"]
            if not any(key in item["source"] for key in ("editable", "virtual"))
        ),
    }
    print(json.dumps(inventory, indent=2))


if __name__ == "__main__":
    main()
