# UI redesign 2 — verification log

## C0 · 18 December 2026

Source `55a87fd` on the isolated console checkout. Documentation branch `codex/ui-redesign-2`. [Plan](../design/redesign-plan-2.md) · [Screen inventory](../design/redesign-audit-2.md) · [Dependencies](../design/redesign-gaps.md#c0-dependencies)

- Inspected repository instructions, Git status, Vue router, screen owners, API callers, Laravel routes, the consolidated brief and [previous capture notes](../qa/console-reference-review.md). The primary checkout contained unrelated edits and was left alone.
- Used Python zipfile and SHA-256 to reconcile the supplied PNG ZIP with the previous reference cache. 62 unique archive members mapped once. 58 cache files were byte-identical. PNG decoding confirmed small pixel differences on 10, 11, 17 and 43 at unchanged dimensions. Used the original archive versions for those comparisons. The earlier viewer retains its cached copies.
- Compared the 62 originals and existing masked synthetic app captures in paired contact sheets. The review covers visual hierarchy and source contracts. It does not imply a fresh browser run or pixel sign-off. The earlier portal and improvement detail used intercepted responses. Some staff lists were empty. Composite examples on 40, 41 and 48 need separate interaction checks.
- Checked the generated inventory for consecutive screen IDs, linked Vue owners, registered route bases, primary classification and batch assignment. 41 Align, 12 Verify and 9 Dependency. All 62 have an existing equivalent or partial implementation.

### Production bundle baseline

Ran `npm run build -- --outDir /tmp/yaandu-c0/build` outside the served build directory. Vite reported that it would not empty the external output directory. Build succeeded.

| Output | Size | Vite gzip |
|---|---:|---:|
| main-DXfGykKh.js | 112.57 kB | 43.28 kB |
| main-j-gqpPmh.css | 102.92 kB | 20.76 kB |
| Workspace-BocwC4uh.js | 56.59 kB | 17.29 kB |
| Casework-GS_pemBN.js | 71.35 kB | 18.89 kB |

The [existing ceiling](ui-redesign.md) is 158.286 kB gzip for main JavaScript. The entry chunk is below that ceiling. Routes use dynamic imports. This comparison excludes lazy chunks, fonts and other initial network costs. No dependency was added.

C0 made documentation changes only. No fresh Playwright, Vitest, typecheck, API mutation, database test, deployment or hosted CI run. C1 starts with computed style measurements on screens 01, 08, 09, 27, 31 and 61.
