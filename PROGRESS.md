# Progress — iWorks.ie Search & Replace

| Step | Status | Notes |
|------|--------|-------|
| 1 Repo setup | done | Composer, Strauss, tooling copied from Health Check |
| 2 Engine | done | Matcher, DomainPairs, SerializedWalker, ValueReplacer, Snippet |
| 3 Undo storage | done | Backup table, runs history, prune |
| 4 Job | done | Preview / apply / undo, keyset batches, resumable |
| 5 Screens | done | Search & replace, Change domain, History & undo |
| 6 Tests | done | Unit + integration, run on PHP 7.4 and 8.3 |
| 7 CI | done | PHPCS, PHPStan, unit, integration (8.3 and 7.4), Plugin Check, 7.4 lint of the zip |

## 2026-11-28 final 1.0.0 pass
- Plural forms for run/undo notices. Plugin Check DirectDB false positives ignored with line-level reasons (own backup table / quoted identifiers).
- Lint/analyse/unit/integration/build/Plugin Check re-run; zip refreshed in ~/Downloads.

## 2026-11-29 version 1.2.18
- [x] Bumped Version header, constant, Stable tag, pot, changelog to 1.2.18

## 2026-11-29 version 1.2.19
- [x] Preserved the short-search confirmation tick box after preview reloads.
- [x] Bumped Version header, constant, Stable tag, pot and changelog to 1.2.19

## 1.2.19 footer

- Pass site_page_url + service_line into shared core footer.

## v1.2.20 Cokama rename (2026-12-01 Europe/Dublin)

- Renamed to Cokama Search & Replace (`cokama-search-replace`, `COKAMA_SR_`, `cokama_sr_`).
- Shared core 1.3.0 (`cokama/tools-core`).
- Path helpers use WordPress directory APIs. Output escaped late.

## 2026-12-01 (Prompt 15 follow-up)

- Require tagged `cokama/tools-core` ^1.3 so CI can resolve the renamed core on GitHub main.

## 1.2.21 Prompt 20 (2026-12-08 Europe/Dublin)

- Dedicated Sanitize::term + Settings API path for search/replace text.
- Removed forbidden phpcs suppressions; SQL uses %i placeholders.
- ValueReplacer validates serialized data via SerializedWalker (no unserialize).
- Readme comparative wording removed. check-suppressions.sh added.
