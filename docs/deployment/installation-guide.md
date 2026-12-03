# Local development setup plan

Implementation begins only after Sprint 0 approval. The existing host is macOS arm64 with PHP 8.5.11, Composer 2.10.3, Node 26.0.0, npm 11.12.1, Python 3.15.2 and Docker Compose 5.1.3. The Docker client could not connect to its configured daemon. Use containers to standardise PHP 8.4, Node 24 LTS and Python 3.13 as candidate baselines, with exact supported versions verified and pinned in Sprint 1. Laravel's support table includes PHP 8.4, and Vite 8 documents its Node minimums. No dependency resolution or container startup has been proven. [Laravel support](https://laravel.com/docs/12.x/releases), [Vite 8](https://vite.dev/blog/announcing-vite8)

1. Resolve the Laravel support decision and verify Docker Engine and Compose can start arm64 containers. CI also exercises Linux amd64. Pin audited images for NGINX, PHP, PostgreSQL, Redis and the frontend toolchain. Verify PHP extensions for database, Redis, internationalisation, queues and cryptography.
2. Add Laravel with Sanctum, Horizon, Reverb, Scheduler and test dependencies. Resolve Vue 3, TypeScript, Vite, Pinia, Vue Router, Tailwind, Reka candidate and ECharts together. Pin dependency manifests and lockfiles. Add a FastAPI/Pydantic image and evaluation tooling at Sprint 4.
3. Create an ignored local environment from an example with secret placeholders. Generate unique local keys. Use loopback developer ingress and internal networks for stores. Direct email to a local test sink. Enable only synthetic data and rules mode.
4. Define the Compose startup, readiness, migration and fixture commands as a documented local bootstrap. Run setup and login smoke tests, then prove Redis worker processing and authorised broadcast. Add object storage and malware scanning profile before attachments. Verify provider support and licensing first.
5. Run PHPUnit or Pest, Vitest, Playwright and contract compatibility checks locally and in GitHub Actions. Build and audit platform images and dependencies. Keep logs and screenshots synthetic.

Production onboarding will use the startup wizard for organisation, industry, administrator, branch, departments, branding, email, AI, intake channels, workflow and SLA. Keep bootstrap one-time and restricted. Fresh-install and upgrade command examples belong with their implemented scripts.

## Sprint 1 foundation

The current development commands and administrator bootstrap are in the [repository README](../../README.md). Sprint 1 uses the approved Laravel 13 baseline and locks PHP and frontend dependencies. Local Compose includes NGINX, PHP-FPM, PostgreSQL, Redis, Horizon, Scheduler and a mail sink. Reverb configuration is available behind a development profile. Current verification and outstanding work are in the [Sprint 1 report](../progress/sprint-01.md).

## Product editions

Set `PRODUCT_EDITION` in the application environment to `standard`, `professional`, or `enterprise`. Existing installations default to Enterprise to preserve their features. An unrecognised edition uses Standard. All editions include the core feedback, casework and reporting workflows. Professional adds the report builder, comparisons and scheduling. Enterprise also includes the management assistant, managed inbound connections and the optional SSO configuration.

Operators can set boolean overrides for individual features in `config/product.php`, then rebuild and refresh production configuration caches. Edition flags work locally. They do not activate an external provider or change staff permissions. A disabled feature keeps its saved data. Disabled scheduling pauses generation and delivery until the feature is available again. The offline licence checker evaluates a supplied licence independently of these settings.

After initial administrator bootstrap and MFA verification, use **Guided setup** in the staff workspace to configure the organisation and review the live setup checks. [Administrator walkthrough](../user/admin-guide.md#guided-installation-setup)

## Optional internal model for writing

Writing previews ship disabled. After approval and validation of a local model, provision Ollama on the private intelligence network under the existing `ollama` hostname without exposing it publicly. Configure `AI_PROVIDER=ollama`, `AI_OLLAMA_MODEL` and `AI_LOCAL_WRITING_ENABLED=true`, then restart the app and classifier with the updated environment. Setting the writing switch while the classifier uses the rules provider leaves model requests unavailable. Evaluate English and Tamil output in staging before enabling it for staff.

## Multiple standalone installations

For two installations on the same network, use separate hostnames with host-only cookies and provision a distinct application key, database, queue namespace, evidence store and backup destination for each. Browser cookies are scoped by hostname and path, and can be sent across different ports on the same host. Test production isolation using the actual deployment topology before pilot release.

## Industry rule profile

Set `AI_RULE_PROFILE=healthcare` for healthcare deployments and `AI_RULE_PROFILE=general` for other sectors after the site owner approves the routing policy. The healthcare default preserves existing behavior. Recreate the app, worker and classifier from matching releases when changing the setting. The rule selection is independent of editable display industry and department templates. To roll back, restore the preceding profile and matching images. Earlier stored deterministic analyses keep their original version and are not automatically reclassified.
