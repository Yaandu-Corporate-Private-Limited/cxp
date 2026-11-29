# ADR 0002 — Versioned operations and source boundaries

Proposed for approval. Pin workflow, SLA and calendar versions at assignment. Record audit and outbox entries alongside mutations. Use independent workflow, approval, publication and validation states so reports reflect verified events. Restricted source data stays outside durable first-party operational tables. Customers cannot see internal child-ticket history. Late delivery is reconciled by idempotent consumers with independent retry.
