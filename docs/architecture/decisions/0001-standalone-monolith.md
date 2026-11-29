# ADR 0001 — Standalone modular monolith

Proposed for approval. Use one Laravel deployment and dedicated stores per organisation. Branches are access scopes inside one installation. Modular commands and queries preserve ownership. FastAPI is the only planned separate application service and carries no write authority. Teams operate one release train and customer variability lives in versioned configuration. This accepts per-site upgrade and monitoring overhead to keep customers isolated and allow offline operation.
