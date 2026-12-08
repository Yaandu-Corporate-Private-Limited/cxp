import json
import os
import re
from pathlib import Path

from .schema import Analysis, Aspect, ClassificationInput, Target

RULES_FILE = Path(__file__).resolve().parents[3] / "resources" / "ai" / "rules.json"


def load_rules(profile: str) -> dict:
    document = json.loads(RULES_FILE.read_text(encoding="utf-8"))
    shared = document["shared"]
    selected = document["profiles"][profile]
    return {
        **shared,
        **selected,
        "critical": [*shared["critical"], *selected["critical"]],
        "topics": {**shared["topics"], **selected["topics"]},
    }


RULES = load_rules(os.getenv("AI_RULE_PROFILE", "healthcare"))
TOPICS = RULES["topics"]
CRITICAL_PATTERNS = [re.compile(pattern) for pattern in RULES["critical_patterns"]]


def contains(text: str, terms: list[str]) -> bool:
    return any(term in text for term in terms)


def is_critical(text: str) -> bool:
    return contains(text, RULES["critical"]) or any(pattern.search(text) for pattern in CRITICAL_PATTERNS)


def guards(body: ClassificationInput) -> list[str]:
    text = body.text.lower()
    flags = ["sensitive_redacted"] if body.sensitive_redacted else []
    if is_critical(text):
        flags.append("critical_safety")
    if contains(text, RULES["instructions"]):
        flags.append("untrusted_instructions")
    return flags


def language(body: ClassificationInput) -> str:
    text = re.sub(r"\[(?:EMAIL|PHONE|IDENTIFIER)\]", "", body.text)
    tamil = re.search(r"[\u0B80-\u0BFF]", text)
    latin = re.search(r"[a-zA-Z]{2,}", text)
    if tamil:
        return "mixed" if latin else "ta"
    return "en" if latin else body.language_hint


def route(topic: str, targets: list[Target]) -> tuple[int | None, int | None]:
    for term in TOPICS.get(topic, {}).get("routing", []):
        for field in ("category", "department"):
            matches = [target for target in targets if getattr(target, field) and term in getattr(target, field).lower()]
            if len(matches) == 1:
                target = matches[0]
                return target.department_id, target.category_id if field == "category" else None
            departments = {target.department_id for target in matches}
            if field == "department" and len(departments) == 1:
                return next(iter(departments)), None
    return None, None


def sentiment(clause: str) -> str:
    positive = contains(clause, RULES["positive"])
    negative = contains(clause, RULES["negative"])
    negated = contains(clause, RULES["negation"])
    if positive and negative:
        return "mixed"
    if positive:
        return "negative" if negated else "positive"
    if negative:
        return "neutral" if negated else "negative"
    return "neutral"


def overall(aspects: list[Aspect]) -> str:
    values = {item.sentiment for item in aspects}
    if "mixed" in values or {"positive", "negative"} <= values:
        return "mixed"
    if "negative" in values:
        return "negative"
    if "positive" in values:
        return "positive"
    return "neutral" if aspects else "unclassified"


def classify(body: ClassificationInput, fallback: bool = False) -> Analysis:
    flags = guards(body)
    critical = "critical_safety" in flags
    aspects = []
    if "untrusted_instructions" not in flags:
        document = body.text.lower()
        clauses = re.split(r"[.!?;\n]+|,|\b(?:but|however|and)\b|ஆனால்|மற்றும்", document)
        for clause in filter(str.strip, clauses):
            topics = ["safety"] if is_critical(clause) else [
                topic for topic, terms in TOPICS.items() if contains(clause, terms["keywords"])
            ]
            for topic, rule in TOPICS.items():
                if (rule.get("context_replaces") in topics
                        and contains(document, rule["keywords"])
                        and not contains(document, rule.get("context_exceptions", []))):
                    topics.append(topic)
            replaced = {name for topic in topics for name in TOPICS[topic].get("replaces", [])}
            topics = list(dict.fromkeys(topic for topic in topics if topic not in replaced))
            clause_sentiment = sentiment(clause)
            if not topics and clause_sentiment == "neutral":
                continue
            for topic in topics or ["general"]:
                department, category = route(topic, body.targets)
                aspect = Aspect(topic=topic, sentiment=clause_sentiment, department_id=department, category_id=category)
                if aspect not in aspects:
                    aspects.append(aspect)
    polarised = {aspect.topic for aspect in aspects if aspect.sentiment != "neutral"}
    aspects = [aspect for aspect in aspects if aspect.sentiment != "neutral" or aspect.topic not in polarised][:8]
    if not aspects and body.text.strip() and "untrusted_instructions" not in flags:
        aspects.append(Aspect(topic="general", sentiment="neutral", department_id=None, category_id=None))
    if critical:
        department, category = route("safety", body.targets)
        safety = Aspect(topic="safety", sentiment="negative", department_id=department, category_id=category)
        aspects = [safety, *[aspect for aspect in aspects if aspect.topic != "safety"]][:8]

    confidence = 0.0 if not aspects else 0.78 if all(a.topic != "general" and a.department_id for a in aspects) else 0.52
    negative_topics = {aspect.topic for aspect in aspects if aspect.topic != "general" and aspect.sentiment in {"negative", "mixed"}}
    priority = "urgent" if critical else "high" if len(negative_topics) >= 3 else "normal"
    return Analysis(
        **{
            "schema_version": "1",
            "provider": "rules_fallback" if fallback else "rules",
            "provider_version": RULES["version"],
            "sentiment": overall(aspects),
            "language": language(body),
            "confidence": confidence,
            "priority": priority,
            "aspects": aspects,
            "flags": flags,
            "requires_review": True,
        }
    )
