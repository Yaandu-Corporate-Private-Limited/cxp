# Upgrade and rollback plan

Status is design only. Sprint 10 will deliver tested scripts. Record current version and compatibility, save and verify an encrypted recovery point, and rehearse the migration in a quarantined restore. Drain workers, protect the scheduler from overlap, apply forward migrations, start the signed release, then run readiness and synthetic workflow checks. Roll back the image only with a compatible schema. For incompatible failure, freeze writes and use the approved coordinated restore and reconciliation procedure.
