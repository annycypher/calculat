# STOP — Step 0/1 evidence, matrix and move scripts

**Date:** 01.11.2026  
**Mode:** Act; production reads only. No upload, rename, delete or DB write. WP-CLI was run only with read-only commands (`core version`, `core verify-checksums`, `db check`, `option get`, `search-replace --dry-run`, `cron event list`, `eval`).  
**Status:** `READY_FOR_OWNER_REVIEW` for the matrix. Step 0 has now been executed read-only. **`core verify-checksums` fails on truncated `wp-includes/php-ai-client` filenames**, so cutover is blocked until that is repaired or explicitly accepted; the maintenance window still needs re-confirmation.

## 1. What is done

| Item | Result |
|---|---|
| Live `public_html` inventory | **5016 paths** (610 directories, 4406 files), FTP snapshot |
| URL census | **116/116** parity URLs have a static target on disk |
| Missing static targets | **0** |
| Unknown paths | **0** |
| WP static assets missing on prod | **0** across 14 page types |
| Collision matrix | `_migration/cutover-files.md` |
| Machine manifest | `_migration/cutover-manifest.json` |
| WP → static reference sheet | `_migration/cutover-wp-static-refs.md`, `.json` |
| Move plan | `_migration/cutover-move.ps1` (dry-run passed before `.htaccess` hardening) |
| Rollback plan | `_migration/rollback-move.ps1` (fail-closed before cutover) |
| Step 0 WP-CLI | **Executed read-only 01.11.2026**; 8 checks pass, `core verify-checksums` fails (see §3) |

Evidence files:

- `_migration/cutover-fs.tsv` — recursive FTP snapshot (`type`, `path`, `size`, `modified`), 0 errors;
- `_migration/cutover-fs.errors.txt` — empty;
- `_migration/cutover-urls.txt` — 116 parity URLs extracted from `parity-cutover-check.log`;
- `_migration/cutover/htaccess-current.txt` — live `.htaccess`, 15 045 bytes;
- `_migration/cutover/index-current.html` — live root `index.html`, 144 811 bytes;
- `_migration/cutover/backups-htaccess.txt` — `backups/.htaccess`, denies web access;
- `_migration/cutover-move-dryrun.log` — dry-run of 31 moves + root rename;
- `_migration/cutover-move-guard-check.log` — expected refusal while `.htaccess` is not yet prepared;
- `_migration/rollback-dryrun.log` — expected fail-closed result before cutover;
- `_migration/step0-wpcli-2026-11-01.log` — canonical read-only Step 0 run, all commands and exit codes;
- `_migration/step0-checksums-summary-2026-11-01.log` — 25 missing + 21 unexpected core files, exact paths;
- `_migration/wp-core-download-test-2026-11-01.log` — clean WordPress 7.1.4 download in `/tmp`, proving the correct filenames;
- `_migration/_tools/step0-remote.sh`, `_migration/_tools/step0-checksums.sh`, `_migration/_tools/step0-checksums-summary.sh`, `_migration/_tools/wp-core-download-test.sh` — reproducible read-only checks.

## 2. Baseline hashes

| File | Size | SHA-256 |
|---|---:|---|
| `index.html` | 144 811 | `03EF87C925A354C6EE5879BBB6986082FD60DC5DBCBB3CD37A7FE35CCF3DBE47` |
| `.htaccess` | 15 045 | `699C3499148EACDE7032233DCA36E2B5C6B75C523B005BECC8E1793305358D27` |
| `calcdoc-local.sql` | 31 520 855 | `F4BB3C3987F797A3F5B7162343704D70011C595AF6BD0DD388A4B80F31C2C1AA` |

`calcdoc-local.sql`: export time `29.10.2026 16:14:34` local.

Both live hashes match the approved baseline, so Step 0 did not start from a changed site.

## 3. Step 0 — executed read-only; one blocker

SSH shell now works with PuTTY/plink 0.85 using the panel account password; the Windows OpenSSH 9.5 client initially failed on the server's preferred KEX, but plink connected normally. Host key was pinned to `SHA256:1TaqtBVABiBA1890HrPjDDKooK933ChH8/c12rOyUPs`. The password is not stored in the repository.

All commands below were **read-only**. No upload, rename, delete, `wp option update`, `wp rewrite flush`, or database change was made.

Reproducible script: `_migration/_tools/step0-remote.sh`; raw output: `_migration/step0-wpcli-2026-11-01.log`.

