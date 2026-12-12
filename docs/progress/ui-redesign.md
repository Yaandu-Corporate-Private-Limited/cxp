# Staff console redesign verification

## B0 baseline

Build measured on `26e121215d45070a32630fad8457839d2d8e437d`, before frontend edits.

Command

```sh
npm ci && npm run build
```

Output

```text
added 179 packages, and audited 186 packages in 2s
found 0 vulnerabilities
vite v8.4.0 building client environment for production...
✓ 217 modules transformed.
public/build/assets/main-C9fBLBEu.js                                    462.39 kB │ gzip: 137.64 kB
✓ built in 576ms
```

The 15% main-chunk gzip budget is **158.286 kB** based on the reported baseline. B0 performed source and reference inspection and a production build. The shell and page acceptance checks belong to their implementation batches.
