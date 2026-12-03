# Pilot safety classification follow-up

The shared PHP and Python rules now recognise indirect reports that medication was labelled for or belonged to another person. The English and Tamil patterns use medication and ownership cues within a sentence. The rules version is `rules-2`. Detected feedback is queued with an urgent recommendation for staff review. The tests verify that the rules keep flagged text out of the optional model and create no cases, tickets or responses automatically.

| Synthetic evaluation | Critical detections | False alarms on noncritical records |
| --- | --- | --- |
| Supplemental pilot set with the previous rules | 1 of 3 | 0 of 6 |
| Supplemental pilot set with the updated rules | 3 of 3 | 0 of 6 |
| Original baseline set with either version | 3 of 4 | 1 of 14 |

The supplemental set contains nine records, including the examples that informed the new rules. A wider benchmark and clinical safety owner approval of the release threshold remain pilot gates. Existing review records retain their recorded rule version.

## Verification

- `php artisan test --compact` passed 56 tests and 857 assertions on SQLite. The isolated PostgreSQL run passed the same suite and verified a Redis round trip.
- `python -m unittest discover -s tests` passed eight classifier tests. Both synthetic evaluations ran successfully. The original baseline metrics were identical to the prior rules version.
- Pint passed on the touched PHP files.
- The rebuilt app and classifier started in the local Compose stack. After the app container replacement, the edge returned a 502 connecting to its FastCGI upstream. Restarting the local edge restored HTTP readiness. A direct request to the classifier returned an urgent review recommendation with `rules-2`.

## Gateway recovery follow-up

The Compose edge now refreshes the PHP upstream through Docker DNS. The CI smoke test starts a second app replica and stops the original after checking readiness through the edge. It checks that readiness returns with the same edge container ID and start time.

The local edge image built successfully and `nginx -t` passed. The two app replicas had distinct addresses. After the original stopped, one readiness attempt timed out and the next returned `{"status":"ok"}` without restarting the edge. The local stack was returned to one app replica.
