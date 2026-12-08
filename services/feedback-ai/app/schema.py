from typing import Annotated, Literal

from pydantic import BaseModel, ConfigDict, Field, StringConstraints

Sentiment = Literal["positive", "negative", "neutral", "mixed", "unclassified"]
Topic = Literal["safety", "billing", "insurance", "registration", "waiting", "communication", "cleanliness", "staff", "admission", "nursing", "general"]
Priority = Literal["normal", "high", "urgent"]
Language = Literal["en", "ta", "mixed"]
Flag = Literal["sensitive_redacted", "critical_safety", "untrusted_instructions"]
PositiveId = Annotated[int, Field(gt=0)]
Label = Annotated[str, StringConstraints(min_length=1, max_length=120)]


class StrictModel(BaseModel):
    model_config = ConfigDict(extra="forbid", strict=True)


class Target(StrictModel):
    department_id: PositiveId
    department: Label
    category_id: PositiveId | None
    category: Label | None


class ClassificationInput(StrictModel):
    text: Annotated[str, StringConstraints(min_length=1, max_length=4000)]
    language_hint: Literal["en", "ta"]
    sensitive_redacted: bool
    targets: list[Target] = Field(max_length=150)


class Aspect(StrictModel):
    topic: Topic
    sentiment: Sentiment
    department_id: PositiveId | None
    category_id: PositiveId | None


class Recommendation(StrictModel):
    sentiment: Sentiment
    language: Language
    confidence: float = Field(ge=0, le=1, allow_inf_nan=False)
    priority: Priority
    aspects: list[Aspect] = Field(max_length=8)


class Analysis(Recommendation):
    schema_version: Literal["1"]
    provider: Literal["rules", "ollama", "rules_fallback"]
    provider_version: Annotated[str, StringConstraints(min_length=1, max_length=100)]
    requires_review: bool
    flags: list[Flag] = Field(max_length=3)


class WritingInput(StrictModel):
    task: Literal["translate", "draft"]
    locale: Literal["en", "ta"]
    text: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=4000)]


class WritingOutput(StrictModel):
    text: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=4000)]