| Check | Result |
|---|---|
| WP-CLI / PHP | **2.12.0** / PHP **8.2.35** (`/usr/bin/php8.2`) |
| `core version` | **7.1.4**, exit 0 |
| `core verify-checksums` | **FAIL, exit 1** — 25 missing + 21 unexpected files, all under `wp-includes/php-ai-client` |
| `db check` | **OK**, exit 0 — 27 tables `OK`, `Success: Database checked.` |
| `option get siteurl` | `https://calc-doc.ru`, exit 0 |
| `option get home` | `https://calc-doc.ru`, exit 0 |
| `option get permalink_structure` | `/blog/%postname%/`, exit 0 |
| `search-replace ... --dry-run --format=count` | **0** replacements, exit 0; no pending `http://calcdocwp.local` values |
| `cron event list` | 27 events; six `calcdoc_*` hooks present; no `now`/`ago`; exit 0 |
| `eval 'echo "WP_OK";'` | `WP_OK`, exit 0 |

### 3.1. Core checksum blocker

`core verify-checksums` reports missing correct names and present truncated names. Examples:

```text
Warning: File doesn't exist: wp-includes/php-ai-client/src/Providers/ApiBasedImplementation/AbstractApiBasedModelMetadataDirectory.php
Warning: File should not exist: wp-includes/php-ai-client/src/Providers/ApiBasedImplementation/AbstractApiBasedModelMetada
```

Production has 142 files under `wp-includes/php-ai-client`; a clean WordPress 7.1.4 download has **146** and the correct full filename `AbstractApiBasedModelMetadataDirectory.php`. This is an installation/upload artifact, not a database or cutover-matrix error. Exact 25+21 paths are in `_migration/step0-checksums-summary-2026-11-01.log`.

Proposed in-window repair (not executed; needs approval):

```sh
# 1. Backup the affected directory first.
tar -C wp-includes -czf backups/php-ai-client-before-repair.tar.gz php-ai-client

# 2. Re-fetch core without touching wp-content or wp-config.php.
/usr/bin/php8.2 /home/n/novidesiru/wp-cli.phar \
  --path=/home/n/novidesiru/public_html \
  core download --version=7.1.4 --skip-content --force

# 3. Remove the 21 truncated unexpected files listed by verify-checksums.
# 4. Re-run until clean:
/usr/bin/php8.2 /home/n/novidesiru/wp-cli.phar \
  --path=/home/n/novidesiru/public_html core verify-checksums
```

The download test in `/tmp` succeeded with `md5 hash verified` and the expected full filename; see `_migration/wp-core-download-test-2026-11-01.log`. Do not start `.htaccess` edits or the move until checksums are clean or the owner accepts this exception in writing.

The hosting panel cron task `calc-doc-wp-cron` remains unconfirmed: SSH `crontab` is unavailable, and this session did not change panel settings.

## 4. Collisions found

### 4.1. Directory shadowing, not flat files

105 URL paths are directories containing `index.html`. The standard WP block has:

```apache
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
```

A surviving directory makes `!-d` false, so WordPress is not reached. With `Options -Indexes` and no index file this is a **403**, not a WP page. Therefore whole trees move, not individual `index.html` files.

### 4.2. `dosrochnoe.css` is a real retained exception

`calculators/finance/dosrochnoe/dosrochnoe.css` (16 604 bytes) is referenced twice by the WP page `/calculators/finance/dosrochnoe/`. Live check: CSS returns `200`, `Content-Length: 16604`; it must stay. Its three parent directories therefore stay too:

```apache
# before # BEGIN WordPress
RewriteRule ^calculators/?$ /index.php [L]
RewriteRule ^calculators/finance/?$ /index.php [L]
RewriteRule ^calculators/finance/dosrochnoe/?$ /index.php [L]
```

Their `index.html` files move to backup. The CSS remains reachable at its exact old path.

### 4.3. `DirectoryIndex` and `ErrorDocument`

The live file has `DirectoryIndex index.html` and `ErrorDocument 404 /404.html`. After the root index is renamed, those must go to WordPress:

```apache
DirectoryIndex index.php
ErrorDocument 404 /index.php?error=404
```

All `DirectoryIndex` lines mentioning `index.html` and all `ErrorDocument 404` pointing to `404.html` must be removed. `404.html` may stay as a file, but it is no longer the 404 handler. `/wp-admin/` currently returns 403 because of `DirectoryIndex index.html`; after the change it will reach WordPress admin — that is expected, not a regression.

