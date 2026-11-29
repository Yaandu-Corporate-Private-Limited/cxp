import json
from collections import Counter
from pathlib import Path

from app.rules import classify
from app.schema import ClassificationInput, Target

DATA = Path(__file__).parent / "tests" / "evaluation.json"
TOPICS = [
    ("billing", "Billing", "Billing"),
    ("insurance", "Insurance", "Insurance processing"),
    ("registration", "Registration", "Registration"),
    ("waiting", "Outpatient department", "Outpatient waiting time"),
    ("communication", "Outpatient department", "Doctor communication"),
    ("cleanliness", "Housekeeping", "Housekeeping"),
    ("staff", "Hospital administration", "Staff behaviour"),
    ("safety", "Medical quality and safety", "Patient safety concerns"),
]
TARGETS = [
    Target(department_id=index, department=department, category_id=index + 100, category=category)
    for index, (_topic, department, category) in enumerate(TOPICS, 1)
]
EXPECTED_ROUTES = {topic: target for (topic, *_), target in zip(TOPICS, TARGETS)}


def evaluate() -> dict:
    scores = Counter()
    groups = {language: Counter() for language in ("en", "ta", "mixed")}
    misses = []
    for row in json.loads(DATA.read_text(encoding="utf-8")):
        hint = "ta" if row["language"] in ("ta", "mixed") else "en"
        result = classify(ClassificationInput(text=row["text"], language_hint=hint, sensitive_redacted=False, targets=TARGETS))
        aspects = {(item.topic, item.sentiment) for item in result.aspects}
        expected = {tuple(item) for item in row["aspects"]}
        critical = "critical_safety" in result.flags
        counts = {
            "records": 1,
            "sentiment_correct": int(result.sentiment == row["sentiment"]),
            "language_correct": int(result.language == row["language"]),
            "aspect_matches": len(expected & aspects),
            "aspect_expected": len(expected),
            "aspect_predicted": len(aspects),
            "critical_expected": int(row["critical"]),
            "critical_detected": int(critical and row["critical"]),
            "noncritical_expected": int(not row["critical"]),
            "critical_false_alarms": int(critical and not row["critical"]),
        }
        scores.update(counts)
        groups[row["language"]].update(counts)
        if expected != aspects or critical != row["critical"] or result.sentiment != row["sentiment"]:
            misses.append(row["id"])
        for item in result.aspects:
            if (item.topic, item.sentiment) in expected:
                target = EXPECTED_ROUTES[item.topic]
                scores["routes_measured"] += 1
                scores["department_correct"] += int(item.department_id == target.department_id)
                scores["category_correct"] += int(item.category_id == target.category_id)
    return {"total": dict(scores), "by_language": groups, "mismatched_records": misses}


if __name__ == "__main__":
    print(json.dumps(evaluate(), indent=2, ensure_ascii=False))
