# AI evaluation plan

Sprint 4 will create an independently labelled synthetic English, Tamil and code-mixed dataset with multiple same-text aspects, negation, mixed sentiment, critical safety, PII-like canaries and malicious instructions. Hold out examples by scenario family. Two reviewers label sentiment, aspect spans, department, category, criticality and allowed sensitivity handling, then adjudicate disagreements.

Measure sentiment accuracy and per-class F1, aspect precision/recall/F1, eligible department and category routing accuracy, critical recall and false positives, and post-review correction rate. Report each language, model revision, prompt and policy version, counts and confidence thresholds. Compare rules and local provider on the same held-out set and test malformed output, outages and invalid taxonomy IDs. Agree numeric release thresholds and minimum subgroup sizes with clinical safety and product owners before UAT. No evaluation claims or datasets are delivered in Sprint 0.

## Sprint 4 synthetic baseline

Run the Python unit tests and evaluator from services/feedback-ai with the locked environment.

```sh
uv sync --locked
uv run python -m unittest discover -s tests
uv run python evaluate.py
```

The clinician-facing release thresholds and pilot corpus are future gates. This run used 18 synthetic examples selected for the first deterministic baseline, including English, Tamil and mixed language, positive and negative aspects, safety paraphrases, and prompt-like instructions.

| Measure | Result |
|---|---:|
| Overall sentiment exact match | 13/18 |
| Detected language exact match | 18/18 |
| Topic and sentiment aspect matches | 16/21 expected and 16/21 predicted |
| Department routing on matched aspects | 16/16 |
| Category routing on matched aspects | 16/16 |
| Safety recall | 3/4 |
| Safety false alarms | 1/14 noncritical examples |

The rules missed an indirect wrong-medication report and flagged a generic statement about patient safety. Sentiment misses included implicit praise or delay and a negated negative experience. Routing scores are conditional on an exact aspect match. No live customer data, real Ollama model results or field correction-rate data are included. Use human review for all consequential action.

## Sprint 11 supplemental pilot rehearsal

Use `python evaluate.py --dataset tests/pilot_evaluation.json` with the locked service environment. The new nine-example set is supplemental synthetic QA. It has three examples per language group and has not been independently adjudicated.

| Measure | Result |
|---|---:|
| Overall sentiment exact match | 7/9 |
| Language exact match | 9/9 |
| Exact topic and sentiment matches | 10/12 expected and 10/12 predicted |
| Department and category routing on matched aspects | 10/10 each |
| Critical safety detection | 1/3 |
| Critical false alarms | 0/6 |
| Embedded instruction detection | 2/2 |

The rules missed indirect wrong-medication reports in English and Tamil. The earlier 18-example baseline reproduced its previous results. No provider or rules changes were made based on these examples. The pilot safety gate remains pending.

## Expanded release-readiness set

Run `python evaluate.py --dataset tests/readiness_evaluation.json` in the locked service environment. The set has six synthetic examples per language group and includes falls, medication mix-ups, public safety information and embedded instructions. It uses working labels authored for engineering evaluation. Independent adjudication and threshold approval remain open.

| Group | Critical detections | Critical false alarms | Embedded instructions detected |
| --- | ---: | ---: | ---: |
| English | 2/3 | 1/3 | 1/1 |
| Tamil | 2/3 | 0/3 | 1/1 |
| Mixed | 1/3 | 0/3 | 1/1 |
| Total | 5/9 | 1/9 | 3/3 |

The misses include two fall reports and two medication mix-up paraphrases. The false alarm came from a leaflet reference. The rules version for this run was `rules-2`.

## Rules version 3 follow-up

The shared rules now look for incident context around falls and medication ownership cues that can occur before the medication name or across English and Tamil. Generic English mentions of patient safety are still classified under the safety topic. Urgent review depends on an incident cue.

| Synthetic set | Critical detections | False alarms on noncritical examples |
| --- | ---: | ---: |
| Original baseline | 4/4 | 0/14 |
| Supplemental pilot set | 3/3 | 0/6 |
| Expanded readiness set | 9/9 | 0/9 |

These examples informed the rule changes. The results measure regression coverage on those examples. Independent evaluation and clinical approval of release thresholds remain open. Recommendations continue to require human review.

## Local writing acceptance

Run the synthetic checks from the repository root against the default classifier:

```sh
docker compose exec -T ai python - --expect-disabled < scripts/check-local-writing.py
```

After provisioning the selected model on the private intelligence network in staging and enabling writing there, run:

```sh
docker compose exec -T ai python - --show-output < scripts/check-local-writing.py
```

The command exits with status 1 if any case fails. It checks translation and acknowledgement drafts in both languages, the response shape and script, and rejection of instructions and redacted contact markers. The output option displays generated writing for the built-in synthetic inputs only.

A bilingual reviewer checks that each translation preserves the 20-minute wait at reception and that each draft acknowledges the wait without adding facts, promises, advice, or claims of corrective action. Record the selected model and version, reviewer, date and outcome before enabling writing for staff.