### 4.4. Order is fixed

`.htaccess` edit → grep/awk checks → `wp rewrite flush --hard` → verify exactly one WP block → move static → rename `index.html` to `index.static.html` **last**.

## 5. Move plan

- 10 top-level static trees: `about`, `blog`, `contact`, `converters`, `games`, `generators`, `glossary`, `popular`, `privacy`, `reviews`;
- 18 calculator sub-trees: `auto`, `construction`, `engineering`, and 15 finance children except `dosrochnoe`;
- 3 calculator `index.html` files: `calculators/index.html`, `calculators/finance/index.html`, `calculators/finance/dosrochnoe/index.html`;
- root `index.html` → `index.static.html` last.

Total: **31 rename operations**, 116 moved files (about 5.9 MiB), plus the root rename. Backups go to `backups/static-2026-11-01/`; `backups/.htaccess` already denies web access.

Dry-run before `.htaccess` hardening validated all 31 operations against the live tree:

```text
inventory OK: about (1 files)
...
inventory OK: calculators/finance/vat (1 files)
plan: 31 move(s) + root rename last
DRY-RUN complete; no changes made.
```

After hardening, `cutover-move.ps1` additionally refuses to run unless the live `.htaccess` already contains exactly one WP block, the three pre-WP rules before it, `DirectoryIndex index.php`, and `ErrorDocument 404 /index.php?error=404`. That is intentional: the move must not run before the `.htaccess` stage is accepted.

## 6. Rollback plan

`rollback-move.ps1` restores the 31 backups, renames `index.static.html` back to `index.html`, and uploads the baseline `.htaccess` (hash-checked locally and after upload). It refuses to run if any backup/source precondition fails. Before cutover it correctly stops with:

```text
Backup directory missing: backups/static-2026-11-01/about
```

`-SkipHtaccess` exists only for an explicitly chosen partial rollback; normal rollback must restore `.htaccess`.

## 7. Open decisions / blockers

1. **Core checksum repair.** `wp-includes/php-ai-client` has 25 missing and 21 truncated files. Repair in a window (`wp core download --version=7.1.4 --skip-content --force`, remove the 21 extras, re-verify) or obtain written owner acceptance of the exception. This blocks cutover acceptance.
2. **New maintenance window.** The assigned 30.10.2026 22:00–23:00 MSK has passed (system date 01.11.2026). Do not start cutover until the owner confirms a new window.
3. **`dosrochnoe.css` option 1:** keep the file and three parent directories, add the three exact pre-WP rules. This is the matrix recommendation; needs explicit approval.
4. **Panel cron.** Confirm `calc-doc-wp-cron` exists, is enabled, runs `*/5`, and its last run is successful.
5. **Secrets rotation.** FTP/panel and DB passwords previously exposed in chat still need rotation as a separate post-window task.

## 8. Next actions after window confirmation

1. In the confirmed window, repair the core checksum mismatch and re-run `core verify-checksums` until clean; re-check `db check`, options, and the six `calcdoc_*` events.
2. Apply the `.htaccess` edit; run the grep/awk checks from `CUTOVER.md` §4.8; then `wp rewrite flush --hard`.
3. Run `cutover-move.ps1` dry-run (must pass), then `-Apply`.
4. Verify `/`, `/calculators/`, `/calculators/finance/`, `/calculators/finance/dosrochnoe/`, the 116 URLs, sitemap/RSS, and `/wp-admin/`.
5. Keep `index.static.html` and `backups/static-2026-11-01/` until post-cutover acceptance.

## 9. Files changed in this step

- `_migration/_tools/ftp-snapshot.ps1`;
- `_migration/_tools/ftp_snapshot.py`;
- `_migration/_tools/build-cutover-matrix.php`;
- `_migration/cutover-move.ps1`;
- `_migration/rollback-move.ps1`;
- generated evidence under `_migration/cutover-*` and `_migration/cutover/`;
- `_migration/_tools/step0-remote.sh`, `_migration/_tools/step0-checksums.sh`, `_migration/_tools/step0-checksums-summary.sh`, `_migration/_tools/wp-core-download-test.sh`;
- `_migration/step0-wpcli-2026-11-01.log`, `_migration/step0-checksums-summary-2026-11-01.log`, `_migration/wp-core-download-test-2026-11-01.log`;
- this report.

Production: **0 writes**.

Токены: чтений файлов — 37, правок — 21

